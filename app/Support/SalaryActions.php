<?php

namespace App\Support;

use App\Models\Salary;
use App\Models\SalaryTopUps;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Everything that can be done to ticked guards in the lists of the Salary payments page: what
 * the Master, Bank, MoMo, hold and top-up tables of the Transactions pages did, in one place.
 *
 * What can be done depends on where the salary is, so a guard is in one state at a time:
 *
 *   pay          pending, not on a pay list   save to pay list, save to budget, hold (delete)
 *   listed       pending, on a pay list       take off the list, hold (delete)
 *   held         on hold or rejected          move back to main (delete)
 *   paid         approved                     unapprove, add top-up
 *   topup        top-up saved, not paid       pay, reverse (delete)
 *   topup_paid   top-up paid                  reverse
 *
 * The money rules stay where they were: PayList, SalaryBudget, SalaryUnapproval, PaymentRuns.
 * Each guard is checked again here, whatever the page sent; one that no longer fits is skipped
 * and named in the answer, the others are done.
 */
class SalaryActions
{
    /** act => the states it applies to. */
    public const ACTS = [
        'save' => ['pay'],
        'budget' => ['pay'],
        'unlist' => ['listed'],
        'hold' => ['pay', 'listed'],
        'main' => ['held'],
        'unapprove' => ['paid'],
        'topup' => ['paid'],
        'topup_pay' => ['topup'],
        'topup_reverse' => ['topup', 'topup_paid'],
        'topup_delete' => ['topup'],
        'delete' => ['pay', 'listed', 'held'],
    ];

    /** Which actions this user may do. The same permissions as on the Transactions pages. */
    public static function can(?User $user): array
    {
        $works = $user && collect(['create', 'edit', 'delete', 'pay'])->contains(fn ($a) => $user->canDo('payroll.' . $a));
        $save = $works && PayList::canSave($user);
        $pay = (bool) $user?->canDo('payroll.pay');

        return [
            'save' => $save, 'budget' => $save, 'unlist' => $save,
            'hold' => $pay, 'main' => $pay, 'delete' => $pay,
            'unapprove' => SalaryUnapproval::allowed($user),
            'topup' => $pay, 'topup_pay' => $pay, 'topup_reverse' => $pay, 'topup_delete' => $pay,
        ];
    }

    /**
     * @param  int[]  $ids     salary ids; top-up ids for topup_pay / topup_reverse / topup_delete
     * @param  array{reason?: ?string, amounts?: array<int|string, mixed>}  $input
     * @return array{level: string, message: string}
     */
    public static function run(string $act, array $ids, array $input = []): array
    {
        $reason = trim((string) ($input['reason'] ?? ''));

        return match ($act) {
            'save' => self::save($ids, $reason),
            'budget' => self::budget($ids),
            'unlist' => self::unlist($ids),
            'hold' => self::hold($ids, $reason),
            'main' => self::main($ids),
            'unapprove' => self::unapprove($ids, $reason),
            'topup' => self::topUp($ids, (array) ($input['amounts'] ?? []), $reason),
            'topup_pay' => self::payTopUps($ids),
            'topup_reverse' => self::reverseTopUps($ids),
            'topup_delete' => self::deleteTopUps($ids),
            'delete' => self::delete($ids),
        };
    }

    // ------------------------------------------------------------------ pay list and budget

    private static function save(array $ids, string $reason): array
    {
        $r = PayList::save($ids, $reason);
        if ($r['problems']) {
            return self::answer('error', implode(' ', $r['problems']) . (PayList::canDecide(Auth::user()) ? ' To save anyway, give a reason.' : ''));
        }

        return self::done($r['saved'], 'saved to the pay list of ' . implode('; ', $r['runs']) . ' (GH₵ ' . self::money($r['amount']) . '). Confirm and approve them there.', $r['skipped']);
    }

    private static function budget(array $ids): array
    {
        $r = SalaryBudget::save($ids);
        $totals = $r['month'] ? collect(SalaryFunding::CHANNELS)
            ->map(fn ($label, $c) => $label . ' GH₵ ' . self::money(SalaryBudget::total($r['month'] . '-01', $c)['amount']))->implode(', ') : '';

        return self::done($r['saved'], 'added to the salary budget (GH₵ ' . self::money($r['amount']) . '). It is now ' . $totals . '.', $r['skipped']);
    }

    private static function unlist(array $ids): array
    {
        $n = DB::table('salary_pay_list')->whereIn('salary_id', $ids)->whereIn('status', PayList::LIVE)->count();
        PayList::drop($ids);

        return self::done($n, 'taken off the pay list: still to be paid.', []);
    }

    // ------------------------------------------------------------------ hold and back

    /** A paid guard is never put on hold: his money is out, so he is unapproved first. */
    private static function hold(array $ids, string $reason): array
    {
        return self::each($ids, function (Salary $s) use ($reason) {
            if ($s->payment_status !== 'pending') {
                return $s->payment_status === 'approved' ? 'paid already, unapprove him first' : 'already on hold';
            }
            PayList::drop([$s->id]);
            $s->payment_status = 'hold';
            $s->user_id1 = Auth::id();
            $s->hold_reason = $reason !== '' ? mb_substr($reason, 0, 255) : 'No reason provided';
            $s->save();

            return null;
        }, 'put on hold.');
    }

    private static function main(array $ids): array
    {
        $paid = [];
        $r = self::each($ids, function (Salary $s) use (&$paid) {
            if (! in_array($s->payment_status, ['hold', 'rejected'], true)) {
                return $s->payment_status === 'approved' ? 'paid already' : 'not on hold';
            }
            // Put on hold after he was paid (the old Master page allowed it): back to paid, or he would be paid twice.
            $wasPaid = self::companyPaid($s->id);
            if ($wasPaid) {
                $paid[] = $s->employee?->name ?? 'Salary ' . $s->id;
            }
            $s->payment_status = $wasPaid ? 'approved' : 'pending';
            $s->user_id1 = Auth::id();
            $s->save();

            return null;
        }, 'moved off hold.');
        if ($paid) {
            $r['message'] .= ' Paid before they were held, so marked paid again and not pending: ' . implode(', ', $paid) . '.';
        }

        return $r;
    }

    private static function unapprove(array $ids, string $note): array
    {
        if ($problem = SalaryUnapproval::noteProblem($note)) {
            return self::answer('error', $problem);
        }
        [$level, $message] = SalaryUnapproval::message(SalaryUnapproval::run($ids, $note));

        return self::answer($level, $message);
    }

    // ------------------------------------------------------------------ delete

    private static function delete(array $ids): array
    {
        return self::each($ids, function (Salary $s) {
            if ($s->payment_status === 'approved' || self::companyPaid($s->id)) {
                return 'paid, never deleted';
            }
            if ($s->paidByOthers() > 0) {
                return SalaryBalance::who($s->others) . ', take that off first';
            }
            if (SalaryTopUps::where('salary_id', $s->id)->whereIn('status', ['saved', 'approved'])->exists()) {
                return 'has a top-up, reverse it first';
            }
            PayList::drop([$s->id]);
            SalaryBudget::remove([$s->id]);
            $s->delete();

            return null;
        }, 'deleted.');
    }

    // ------------------------------------------------------------------ top-ups

    /** Added with its amount and reason in one step. One top-up per salary; paid by MoMo. */
    private static function topUp(array $ids, array $amounts, string $reason): array
    {
        if ($reason === '') {
            return self::answer('error', 'Give the reason for the top-up.');
        }

        return self::each($ids, function (Salary $s) use ($amounts, $reason) {
            if ($s->payment_status !== 'approved') {
                return 'a top-up is added after the salary is approved';
            }
            $amount = $amounts[$s->id] ?? null;
            if (! is_numeric($amount) || (float) $amount < 0.01 || (float) $amount > 99999999) {
                return 'no amount given';
            }
            // One added on the Transactions page and never filled in, or reversed, is used again.
            $topUp = SalaryTopUps::where('salary_id', $s->id)->lockForUpdate()->first();
            if ($topUp && in_array($topUp->status, ['saved', 'approved'], true)) {
                return 'has a top-up already (' . self::money($topUp->top_up_amount) . '), reverse it to change it';
            }
            $topUp ??= new SalaryTopUps(['salary_id' => $s->id, 'user_id' => Auth::id()]);
            $topUp->fill([
                'salary_month' => $s->salary_month, 'field_id' => $s->field_id, 'payment_type' => 'Cash',
                'top_up_amount' => round((float) $amount, 2), 'reason' => mb_substr($reason, 0, 255),
                'status' => 'saved', 'user_id1' => Auth::id(), 'status_date' => now(),
            ])->save();
            Salary::whereKey($s->id)->update(['status2' => 'Topup Added']);

            return null;
        }, 'given a top-up. Pay it from the Top-ups tab.');
    }

    private static function payTopUps(array $ids): array
    {
        $runs = [];
        $r = self::eachTopUp($ids, function (SalaryTopUps $t) use (&$runs) {
            if ($t->status !== 'saved' || (float) $t->top_up_amount <= 0) {
                return $t->status === 'approved' ? 'paid already' : 'no amount saved';
            }
            $t->fill(['status' => 'approved', 'user_id1' => Auth::id(), 'status_date' => now()])->save();
            if ($run = PaymentRuns::recordTopUp($t)) {
                $runs[$run->id] = PaymentRuns::label($run);
            }

            return null;
        }, 'paid.');
        // Paid out of the reserved salary funds now.
        foreach ($runs as $id => $label) {
            $r['message'] .= ' Recorded in ' . $label . '.';
            try {
                SalaryFunding::settle(DB::table('payment_runs')->find($id));
            } catch (ValidationException $e) {
                $r['level'] = 'warning';
                $r['message'] .= ' Not paid out of the account yet: ' . collect($e->errors())->flatten()->first()
                    . ' It is paid out at the next approval or when the payment is closed.';
            }
        }

        return $r;
    }

    private static function reverseTopUps(array $ids): array
    {
        return self::eachTopUp($ids, function (SalaryTopUps $t) {
            if ($run = PaymentRuns::removeTopUpPayment($t->id)) {
                return 'paid in ' . PaymentRuns::label($run) . ', which is closed';
            }
            $t->fill(['status' => 'reversed', 'user_id2' => Auth::id(), 'status_date2' => now(),
                'payment_type' => null, 'top_up_amount' => null, 'reason' => null])->save();

            return null;
        }, 'reversed.');
    }

    private static function deleteTopUps(array $ids): array
    {
        return self::eachTopUp($ids, function (SalaryTopUps $t) {
            if ($t->status === 'approved') {
                return 'paid, reverse it first';
            }
            $t->delete();

            return null;
        }, 'deleted.');
    }

    // ------------------------------------------------------------------ the lists

    /**
     * What the lists need to act on each row of PaymentRuns::people(): its state, pay list and
     * budget, what is still to pay, pay priority, client category and the hold or top-up reason.
     */
    public static function decorate(Collection $people, Carbon $month): Collection
    {
        $salaryIds = $people->where('kind', 'salary')->pluck('id');
        $facts = collect();
        $lists = [];
        $budget = [];
        foreach ($salaryIds->chunk(1000) as $chunk) {
            $ids = $chunk->values()->all();
            $facts = $facts->union(DB::table('salaries')->whereIn('id', $ids)
                ->get(['id', 'client_id', 'pay_priority', 'pay_priority_reason', 'hold_reason', 'net_salary'])->keyBy('id'));
            foreach (DB::table('salary_pay_list')->whereIn('salary_id', $ids)->whereIn('status', PayList::LIVE)->get(['salary_id', 'status', 'payment_run_id']) as $l) {
                $lists[(int) $l->salary_id] = $l;
            }
            $budget += SalaryBudget::map($chunk->map(fn ($id) => (object) ['id' => $id]));
        }
        $others = SalaryBalance::paidByOthers($people->where('kind', 'salary')->where('status', 'pending')->pluck('id'));
        $reasons = [];
        foreach ($people->where('kind', 'topup')->pluck('id')->chunk(1000) as $chunk) {
            $reasons += DB::table('salary_top_ups')->whereIn('id', $chunk->values()->all())->pluck('reason', 'id')->all();
        }
        $categories = CategoryPayroll::latestCategorySub($month)->pluck('name', 'client_id');
        // Older salaries kept no shift: the roster's shift now, as on the Bank and MoMo pages.
        $roster = SalaryShifts::current($people->where('kind', 'salary')->reject(fn ($p) => $p->shift)
            ->mapWithKeys(fn ($p) => [(int) $p->employee_id => (int) $facts->get($p->id)?->client_id])->all());

        return $people->map(function ($p) use ($roster, $facts, $lists, $budget, $others, $reasons, $categories) {
            $isTopUp = $p->kind === 'topup';
            $f = $isTopUp ? null : $facts->get($p->id);
            $list = $isTopUp ? null : ($lists[(int) $p->id] ?? null);
            $pending = ! $isTopUp && $p->status === 'pending';
            $p->state = match (true) {
                $isTopUp => $p->status === 'approved' ? 'topup_paid' : 'topup',
                $p->status === 'approved' => 'paid',
                $pending => $list ? 'listed' : 'pay',
                default => 'held',
            };
            $p->list = $pending && $list ? $list->status : '';
            $p->list_run = $pending && $list ? (int) $list->payment_run_id : null;
            $p->budget = $p->state === 'pay' && isset($budget[(int) $p->id]);
            $p->to_pay = $pending ? max(0.0, round((float) $f?->net_salary - ($others[(int) $p->id]['amount'] ?? 0), 2)) : $p->net;
            $p->no_net = $pending && $f?->net_salary === null;
            $p->priority = (int) $f?->pay_priority;
            $p->priority_reason = $f?->pay_priority_reason;
            $p->shift = $p->shift ?: ($isTopUp ? null : ($roster[(int) $p->employee_id] ?? null));
            $p->client_id = $f?->client_id ? (int) $f->client_id : null;
            $p->category = $p->salary_client ? ($categories[$p->salary_client] ?? null) : null;   // a top-up: his salary's client
            $p->note = $isTopUp ? ($reasons[$p->id] ?? null) : ($p->state === 'held' ? $f?->hold_reason : null);

            return $p;
        });
    }

    /** The "Filters" row of a list, the same tests as extra() on the page. */
    public static function filter(Collection $people, array $f, array $invoices = []): Collection
    {
        return $people->filter(function ($p) use ($f, $invoices) {
            return match ($f['state'] ?? '') {
                '' => true, 'budget' => $p->budget, 'saved', 'confirmed' => $p->list === $f['state'],
                'paid' => in_array($p->state, ['paid', 'topup_paid'], true), default => $p->state === $f['state'],
            }
                && match ($f['priority'] ?? '') {
                    '' => true, 'flagged' => $p->priority > 0, 'urgent' => $p->priority === 2, default => $p->priority === 1,
                }
                && match ($f['category'] ?? '') {
                    '' => true, 'none' => ! $p->category, default => $p->category === $f['category'],
                }
                && (($f['invoice'] ?? '') === '' || ($p->client_id ? ($invoices[$p->client_id]['key'] ?? 'inv-none') : 'inv-noclient') === $f['invoice']);
        })->values();
    }

    /** [client_id => {key, html}]: has each client paid this month's invoice, and its record. */
    public static function invoices(array $clientIds, Carbon $month): array
    {
        $out = [];
        foreach (ClientInvoiceStatus::history(array_values(array_unique(array_filter($clientIds))), $month) as $clientId => $h) {
            $s = end($h['months']);
            $out[(int) $clientId] = ['key' => ClientInvoiceStatus::searchKey($s),
                'html' => ClientInvoiceStatus::badge($s, false) . ' ' . ClientInvoiceStatus::recordBadge($h['record'])];
        }

        return $out;
    }

    /** Money still free to save, per channel: the funds strip under a list. */
    public static function funds(Carbon $month): array
    {
        return collect(SalaryFunding::CHANNELS)->map(function ($label, $channel) use ($month) {
            $run = SalaryFunding::openRun($month, $channel);
            $ok = SalaryFunding::isFunded($run, $channel);

            return [
                'label' => $label, 'ok' => $ok, 'run' => $ok ? PaymentRuns::label($run) : null, 'free' => $ok ? PayList::free($run, $channel) : 0.0,
                'list_url' => $ok ? route('pay-list.show', $run->id) : null,
                'fund_url' => Auth::user()?->canDo('banking.create') ? route('salary-funding.create', ['month' => $month->format('Y-m'), 'channel' => $channel]) : null,
            ];
        })->all();
    }

    // ------------------------------------------------------------------ helpers

    /** Did the company pay any of this salary through a payment? */
    private static function companyPaid(int $salaryId): bool
    {
        return DB::table('salary_payments')->where('salary_id', $salaryId)->whereNotNull('payment_run_id')->exists();
    }

    /** One salary at a time, locked, whole or not at all. $do gives why it is skipped, or null when done. */
    private static function each(array $ids, callable $do, string $what): array
    {
        $done = 0;
        $skipped = [];
        foreach ($ids as $id) {
            DB::transaction(function () use ($id, $do, &$done, &$skipped) {
                if (! $s = Salary::with('employee')->lockForUpdate()->find($id)) {
                    return;
                }
                $why = $do($s);
                $why === null ? $done++ : $skipped[] = ($s->employee?->name ?? 'Salary ' . $s->id) . ' (' . $why . ')';
            });
        }

        return self::done($done, $what, $skipped);
    }

    private static function eachTopUp(array $ids, callable $do, string $what): array
    {
        $done = 0;
        $skipped = [];
        foreach ($ids as $id) {
            DB::transaction(function () use ($id, $do, &$done, &$skipped) {
                if (! $t = SalaryTopUps::with('salary.employee')->lockForUpdate()->find($id)) {
                    return;
                }
                $why = $do($t);
                $why === null ? $done++ : $skipped[] = ($t->salary?->employee?->name ?? 'Top-up ' . $t->id) . ' (' . $why . ')';
            });
        }

        return self::done($done, 'top-up' . ($done === 1 ? ' ' : 's ') . $what, $skipped, '');
    }

    private static function done(int $n, string $what, array $skipped, ?string $noun = null): array
    {
        $noun ??= $n === 1 ? 'guard ' : 'guards ';
        $message = $n ? $n . ' ' . $noun . $what : 'Nothing was changed.';
        if ($skipped) {
            $message .= ' Skipped: ' . implode('; ', array_slice($skipped, 0, 20)) . (count($skipped) > 20 ? '; and ' . (count($skipped) - 20) . ' more' : '') . '.';
        }

        return self::answer($n ? ($skipped ? 'warning' : 'success') : 'error', $message);
    }

    private static function answer(string $level, string $message): array
    {
        return ['level' => $level, 'message' => $message];
    }

    private static function money($v): string
    {
        return number_format((float) $v, 2);
    }
}

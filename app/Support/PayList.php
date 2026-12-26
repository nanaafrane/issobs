<?php

namespace App\Support;

use App\Models\Salary;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The pay list of a salary payment: salaries are paid in three steps.
 *
 *   Save      Accounts ticks guards on the Bank / MoMo / Client pages and saves them to the
 *             open payment of their channel (Bank or MoMo) - within the funds left.
 *   Confirm   a Finance Manager or Director reviews the list and confirms.
 *   Approve   a Finance Manager or Director approves confirmed guards: they are paid and
 *             recorded in the payment, and the money leaves the reserved account(s) then
 *             (SalaryFunding::settle). Only from the pay list.
 *
 *  Remove sends a guard back to pending (he shows on the Bank / MoMo page again); Add back
 *  puts him on the list again. A salary that changed after it was saved or confirmed is
 *  flagged and has to be confirmed again. Holding a salary takes it off the list.
 *  A payment closed with guards still on its list: move() takes them to the month's open
 *  payment of their channel, as Saved, so they are confirmed again against the new funds.
 *  A guard a client paid part of (receipt) is listed and paid for the balance: Salary::toPay().
 *  A salary whose net was never worked out (blank) cannot be saved, confirmed or approved: he
 *  would be marked paid with 0.00. A net worked out as 0.00 is not blank.
 *  Beyond the funds: blocked; a payroll approver (payroll.approve_ho) can go on with a reason.
 */
class PayList
{
    public const LIVE = ['saved', 'confirmed'];

    public static function canSave(?User $user): bool
    {
        // Put salaries on a pay list: whoever adds to payroll.
        return (bool) $user && (self::canDecide($user) || $user->canDo('payroll.create'));
    }

    public static function canDecide(?User $user): bool
    {
        // Confirm a pay list, go on beyond the funds: payroll's head-office approver.
        return (bool) $user?->canDo('payroll.approve_ho');
    }

    /** Why a guard is skipped when his net pay is still blank. */
    public const NO_NET = 'net pay not worked out yet: use Upload salaries, or press Update on his salary';

    /** Names of these salaries whose net pay is still blank and that are not paid yet. */
    public static function withoutNet(array $salaryIds): array
    {
        return Salary::with('employee')->whereIn('id', $salaryIds ?: [0])->where('payment_status', 'pending')->whereNull('net_salary')->get()
            ->map(fn ($s) => $s->employee?->name ?? 'Salary ' . $s->id)->all();
    }

    /** [salary_id => saved | confirmed] for salaries on a list now. */
    public static function statusMap(iterable $salaries): array
    {
        $ids = collect($salaries)->pluck('id')->filter()->all();

        return $ids ? DB::table('salary_pay_list')->whereIn('salary_id', $ids)->whereIn('status', self::LIVE)->pluck('status', 'salary_id')->map(fn ($s) => (string) $s)->all() : [];
    }

    /** Net of the salaries on a payment's list now (saved + confirmed), by status. */
    public static function listed(object|int $run, ?string $channel = null): array
    {
        $id = is_object($run) ? $run->id : $run;
        $rows = SalaryBalance::withPaid(DB::table('salary_pay_list')->join('salaries', 'salaries.id', '=', 'salary_pay_list.salary_id'))
            ->where('salary_pay_list.payment_run_id', $id)->whereIn('salary_pay_list.status', self::LIVE)
            ->when($channel === 'bank', fn ($q) => $q->whereRaw("LOWER(TRIM(COALESCE(salaries.payment_type,''))) = 'bank'"))
            ->when($channel === 'momo', fn ($q) => $q->whereRaw("LOWER(TRIM(COALESCE(salaries.payment_type,''))) <> 'bank'"))
            ->selectRaw('salary_pay_list.status, count(*) as n, sum(' . SalaryBalance::TO_PAY . ') as amount')->groupBy('salary_pay_list.status')->get()->keyBy('status');

        return [
            'saved' => ['n' => (int) ($rows['saved']->n ?? 0), 'amount' => round((float) ($rows['saved']->amount ?? 0), 2)],
            'confirmed' => ['n' => (int) ($rows['confirmed']->n ?? 0), 'amount' => round((float) ($rows['confirmed']->amount ?? 0), 2)],
        ];
    }

    /** Money still free to save (for one channel, or all): funds left less what is already on the list. */
    public static function free(object $run, ?string $channel = null): float
    {
        $l = self::listed($run, $channel);

        return round(SalaryFunding::left($run, $channel) - $l['saved']['amount'] - $l['confirmed']['amount'], 2);
    }

    // ------------------------------------------------------------------ save

    /**
     * Save ticked salaries to the pay list of their channel's open payment.
     *
     * @return array{saved: int, amount: float, skipped: array, problems: array, runs: array}
     */
    public static function save(array $salaryIds, ?string $reason = null): array
    {
        $out = ['saved' => 0, 'amount' => 0.0, 'skipped' => [], 'problems' => [], 'runs' => []];
        $onList = DB::table('salary_pay_list')->whereIn('salary_id', $salaryIds ?: [0])->whereIn('status', self::LIVE)->pluck('salary_id')->all();
        $salaries = Salary::with('employee')->whereIn('id', $salaryIds ?: [0])->get();
        $todo = $salaries->filter(function ($s) use ($onList, &$out) {
            if ($s->payment_status !== 'pending' || in_array($s->id, $onList)) {
                $out['skipped'][] = ($s->employee?->name ?? 'Salary ' . $s->id) . ($s->payment_status !== 'pending' ? ' (' . $s->payment_status . ')' : ' (already on the list)');

                return false;
            }
            if ($s->net_salary === null) {
                $out['skipped'][] = ($s->employee?->name ?? 'Salary ' . $s->id) . ' (' . self::NO_NET . ')';

                return false;
            }

            return true;
        });

        $groups = $todo->groupBy(fn ($s) => PaymentRuns::month($s->salary_month)->format('Y-m') . '|' . SalaryFunding::channelOf($s));
        $plan = [];
        foreach ($groups as $key => $group) {
            [$ym, $channel] = explode('|', $key);
            $amount = SalaryBalance::sum($group);
            $run = SalaryFunding::openRun($ym . '-01', $channel);
            $funded = SalaryFunding::isFunded($run, $channel);
            $free = $funded ? self::free($run, $channel) : 0.0;
            $label = SalaryFunding::CHANNELS[$channel];
            $problem = ! $funded
                ? 'No funds for ' . $label . ' salaries of ' . PaymentRuns::month($ym . '-01')->format('F Y') . ': fund them first (Accounts > Payments > Fund salaries).'
                : ($amount - $free > 0.004 ? 'These ' . $label . ' salaries (GH₵ ' . number_format($amount, 2) . ') are GH₵ ' . number_format($amount - $free, 2)
                    . ' more than the GH₵ ' . number_format($free, 2) . ' still free in ' . PaymentRuns::label($run) . ' (after the pay list). Untick some guards, or add funds.' : null);
            $plan[] = compact('ym', 'channel', 'amount', 'group', 'problem') + ['over' => $funded ? max(0, $amount - $free) : $amount];
            if ($problem) {
                $out['problems'][] = $problem;
            }
        }
        if ($out['problems']) {
            if (! self::canDecide(Auth::user()) || mb_strlen(trim((string) $reason)) < 5) {
                return $out;   // nothing saved
            }
            foreach ($plan as $p) {
                if ($p['problem']) {
                    SalaryFunding::override($p['ym'] . '-01', $p['channel'], $p['amount'], $p['over'], trim($reason), $p['group']->pluck('id')->all());
                }
            }
            $out['problems'] = [];
        }

        DB::transaction(function () use ($plan, &$out) {
            foreach ($plan as $p) {
                $run = SalaryFunding::openRun($p['ym'] . '-01', $p['channel']) ?? PaymentRuns::ensureOpenRun($p['ym'] . '-01', true, $p['channel']);
                foreach ($p['group'] as $s) {
                    DB::table('salary_pay_list')->updateOrInsert(['salary_id' => $s->id], [
                        'payment_run_id' => $run->id, 'status' => 'saved', 'net_at_save' => $s->toPay(),
                        'net_at_confirm' => null, 'saved_by' => Auth::id(), 'saved_at' => now(),
                        'confirmed_by' => null, 'confirmed_at' => null, 'removed_by' => null, 'removed_at' => null,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $out['saved']++;
                    $out['amount'] += $s->toPay();
                }
                SalaryBudget::remove($p['group']->pluck('id')->all());   // no longer only planned
                $out['runs'][$run->id] = PaymentRuns::label($run);
            }
        });

        return $out;
    }

    // ------------------------------------------------------------------ the list

    /** The list of a payment: rows with salary, guard, office, client, flags. */
    public static function rows(object $run): Collection
    {
        $list = DB::table('salary_pay_list')->where('payment_run_id', $run->id)->whereIn('status', self::LIVE)->get()->keyBy('salary_id');
        $salaries = Salary::with(['employee.role', 'role', 'field', 'client'])->whereIn('id', $list->keys()->all() ?: [0])->get()->keyBy('id');
        SalaryBalance::load($salaries);
        $users = DB::table('users')->whereIn('id', $list->pluck('saved_by')->merge($list->pluck('confirmed_by'))->filter()->unique()->all() ?: [0])->pluck('name', 'id');

        return $list->map(function ($row) use ($salaries, $users) {
            $s = $salaries->get($row->salary_id);
            $net = $s ? $s->toPay() : 0.0;   // what this payment pays: the balance when a client paid part
            $was = $row->status === 'confirmed' ? (float) $row->net_at_confirm : (float) $row->net_at_save;

            return (object) [
                'id' => $row->salary_id, 'status' => $row->status, 'salary' => $s, 'net' => $net,
                'changed' => abs($net - round($was, 2)) > 0.004 ? $was : null,
                'not_pending' => $s && $s->payment_status !== 'pending' ? $s->payment_status : null,
                'by' => $row->status === 'confirmed' ? ($users[$row->confirmed_by] ?? '') : ($users[$row->saved_by] ?? ''),
                'at' => $row->status === 'confirmed' ? $row->confirmed_at : $row->saved_at,
            ];
        })->sortBy(fn ($r) => [$r->status === 'saved' ? 0 : 1, $r->salary?->field?->name, $r->salary?->employee?->name])->values();
    }

    /**
     * Who this payment has paid: guards stay on its list as Paid once they are approved. From the
     * payments themselves, so the list always adds up to "paid" on the payment (top-ups and pay
     * differences too, whatever page they were approved on). An unapproved guard leaves it: his
     * money went back. Same shape as rows(); nothing here can be ticked.
     */
    public static function paidRows(object $run): Collection
    {
        $pays = DB::table('salary_payments')->leftJoin('salary_top_ups', 'salary_top_ups.id', '=', 'salary_payments.salary_top_up_id')
            ->where('salary_payments.payment_run_id', $run->id)->orderBy('salary_payments.id')
            ->get(['salary_payments.salary_id', 'salary_payments.salary_top_up_id', 'salary_payments.amount', 'salary_payments.user_id', 'salary_payments.created_at',
                'salary_payments.kind', 'salary_top_ups.salary_id as top_up_of']);
        $ids = $pays->map(fn ($p) => $p->salary_id ?? $p->top_up_of)->filter()->unique();
        $salaries = collect();
        foreach ($ids->chunk(1000) as $chunk) {
            $salaries = $salaries->union(Salary::with(['employee.role', 'role', 'field', 'client'])->whereIn('id', $chunk->values()->all())->get()->keyBy('id'));
        }
        $users = DB::table('users')->whereIn('id', $pays->pluck('user_id')->filter()->unique()->values()->all() ?: [0])->pluck('name', 'id');

        // A salary and its later differences are one line; a top-up is its own.
        return $pays->groupBy(fn ($p) => $p->salary_top_up_id ? 'topup-' . $p->salary_top_up_id : 'paid-' . $p->salary_id)->map(function ($mine, $key) use ($salaries, $users) {
            $p = $mine->last();
            $s = $salaries->get($p->salary_id ?? $p->top_up_of);
            $topUp = $p->salary_top_up_id !== null;

            return (object) [
                'id' => $key, 'status' => 'paid', 'salary' => $s, 'net' => round((float) $mine->sum('amount'), 2),
                'changed' => null, 'top_up' => $topUp, 'difference' => ! $topUp && $mine->contains('kind', 'difference'),
                'not_pending' => $s && ! $topUp && $s->payment_status !== 'approved' ? $s->payment_status : null,
                'by' => $users[$p->user_id] ?? '', 'at' => $p->created_at,
            ];
        })->sortBy(fn ($r) => [$r->salary?->field?->name, $r->salary?->employee?->name])->values();
    }

    /** How many lines paidRows() has. */
    public static function paidCount(object $run): int
    {
        return (int) DB::table('salary_payments')->where('payment_run_id', $run->id)
            ->selectRaw('COUNT(DISTINCT salary_id) + COUNT(DISTINCT salary_top_up_id) as n')->value('n');
    }

    /** Removed today from this payment's list (for "Add back"). */
    public static function removedToday(object $run): Collection
    {
        return DB::table('salary_pay_list')->join('salaries', 'salaries.id', '=', 'salary_pay_list.salary_id')
            ->leftJoin('employees', 'employees.id', '=', 'salaries.employee_id')
            ->where('payment_run_id', $run->id)->where('salary_pay_list.status', 'removed')->where('removed_at', '>=', now()->startOfDay())
            ->where('salaries.payment_status', 'pending')
            ->get(['salary_pay_list.salary_id', 'employees.name', DB::raw(SalaryBalance::sql() . ' as net_salary')]);
    }

    /** Confirm saved salaries (what is to pay of them now is what gets approved). */
    public static function confirm(object $run, array $ids): int
    {
        $n = 0;
        foreach (DB::table('salary_pay_list')->where('payment_run_id', $run->id)->whereIn('salary_id', $ids ?: [0])->where('status', 'saved')->get() as $row) {
            $s = Salary::find($row->salary_id);
            if (! $s || $s->payment_status !== 'pending' || $s->net_salary === null) {
                continue;
            }
            DB::table('salary_pay_list')->where('id', $row->id)->update([
                'status' => 'confirmed', 'net_at_confirm' => $s->toPay(),
                'confirmed_by' => Auth::id(), 'confirmed_at' => now(), 'updated_at' => now(),
            ]);
            $n++;
        }

        return $n;
    }

    /**
     * Approve confirmed salaries: paid and recorded in the payment. A salary that changed
     * since it was confirmed goes back to Saved instead.
     *
     * @return array{approved: int, amount: float, changed: array, problem: ?string}
     */
    public static function approve(object $run, array $ids, ?string $reason = null): array
    {
        $rows = DB::table('salary_pay_list')->where('payment_run_id', $run->id)->whereIn('salary_id', $ids ?: [0])->where('status', 'confirmed')->get();
        $salaries = Salary::with('employee')->whereIn('id', $rows->pluck('salary_id')->all() ?: [0])->get()->keyBy('id');
        $changed = [];
        $ok = collect();
        foreach ($rows as $row) {
            $s = $salaries->get($row->salary_id);
            if (! $s || $s->payment_status !== 'pending' || $s->net_salary === null) {
                continue;
            }
            if (abs($s->toPay() - round((float) $row->net_at_confirm, 2)) > 0.004) {
                DB::table('salary_pay_list')->where('id', $row->id)->update(['status' => 'saved', 'net_at_save' => $s->toPay(), 'updated_at' => now()]);
                $changed[] = ($s->employee?->name ?? 'Salary ' . $s->id) . ' (' . number_format((float) $row->net_at_confirm, 2) . ' → ' . number_format($s->toPay(), 2) . ')';
                continue;
            }
            $ok->push($s);
        }
        $amount = SalaryBalance::sum($ok);
        if ($ok->isEmpty()) {
            return ['approved' => 0, 'amount' => 0.0, 'changed' => $changed, 'problem' => null];
        }

        // A payment can pay Bank and MoMo: each channel is checked against its own funds.
        $checks = [];
        foreach ($ok->groupBy(fn ($s) => SalaryFunding::channelOf($s)) as $channel => $group) {
            $sum = SalaryBalance::sum($group);
            $checks[] = [$channel, $sum, SalaryFunding::check($run->salary_month, $channel, $sum), $group->pluck('id')->all()];
        }
        $problems = array_filter(array_map(fn ($c) => $c[2]['problem'], $checks));
        if ($problems) {
            if (mb_strlen(trim((string) $reason)) < 5) {
                return ['approved' => 0, 'amount' => 0.0, 'changed' => $changed, 'problem' => implode(' ', $problems) . ' To approve anyway, give a reason.'];
            }
            foreach ($checks as [$channel, $sum, $check, $ids]) {
                if ($check['problem']) {
                    SalaryFunding::override($run->salary_month, $channel, $sum, $check['over'], trim($reason), $ids);
                }
            }
        }

        DB::transaction(function () use ($ok, $run) {
            foreach ($ok as $s) {
                $s->payment_status = 'approved';
                $s->approval_date = now();
                $s->user_id2 = Auth::id();
                $s->save();
                PaymentRuns::recordSalary($s, 'approve');
                DB::table('salary_pay_list')->where('salary_id', $s->id)->update(['status' => 'approved', 'approved_by' => Auth::id(), 'approved_at' => now(), 'updated_at' => now()]);
            }
            // The approved salaries are paid out of the reserved account(s) now: one payment per account.
            SalaryFunding::settleMonth($run->salary_month);
        });

        return ['approved' => $ok->count(), 'amount' => $amount, 'changed' => $changed, 'problem' => null];
    }

    /** Take salaries off the list: back to pending on the Bank / MoMo pages. */
    public static function remove(object $run, array $ids): int
    {
        return DB::table('salary_pay_list')->where('payment_run_id', $run->id)->whereIn('salary_id', $ids ?: [0])->whereIn('status', self::LIVE)
            ->update(['status' => 'removed', 'removed_by' => Auth::id(), 'removed_at' => now(), 'updated_at' => now()]);
    }

    // ------------------------------------------------------------------ move on from a closed payment

    /**
     * Where the guards left on a closed payment's list can go: per channel, how many wait and
     * the month's open funded payment (null when there is none yet) with what is free in it.
     *
     * @return array<string, array{n: int, amount: float, run: ?object, label: ?string, free: float}>
     */
    public static function moveTargets(object $run): array
    {
        $out = [];
        foreach (array_keys(SalaryFunding::CHANNELS) as $channel) {
            $l = self::listed($run, $channel);
            if (! ($n = $l['saved']['n'] + $l['confirmed']['n'])) {
                continue;
            }
            $to = SalaryFunding::openRun($run->salary_month, $channel);
            $to = $to && (int) $to->id !== (int) $run->id && SalaryFunding::isFunded($to, $channel) ? $to : null;
            $out[$channel] = [
                'n' => $n, 'amount' => round($l['saved']['amount'] + $l['confirmed']['amount'], 2),
                'run' => $to, 'label' => $to ? PaymentRuns::label($to) : null, 'free' => $to ? self::free($to, $channel) : 0.0,
            ];
        }

        return $out;
    }

    /**
     * Move guards left on a CLOSED payment's list to the month's open payment of their channel
     * (Bank and MoMo may go to different payments). They arrive as Saved: a confirmation was
     * given for the old payment. Nothing is paid and no money moves here.
     *
     * Each channel moves whole or stays whole: it stays when no open payment is funded for it,
     * or when it is more than what is free there - unless a payroll approver gives a reason.
     *
     * @return array{moved: int, amount: float, runs: array<int, string>, skipped: array, problems: array}
     */
    public static function move(object $from, array $ids, ?string $reason = null): array
    {
        return DB::transaction(function () use ($from, $ids, $reason) {
            $out = ['moved' => 0, 'amount' => 0.0, 'runs' => [], 'skipped' => [], 'problems' => []];
            $rows = DB::table('salary_pay_list')->where('payment_run_id', $from->id)->whereIn('salary_id', $ids ?: [0])
                ->whereIn('status', self::LIVE)->lockForUpdate()->get()->keyBy('salary_id');
            $salaries = Salary::with('employee')->whereIn('id', $rows->keys()->all() ?: [0])->get()
                ->filter(function ($s) use (&$out) {
                    if ($s->payment_status === 'pending') {
                        return true;
                    }
                    $out['skipped'][] = ($s->employee?->name ?? 'Salary ' . $s->id) . ' (' . $s->payment_status . ')';

                    return false;
                });

            foreach ($salaries->groupBy(fn ($s) => SalaryFunding::channelOf($s)) as $channel => $group) {
                $label = SalaryFunding::CHANNELS[$channel];
                $amount = SalaryBalance::sum($group);
                $to = SalaryFunding::openRun($from->salary_month, $channel);
                if (! $to || (int) $to->id === (int) $from->id || ! SalaryFunding::isFunded($to, $channel)) {
                    $out['problems'][] = $group->count() . ' ' . $label . ' not moved: no open payment is funded for ' . $label . ' salaries of '
                        . PaymentRuns::month($from->salary_month)->format('F Y') . '. Fund it first (Accounts > Fund salaries).';
                    continue;
                }
                // Savers of the same payment take turns, so two moves cannot both use the same free money.
                DB::table('payment_runs')->where('id', $to->id)->lockForUpdate()->first();
                $free = self::free($to, $channel);
                $over = round($amount - $free, 2);
                if ($over > 0.004) {
                    $can = self::canDecide(Auth::user());
                    if (! $can || mb_strlen(trim((string) $reason)) < 5) {
                        $out['problems'][] = $group->count() . ' ' . $label . ' not moved: GH₵ ' . number_format($amount, 2) . ' is GH₵ ' . number_format($over, 2)
                            . ' more than the GH₵ ' . number_format($free, 2) . ' still free in ' . PaymentRuns::label($to)
                            . '. Untick some guards, or add funds' . ($can ? ', or give a reason to move them anyway.' : '.');
                        continue;
                    }
                    SalaryFunding::override($from->salary_month, $channel, $amount, $over, trim($reason), $group->pluck('id')->all());
                }
                foreach ($group as $s) {
                    $row = $rows[$s->id];
                    DB::table('salary_pay_list')->where('id', $row->id)->update([
                        'payment_run_id' => $to->id, 'status' => 'saved',
                        // The net last agreed, not today's: a salary changed since then is still flagged.
                        'net_at_save' => $row->status === 'confirmed' ? $row->net_at_confirm : $row->net_at_save,
                        'net_at_confirm' => null, 'confirmed_by' => null, 'confirmed_at' => null,
                        'saved_by' => Auth::id(), 'saved_at' => now(), 'updated_at' => now(),
                    ]);
                }
                $out['moved'] += $group->count();
                $out['amount'] = round($out['amount'] + $amount, 2);
                $out['runs'][$to->id] = PaymentRuns::label($to);
            }

            return $out;
        });
    }

    /** Held, unapproved or deleted elsewhere: off any list. */
    public static function drop(array $salaryIds): void
    {
        DB::table('salary_pay_list')->whereIn('salary_id', $salaryIds ?: [0])->whereIn('status', self::LIVE)
            ->update(['status' => 'removed', 'removed_by' => Auth::id(), 'removed_at' => now(), 'updated_at' => now()]);
    }
}

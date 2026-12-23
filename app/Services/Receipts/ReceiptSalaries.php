<?php

namespace App\Services\Receipts;

use App\Models\Receipt;
use App\Models\ReceiptAllocation;
use App\Models\Salary;
use App\Support\PaymentRuns;
use App\Support\PayList;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Pay salary with a receipt.
 *
 * Rarely a client pays guards at its location their salary itself and deducts it from what
 * it pays on our invoice. The invoice is still fully settled: money + the salaries the client
 * paid (a deduction). The guards are fully paid: by the client, not from our bank or wallet.
 *
 * On the receipt the cashier ticks "Pay salary", picks the salary month and ticks the guards
 * posted at the client that month (guard_postings, by shift):
 *   - salary generated (pending / on hold): the amount starts at what is left of its net (which
 *     already has the month's earnings and deductions on it). When the client paid only its own
 *     part (the guard also worked at another location), the cashier types that part.
 *   - salary not generated yet: "awaiting"; the cashier types what the client paid. When the
 *     month's salaries are generated the line is linked to the salary (linkAwaiting()).
 *   - salary already paid (approved), paid with another receipt, or rejected: shown, not pickable.
 *
 * Paid in part: the salary stays pending (or on hold) and only the balance is left to pay, by the
 * company through the pay list (App\Support\SalaryBalance) or by another client with its receipt.
 *
 * A salary fully paid with receipts is approved at once. Either way the client's amount is recorded in salary_payments with no
 * payment run (payment_run_id null, receipt_id set): no funding, no pay list, no money leaves
 * a bank or wallet. It stays in gross, deductions, SSNIT, PAYE and cost to company. The salary
 * payments report shows it in its own "Paid with receipts" column.
 *
 * The salaries' total is part of the receipt's deduction (receipts.dAmount / allocation
 * deduction_amount) and kept apart in salary_amount for the reports and the client ledger.
 * Editing or voiding the receipt takes back what it paid (release()): a salary is pending again
 * for that amount. Guards left as they were on an edited receipt are not touched.
 */
class ReceiptSalaries
{
    public const SOURCE = 'receipt';

    /* ------------------------------------------------------------------
     | Input
     * ------------------------------------------------------------------ */

    /**
     * pay_salary[on]=1, pay_salary[month]=YYYY-MM, pay_salary[pick][key]=1,
     * pay_salary[amount][key]=… (keys: s<salary id> or e<employee id> for awaiting).
     *
     * @return array{on: bool, month: ?string, pick: array<string, bool>, amount: array<string, mixed>}
     */
    public static function input(Request $request): array
    {
        $in = (array) $request->input('pay_salary', []);

        return [
            'on' => in_array($in['on'] ?? null, ['1', 'on', 1, true], true),
            'month' => self::monthOf($in['month'] ?? null)?->format('Y-m'),
            'pick' => array_map(fn () => true, array_filter((array) ($in['pick'] ?? []), fn ($v) => in_array($v, ['1', 'on', 1, true], true))),
            'amount' => (array) ($in['amount'] ?? []),
        ];
    }

    public static function monthOf($value): ?Carbon
    {
        if (! $value || ! preg_match('/^\d{4}-\d{2}(-\d{2})?$/', (string) $value)) {
            return null;
        }

        return Carbon::parse(strlen((string) $value) === 7 ? $value . '-01' : $value)->startOfMonth();
    }

    /**
     * Months to choose from on the form, newest first: from the month after the latest payroll
     * back a year. The default is the latest month with salaries (it mostly happens after
     * salaries are generated).
     *
     * @return array{0: array<string, string>, 1: string} [Y-m => label], default Y-m
     */
    public static function months(): array
    {
        $latest = DB::table('salaries')->where('salary_month', '>', '2000-01-01')->max('salary_month');
        $default = ($latest ? Carbon::parse($latest) : now())->startOfMonth();
        $out = [];
        for ($m = $default->copy()->addMonth(), $i = 0; $i < 14; $i++, $m->subMonth()) {
            $out[$m->format('Y-m')] = $m->format('F Y');
        }

        return [$out, $default->format('Y-m')];
    }

    /* ------------------------------------------------------------------
     | The guards of a client for a month
     * ------------------------------------------------------------------ */

    /**
     * Everyone who can be paid with a receipt of this client for the month: guards posted at the
     * client in the month (any day of it), and anyone whose salary that month is under the client.
     * One row per salary, or per guard while his salary is not generated.
     *
     * @return Collection<int, object{key, employee_id, name, staff_no, shift, salary_id, net, status, state, note, amount, max, pickable, on_list}>
     */
    public function guards(int $clientId, $month, ?int $receiptId = null): Collection
    {
        $m = self::monthOf($month instanceof Carbon ? $month->toDateString() : $month) ?? now()->startOfMonth();
        [$from, $to] = [$m->toDateString(), $m->copy()->endOfMonth()->toDateString()];

        $postings = DB::table('guard_postings')->where('client_id', $clientId)
            ->where('started_on', '<=', $to)
            ->where(fn ($q) => $q->whereNull('ended_on')->orWhere('ended_on', '>=', $from))
            ->orderBy('started_on')->get(['employee_id', 'shift']);
        $shiftOf = [];
        foreach ($postings as $p) {
            $shiftOf[(int) $p->employee_id] = $p->shift;      // the latest posting in the month wins
        }

        $salaries = Salary::whereBetween('salary_month', [$from, $to])
            ->where(fn ($q) => $q->where('client_id', $clientId)->orWhereIn('employee_id', array_keys($shiftOf) ?: [0]))
            ->get(['id', 'employee_id', 'client_id', 'shift', 'net_salary', 'payment_status', 'payment_type', 'paid_by_receipt_id']);

        // Lines already on this receipt (also guards no longer posted there) and awaiting lines elsewhere.
        $mine = $receiptId ? DB::table('receipt_salary_payments')->where('receipt_id', $receiptId)->where('salary_month', $from)->get() : collect();
        $awaitingElsewhere = DB::table('receipt_salary_payments')->where('salary_month', $from)->whereNull('salary_id')
            ->when($receiptId, fn ($q) => $q->where('receipt_id', '!=', $receiptId))->get()->groupBy('employee_id');
        // Paid already of each salary, not counting this receipt: the rest is the most it can pay.
        $paidElse = DB::table('salary_payments')->whereIn('salary_id', $salaries->pluck('id')->all() ?: [0])
            ->when($receiptId, fn ($q) => $q->where(fn ($w) => $w->whereNull('receipt_id')->orWhere('receipt_id', '!=', $receiptId)))
            ->selectRaw('salary_id, SUM(amount) as paid')->groupBy('salary_id')->pluck('paid', 'salary_id');

        $employeeIds = collect(array_keys($shiftOf))->merge($salaries->pluck('employee_id'))->merge($mine->pluck('employee_id'))
            ->map(fn ($v) => (int) $v)->unique()->values();
        $names = DB::table('employees')->whereIn('id', $employeeIds->all() ?: [0])->pluck('name', 'id');
        $onList = DB::table('salary_pay_list')->whereIn('salary_id', $salaries->pluck('id')->all() ?: [0])->whereIn('status', PayList::LIVE)->pluck('salary_id')->flip();
        $paidIn = $this->paidIn($salaries->where('payment_status', 'approved')->whereNull('paid_by_receipt_id')->pluck('id')->all());

        $rows = collect();
        $withSalary = [];
        foreach ($salaries as $s) {
            $withSalary[(int) $s->employee_id] = true;
            $line = $mine->first(fn ($l) => (int) $l->salary_id === (int) $s->id && $l->status === 'paid');
            $before = round((float) ($paidElse[$s->id] ?? 0), 2);
            $max = max(0.0, round((float) $s->net_salary - $before, 2));
            $state = match (true) {
                (bool) $line => 'mine',
                (bool) $s->paid_by_receipt_id => 'other_receipt',
                $s->payment_status === 'approved' => 'paid',
                $s->payment_status === 'rejected' => 'rejected',
                default => 'open',
            };
            $note = match ($state) {
                'other_receipt' => 'Paid with receipt ' . receipt_no($s->paid_by_receipt_id),
                'paid' => 'Already paid' . ($paidIn[$s->id] ?? ''),
                'rejected' => 'Salary rejected',
                default => trim(($s->payment_status === 'hold' ? 'On hold. ' : '')
                    . ($before > 0 ? number_format($before, 2) . ' already paid: ' . number_format($max, 2) . ' left. ' : '')
                    . (isset($onList[$s->id]) ? 'On the pay list: it is taken off.' : '')),
            };
            $rows->push((object) [
                'key' => 's' . $s->id,
                'employee_id' => (int) $s->employee_id,
                'name' => $names[$s->employee_id] ?? 'Employee ' . $s->employee_id,
                'staff_no' => employee_no($s->employee_id),
                'shift' => $this->shiftLabel($shiftOf[(int) $s->employee_id] ?? $s->shift),
                'salary_id' => (int) $s->id,
                'net' => round((float) $s->net_salary, 2),
                'status' => $s->payment_status,
                'state' => $state,
                'note' => $note,
                'amount' => $line ? round((float) $line->amount, 2) : $max,
                'max' => $max,
                'pickable' => in_array($state, ['open', 'mine'], true),
                'on_list' => isset($onList[$s->id]),
                'checked' => $state === 'mine',
                'elsewhere' => (int) $s->client_id !== $clientId,
            ]);
        }

        foreach ($employeeIds as $eid) {
            if (isset($withSalary[$eid])) {
                continue;
            }
            $line = $mine->firstWhere('employee_id', $eid);
            // Another receipt of this client already pays him; another client's receipt may pay its own part.
            $others = $awaitingElsewhere->get($eid) ?? collect();
            $other = $others->firstWhere('client_id', $clientId);
            $rows->push((object) [
                'key' => 'e' . $eid,
                'employee_id' => $eid,
                'name' => $names[$eid] ?? 'Employee ' . $eid,
                'staff_no' => employee_no($eid),
                'shift' => $this->shiftLabel($shiftOf[$eid] ?? $line?->shift),
                'salary_id' => null,
                'net' => null,
                'status' => null,
                'state' => $other ? 'other_receipt' : ($line ? 'mine' : 'awaiting'),
                'note' => $other ? 'Awaiting salary on receipt ' . receipt_no($other->receipt_id) : 'Salary not generated yet: type what the client paid.'
                    . ($others->isNotEmpty() ? ' Another client paid him ' . number_format((float) $others->sum('amount'), 2) . ' on ' . $others->map(fn ($o) => receipt_no($o->receipt_id))->implode(', ') . '.' : ''),
                'amount' => $line ? round((float) $line->amount, 2) : null,
                'max' => null,
                'pickable' => ! $other,
                'on_list' => false,
                'checked' => (bool) $line,
                'elsewhere' => false,
            ]);
        }

        $order = ['Day' => 0, 'Night' => 1, 'Rotate' => 2, '' => 3];

        return $rows->sortBy([fn ($a, $b) => ($order[$a->shift ?? ''] ?? 3) <=> ($order[$b->shift ?? ''] ?? 3), fn ($a, $b) => strcasecmp($a->name, $b->name)])->values();
    }

    /** " (Payment 2 · MoMo)" for salaries already approved. */
    private function paidIn(array $salaryIds): array
    {
        $out = [];
        $rows = DB::table('salary_payments')->leftJoin('payment_runs', 'payment_runs.id', '=', 'salary_payments.payment_run_id')
            ->whereIn('salary_payments.salary_id', $salaryIds ?: [0])->where('salary_payments.kind', 'salary')
            ->get(['salary_payments.salary_id', 'payment_runs.number', 'payment_runs.channel']);
        foreach ($rows as $r) {
            $out[$r->salary_id] = $r->number ? ' (Payment ' . $r->number . ($r->channel ? ' · ' . (\App\Support\SalaryFunding::CHANNELS[$r->channel] ?? $r->channel) : '') . ')' : '';
        }

        return $out;
    }

    private function shiftLabel($shift): ?string
    {
        $s = strtolower(trim((string) $shift));

        return $s === '' ? null : ucfirst($s);
    }

    /* ------------------------------------------------------------------
     | Checking what was ticked
     * ------------------------------------------------------------------ */

    /**
     * The lines to pay from what was ticked, and their total.
     *
     * @return array{month: ?string, lines: array<int, array>, total: float}
     */
    public function resolve(int $clientId, array $input, ?int $receiptId = null): array
    {
        $empty = ['month' => $input['month'] ?? null, 'lines' => [], 'total' => 0.0];
        if (empty($input['on']) || empty($input['pick'])) {
            return $empty;
        }
        if (! $input['month']) {
            throw ValidationException::withMessages(['pay_salary' => 'Pay salary: choose the salary month.']);
        }

        $guards = $this->guards($clientId, $input['month'], $receiptId)->keyBy('key');
        $lines = [];
        $errors = [];
        foreach (array_keys($input['pick']) as $key) {
            $g = $guards->get($key);
            if (! $g) {
                $errors[] = 'Pay salary: a ticked guard is no longer under this client for ' . Carbon::parse($input['month'] . '-01')->format('F Y') . '. Reload the page.';
                continue;
            }
            if (! $g->pickable) {
                $errors[] = 'Pay salary: ' . $g->name . ' cannot be paid with this receipt (' . lcfirst($g->note) . ').';
                continue;
            }
            // Nothing sent for a generated salary: all that is left of it.
            $sent = array_key_exists($key, $input['amount']);   // an emptied box is not "all of it"
            $amount = ! $sent && $g->salary_id ? (float) $g->amount : round((float) ($input['amount'][$key] ?? 0), 2);
            if ($amount <= 0) {
                $errors[] = 'Pay salary: ' . ($g->salary_id && $g->max <= 0 ? $g->name . ' has no net salary to pay.' : 'enter what the client paid ' . $g->name . '.');
                continue;
            }
            // Never more than what is left of the salary (a line already on this receipt can stay as it is).
            $kept = $g->state === 'mine' && abs($amount - (float) $g->amount) < 0.005;
            if ($g->salary_id && ! $kept && $amount - $g->max > 0.004) {
                $errors[] = 'Pay salary: ' . $g->name . ' is owed GH₵' . number_format($g->max, 2) . ', so the client cannot have paid GH₵' . number_format($amount, 2) . ' of it.';
                continue;
            }
            $lines[] = ['employee_id' => $g->employee_id, 'salary_id' => $g->salary_id, 'shift' => $g->shift, 'amount' => round($amount, 2), 'name' => $g->name];
        }
        if ($errors) {
            throw ValidationException::withMessages(['pay_salary' => array_values(array_unique($errors))]);
        }

        return ['month' => $input['month'], 'lines' => $lines, 'total' => round(array_sum(array_column($lines, 'amount')), 2)];
    }

    /**
     * Put the salaries on the ticked invoices, oldest first. The receipt form writes them into
     * each invoice's Deduction, so they are first taken out of the deductions sent (no double
     * count); anything not covered there is added to the deduction, within what the invoice still
     * owes after WHT and VAT. Adds 'salary' to each line ('deduction' stays the whole deduction).
     */
    public static function spread(array $lines, float $total): array
    {
        $left = round($total, 2);
        // 1. Within the deductions entered.
        foreach ($lines as &$line) {
            $take = min(round((float) ($line['deduction'] ?? 0), 2), $left);
            $line['salary'] = $take;
            $left = round($left - $take, 2);
        }
        unset($line);
        // 2. The rest on top of the deductions, within what each invoice still owes.
        foreach ($lines as &$line) {
            if ($left <= 0) {
                break;
            }
            $credits = round((float) ($line['wht'] ?? 0) + (float) ($line['vat7'] ?? 0) + (float) ($line['deduction'] ?? 0), 2);
            $room = max(0.0, round((float) $line['outstanding'] - $credits, 2));
            $take = min($room, $left);
            $line['salary'] = round($line['salary'] + $take, 2);
            $line['deduction'] = round((float) ($line['deduction'] ?? 0) + $take, 2);
            $left = round($left - $take, 2);
        }
        unset($line);
        if ($left > ReceiptAllocator::TOLERANCE) {
            throw ValidationException::withMessages(['pay_salary' => $lines
                ? 'Pay salary: the salaries (GH₵' . number_format($total, 2) . ') are GH₵' . number_format($left, 2) . ' more than the ticked invoice(s) still owe. Tick the invoice(s) the client deducted them from.'
                : 'Pay salary: tick the invoice(s) the client deducted the salaries from.']);
        }

        return $lines;
    }

    /* ------------------------------------------------------------------
     | Paying and taking back
     * ------------------------------------------------------------------ */

    /**
     * Make the receipt's salary lines these. Lines that did not change stay (so a receipt can be
     * edited after the company paid the balance of a guard on it); the others are taken back and
     * the new ones linked and paid.
     */
    public function apply(Receipt $receipt, array $resolved): void
    {
        DB::transaction(function () use ($receipt, $resolved) {
            $month = $resolved['lines'] ? Carbon::parse($resolved['month'] . '-01')->toDateString() : null;
            $old = DB::table('receipt_salary_payments')->where('receipt_id', $receipt->id)->lockForUpdate()->get();
            $same = fn ($o, $l) => (int) $o->employee_id === (int) $l['employee_id'] && (int) $o->salary_id === (int) $l['salary_id']
                && Carbon::parse($o->salary_month)->toDateString() === $month && abs((float) $o->amount - $l['amount']) < 0.005;
            $new = array_filter($resolved['lines'], fn ($l) => ! $old->contains(fn ($o) => $same($o, $l)));
            $gone = $old->filter(fn ($o) => ! collect($resolved['lines'])->contains(fn ($l) => $same($o, $l)));
            $this->releaseLines($receipt, $gone);

            foreach ($new as $l) {
                $id = DB::table('receipt_salary_payments')->insertGetId([
                    'receipt_id' => $receipt->id,
                    'client_id' => $receipt->client_id,
                    'employee_id' => $l['employee_id'],
                    'salary_month' => $month,
                    'salary_id' => null,
                    'shift' => $l['shift'],
                    'amount' => $l['amount'],
                    'status' => 'awaiting',
                    'user_id' => Auth::id(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                if ($l['salary_id']) {
                    $salary = Salary::lockForUpdate()->findOrFail($l['salary_id']);
                    // Paid or changed by someone else since the form was checked.
                    if ($salary->payment_status === 'approved' || $l['amount'] - $this->left($salary) > 0.004) {
                        throw ValidationException::withMessages(['pay_salary' => 'Pay salary: the salary of ' . $l['name'] . ' was just paid or changed. Reload the page.']);
                    }
                    $this->link($id, $salary);
                }
            }
        });
    }

    /** What is left to pay of a salary, after every payment recorded for it. */
    private function left(Salary $salary): float
    {
        return round((float) $salary->net_salary - PaymentRuns::paidForSalary($salary->id), 2);
    }

    /**
     * Pay a salary with a receipt line: all of it, or the client's part. With a balance left the
     * salary keeps its status, to be paid through the pay list or with another client's receipt.
     */
    private function link(int $lineId, Salary $salary): void
    {
        $line = DB::table('receipt_salary_payments')->find($lineId);
        if ($salary->payment_status === 'approved' || $salary->paid_by_receipt_id) {
            // Paid already (the line was waiting and the salary was paid another way): flagged.
            DB::table('receipt_salary_payments')->where('id', $lineId)->update([
                'salary_id' => $salary->id, 'status' => 'conflict', 'updated_at' => now(),
                'note' => 'Salary was already paid' . ($salary->paid_by_receipt_id ? ' with receipt ' . receipt_no($salary->paid_by_receipt_id) : '') . ': recover the double payment.',
            ]);

            return;
        }

        // Off the pay list: it was saved there with another amount.
        PayList::drop([$salary->id]);
        DB::table('salary_payments')->insert([
            'payment_run_id' => null,
            'receipt_id' => $line->receipt_id,
            'salary_month' => PaymentRuns::month($salary->salary_month)->toDateString(),
            'salary_id' => $salary->id,
            'kind' => 'salary',
            'source' => self::SOURCE,
            'amount' => round((float) $line->amount, 2),
            'net_at_payment' => round((float) $salary->net_salary, 2),
            'user_id' => Auth::id(),
            'created_at' => now(),
        ]);
        DB::table('receipt_salary_payments')->where('id', $lineId)->update(['salary_id' => $salary->id, 'status' => 'paid', 'note' => null, 'updated_at' => now()]);
        $salary->clientPart = null;
        if ($this->left($salary) < 0.005) {
            $this->paidByReceipt($salary, (int) $line->receipt_id);
        }
    }

    /** Nothing left to pay: approved, by the receipt that completed it. */
    private function paidByReceipt(Salary $salary, int $receiptId): void
    {
        $salary->payment_status = 'approved';
        $salary->approval_date = now();
        $salary->user_id2 = Auth::id() ?? $salary->user_id2;
        $salary->paid_by_receipt_id = $receiptId;
        $salary->save();
    }

    /** A pending salary whose net went down to what clients already paid: it is paid. */
    public function settleIfCovered(Salary $salary): void
    {
        $receiptId = DB::table('salary_payments')->where('salary_id', $salary->id)->whereNotNull('receipt_id')->orderByDesc('id')->value('receipt_id');
        if ($receiptId && $this->left($salary) < 0.005) {
            PayList::drop([$salary->id]);
            $this->paidByReceipt($salary, (int) $receiptId);
        }
    }

    /**
     * Take the receipt's salaries back: what it paid is owed again (the salary is pending, on the
     * Bank / MoMo pages) and the lines are removed. Refused when the company paid the balance
     * (or a difference) from a bank or wallet, so nothing is lost silently.
     */
    public function release(Receipt $receipt): void
    {
        $this->releaseLines($receipt, DB::table('receipt_salary_payments')->where('receipt_id', $receipt->id)->get());
    }

    private function releaseLines(Receipt $receipt, Collection $lines): void
    {
        if ($lines->isEmpty()) {
            return;
        }
        $salaryIds = $lines->where('status', 'paid')->pluck('salary_id')->filter()->all();
        $blocked = DB::table('salary_payments')->whereIn('salary_id', $salaryIds ?: [0])
            ->whereNull('receipt_id')->pluck('salary_id')->unique();
        if ($blocked->isNotEmpty()) {
            $names = DB::table('salaries')->leftJoin('employees', 'employees.id', '=', 'salaries.employee_id')->whereIn('salaries.id', $blocked->all())->pluck('employees.name');
            throw ValidationException::withMessages(['pay_salary' => 'The salary of ' . $names->implode(', ') . ' was paid with this receipt and the balance from our bank or wallet. Unapprove that balance first on the Bank / MoMo salary page, then change the receipt.']);
        }

        foreach (Salary::whereIn('id', $salaryIds ?: [0])->lockForUpdate()->get() as $salary) {
            DB::table('salary_payments')->where('salary_id', $salary->id)->where('receipt_id', $receipt->id)->delete();
            if ($salary->payment_status === 'approved') {   // paid in part: it never left pending / on hold
                $salary->payment_status = 'pending';
                $salary->approval_date = null;
                $salary->paid_by_receipt_id = null;
                $salary->user_id2 = Auth::id() ?? $salary->user_id2;
                $salary->save();
            }
        }
        DB::table('receipt_salary_payments')->whereIn('id', $lines->pluck('id')->all())->delete();
    }

    /* ------------------------------------------------------------------
     | Awaiting lines: linked when the month's salaries are generated
     * ------------------------------------------------------------------ */

    /** A salary was created: pay it with the receipt(s) waiting for it, if any (one per client). */
    public function linkSalary(Salary $salary): void
    {
        if (! $salary->employee_id || ! $salary->salary_month) {
            return;
        }
        $lines = DB::table('receipt_salary_payments')->whereNull('salary_id')->where('status', 'awaiting')
            ->where('employee_id', $salary->employee_id)->where('salary_month', PaymentRuns::month($salary->salary_month)->toDateString())
            ->orderBy('id')->get();
        foreach ($lines as $line) {
            DB::transaction(fn () => $this->link($line->id, Salary::lockForUpdate()->find($salary->id)));
        }
    }

    /** Link every awaiting line of a month whose salary now exists (salaries inserted in bulk). */
    public function linkAwaiting($month): int
    {
        $m = PaymentRuns::month($month);
        $n = 0;
        foreach (DB::table('receipt_salary_payments')->whereNull('salary_id')->where('status', 'awaiting')->where('salary_month', $m->toDateString())->get() as $line) {
            $salary = Salary::where('employee_id', $line->employee_id)->whereBetween('salary_month', [$m->toDateString(), $m->copy()->endOfMonth()->toDateString()])
                ->orderByRaw('CASE WHEN client_id = ? THEN 0 ELSE 1 END', [(int) $line->client_id])->orderBy('id')->first();
            if ($salary) {
                try {
                    DB::transaction(fn () => $this->link($line->id, Salary::lockForUpdate()->find($salary->id)));
                    $n++;
                } catch (\Throwable $e) {
                    Log::warning('Pay salary with receipt: could not link line ' . $line->id . ': ' . $e->getMessage());
                }
            }
        }

        return $n;
    }

    /* ------------------------------------------------------------------
     | A receipt already saved (even deposited): which part of its deduction is salaries
     * ------------------------------------------------------------------ */

    /**
     * Pay salary with a receipt that is already saved, without changing its money or what it
     * settles: part (or all) of its deduction becomes the salaries the client paid. For an
     * invoice paid in full earlier, deposited or not. The deduction must cover the salaries.
     */
    public function reassign(Receipt $receipt, array $input, ClientLedger $ledger): array
    {
        return DB::transaction(function () use ($receipt, $input, $ledger) {
            $receipt = Receipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            $resolved = $this->resolve((int) $receipt->client_id, array_merge($input, ['on' => true]), $receipt->id);
            $allocations = ReceiptAllocation::where('receipt_id', $receipt->id)
                ->where(fn ($q) => $q->where('source', '!=', 'credit')->orWhereNull('source'))->orderBy('id')->get();
            $deductions = round((float) $allocations->sum('deduction_amount'), 2);
            if ($resolved['total'] - $deductions > ReceiptAllocator::TOLERANCE) {
                throw ValidationException::withMessages(['pay_salary' => 'Pay salary: the salaries ticked (GH₵' . number_format($resolved['total'], 2)
                    . ') are more than the deductions on this receipt (GH₵' . number_format($deductions, 2) . '). '
                    . ($deductions > 0 ? 'Untick some guards' : 'This receipt has no deduction')
                    . '. To deduct more, edit the receipt (if its money is not deposited yet), or record the salaries on a new receipt for what the invoice still owes.']);
            }

            $left = $resolved['total'];
            foreach ($allocations as $a) {
                $take = min(round((float) $a->deduction_amount, 2), $left);
                $a->salary_amount = $take;
                $a->save();
                $left = round($left - $take, 2);
            }
            $receipt->salary_amount = $resolved['total'] > 0 ? $resolved['total'] : null;
            $receipt->save();
            $this->apply($receipt, $resolved);
            $ledger->sync((int) $receipt->client_id);

            return $resolved;
        });
    }

    /* ------------------------------------------------------------------
     | Reading
     * ------------------------------------------------------------------ */

    /** Everything paid of a line's salary, by clients and the company. */
    private const PAID_SQL = '(SELECT SUM(tp.amount) FROM salary_payments tp WHERE tp.salary_id = l.salary_id) as paid_total';

    /** What is left of the guard's salary after a line, in words, or '' when the client paid all of it. */
    public static function balanceText(object $line): string
    {
        if ($line->status !== 'paid' || $line->net_salary === null) {
            return '';
        }
        $left = round((float) $line->net_salary - (float) $line->paid_total, 2);
        $others = round((float) $line->paid_total - (float) $line->amount, 2);
        if ($line->payment_status === 'approved' && abs($left) >= 0.005) {
            return 'net is now ' . number_format((float) $line->net_salary, 2) . ': see Changed after payment';
        }

        return implode(', ', array_filter([
            $others >= 0.005 ? number_format($others, 2) . ' paid by the company or another client' : '',
            $left >= 0.005 ? 'balance ' . number_format($left, 2) . ' to pay through payroll' : '',
        ]));
    }

    /** The guards a receipt paid, for its page. */
    public function linesOf(int $receiptId): Collection
    {
        return DB::table('receipt_salary_payments as l')
            ->leftJoin('employees', 'employees.id', '=', 'l.employee_id')
            ->leftJoin('salaries', 'salaries.id', '=', 'l.salary_id')
            ->where('l.receipt_id', $receiptId)->orderBy('l.shift')->orderBy('employees.name')
            ->get(['l.*', 'employees.name', 'salaries.net_salary', 'salaries.payment_status', DB::raw(self::PAID_SQL)]);
    }

    /** Salaries of a month paid with receipts, for the salary payments page. */
    public static function forMonth($month, ?array $fieldIds = null): Collection
    {
        $m = PaymentRuns::month($month);

        return DB::table('receipt_salary_payments as l')
            ->leftJoin('employees', 'employees.id', '=', 'l.employee_id')
            ->leftJoin('salaries', 'salaries.id', '=', 'l.salary_id')
            ->leftJoin('clients', 'clients.id', '=', 'l.client_id')
            ->leftJoin('fields', 'fields.id', '=', 'salaries.field_id')
            ->leftJoin('receipts', 'receipts.id', '=', 'l.receipt_id')
            ->where('l.salary_month', $m->toDateString())
            ->when($fieldIds !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('salaries.field_id', $fieldIds ?: [0])->orWhereNull('l.salary_id')))
            ->orderBy('clients.business_name')->orderBy('employees.name')
            ->get(['l.*', 'employees.name', 'salaries.net_salary', 'salaries.payment_status', DB::raw(self::PAID_SQL), 'salaries.payment_type', 'fields.name as office',
                'clients.business_name', 'clients.name as client_contact', 'receipts.receipt_month', 'receipts.created_at as receipt_created']);
    }
}

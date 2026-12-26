<?php

namespace App\Support;

use App\Models\Salary;
use App\Models\SalaryTopUps;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Salary payment runs: which payment ("1st", "2nd", ...) of a payroll month paid whom.
 *
 * Rules (the report depends on them):
 *  - A payroll month has at most ONE open run. Every approval while it is open (approve
 *    button, MoMo confirmation, top-up approval) is recorded in it automatically. If no run
 *    is open, the approval opens the next one (marked "opened automatically"), so a payment
 *    is never lost. The Finance Manager closes a run to start the next payment.
 *  - What was PAID is fixed in salary_payments at the moment of payment.
 *    What is OWED is always the salary's CURRENT net. So a net changed after payment (an
 *    edit, an attendance deduction, a re-upload) shows as a difference: owed when it went
 *    up, overpaid when it went down. Underpaid differences can be paid in a later run.
 *  - A salary payment can be taken out again (unapproved), also out of a CLOSED run: its money
 *    goes back on the account today, the run stays closed and shows what was taken out
 *    (SalaryUnapproval). A top-up in a closed run cannot be reversed.
 */
class PaymentRuns
{
    public const ROW_MAIN = 'main';
    public const ROW_HOLD = 'hold';
    public const ROW_TOPUP = 'topup';

    /**
     * The report column of salaries paid with receipts (the client paid the guards and deducted
     * it from our invoice, App\Services\Receipts\ReceiptSalaries): recorded with no payment run.
     */
    public const RECEIPT = 'receipt';

    /**
     * The report column of salaries a creditor (a director, say) paid from his own money: the
     * company owes him (App\Services\Banking\CreditorBook::paySalary). No payment run either.
     */
    public const CREDITOR = 'creditor';

    /** Report columns that are not a payment run: key => [label, longer label, what it means]. */
    public const OTHERS = [
        self::RECEIPT => ['Paid with receipts', 'Paid with receipts (client paid the guards)', 'The client paid these guards and deducted it from our invoice: no bank or MoMo money went out'],
        self::CREDITOR => ['Paid by creditors', 'Paid by creditors (the company owes them)', 'A creditor paid these guards from his own money and the company owes him: no bank or MoMo money went out'],
    ];

    /** SQL for the run key of a salary_payments row: its run, or "receipt" / "creditor" when others paid it. */
    private const RUN_KEY_SQL = "CASE WHEN salary_payments.creditor_entry_id IS NOT NULL THEN 'creditor' WHEN salary_payments.payment_run_id IS NULL THEN 'receipt' ELSE salary_payments.payment_run_id END";

    /* ------------------------------------------------------------------
     | Runs
     * ------------------------------------------------------------------ */

    public static function month($month): Carbon
    {
        return Carbon::parse($month instanceof CarbonInterface ? $month->toDateString() : (string) $month)->startOfMonth();
    }

    /**
     * The open run of the month. With a channel (bank | momo): that channel's open run, else
     * an open run from before funding (no channel), which serves both.
     */
    public static function openRun($month, ?string $channel = null): ?object
    {
        $q = DB::table('payment_runs')->where('salary_month', self::month($month)->toDateString())->where('status', 'open');
        if ($channel !== null && \Illuminate\Support\Facades\Schema::hasColumn('payment_runs', 'channel')) {
            return (clone $q)->where('channel', $channel)->orderByDesc('number')->first()
                ?? (clone $q)->whereNull('channel')->orderByDesc('number')->first();
        }

        return $q->orderByDesc('number')->first();
    }

    public static function runs($month)
    {
        return DB::table('payment_runs')->where('salary_month', self::month($month)->toDateString())->orderBy('number')->get();
    }

    public static function label(object $run): string
    {
        $both = empty($run->channel) && ! empty($run->id) ? SalaryFunding::channelLabel($run) : '';
        $channel = ! empty($run->channel) ? ' · ' . (SalaryFunding::CHANNELS[$run->channel] ?? $run->channel) : ($both !== '' ? ' · ' . $both : '');

        return self::month($run->salary_month)->format('F') . ' · Payment ' . $run->number . $channel . ' · ' . Carbon::parse($run->run_date)->format('d M Y');
    }

    /** The open run of the month, opening the next one if none is open. */
    public static function ensureOpenRun($month, bool $auto = true, ?string $channel = null): object
    {
        return self::openRun($month, $channel) ?? self::start($month, null, null, null, null, $auto, $channel);
    }

    /** Start the next payment of the month; an open one is closed first. */
    public static function start($month, ?string $date = null, ?float $funds = null, ?string $reference = null, ?string $notes = null, bool $auto = false, ?string $channel = null): object
    {
        $m = self::month($month);
        // One open run per channel: the channel's own open run (or an old run without one) is closed.
        if ($current = self::openRun($m, $channel)) {
            self::close($current->id);
        }
        $number = (int) DB::table('payment_runs')->where('salary_month', $m->toDateString())->max('number') + 1;

        $id = DB::table('payment_runs')->insertGetId([
            'salary_month' => $m->toDateString(),
            'number' => $number,
            'run_date' => $date ?: now()->toDateString(),
            'status' => 'open',
            'funds_released' => $funds,
            'reference' => $reference,
            'notes' => $notes,
            'auto_opened' => $auto,
            'opened_by' => Auth::id(),
        ] + (\Illuminate\Support\Facades\Schema::hasColumn('payment_runs', 'channel') ? ['channel' => $channel] : []) + [
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('payment_runs')->find($id);
    }

    public static function close(int $runId): void
    {
        DB::table('payment_runs')->where('id', $runId)->where('status', 'open')
            ->update(['status' => 'closed', 'closed_by' => Auth::id(), 'closed_at' => now(), 'updated_at' => now()]);
    }

    /* ------------------------------------------------------------------
     | Recording payments
     * ------------------------------------------------------------------ */

    /** Total recorded as paid for a salary (salary + difference rows). */
    public static function paidForSalary(int $salaryId): float
    {
        return (float) DB::table('salary_payments')->where('salary_id', $salaryId)->sum('amount');
    }

    /**
     * Record an approved salary as paid in its month's open run (opening one if needed): its net,
     * less any part others paid (SalaryBalance).
     * Does nothing if the salary is already recorded. Returns the run used, or null.
     */
    public static function recordSalary(Salary $salary, string $source = 'approve'): ?object
    {
        if (DB::table('salary_payments')->where('salary_id', $salary->id)->where('kind', 'salary')->whereNotNull('payment_run_id')->exists()) {
            return null;
        }
        $run = self::ensureOpenRun($salary->salary_month, true, SalaryFunding::channelOf($salary));
        DB::table('salary_payments')->insert([
            'payment_run_id' => $run->id,
            'salary_month' => self::month($salary->salary_month)->toDateString(),
            'salary_id' => $salary->id,
            'kind' => 'salary',
            'source' => $source,
            'amount' => max(0, round((float) $salary->net_salary - self::paidForSalary($salary->id), 2)),
            'net_at_payment' => round((float) $salary->net_salary, 2),
            'user_id' => Auth::id(),
            'created_at' => now(),
        ]);

        return $run;
    }

    public static function recordTopUp(SalaryTopUps $topUp): ?object
    {
        if (DB::table('salary_payments')->where('salary_top_up_id', $topUp->id)->exists()) {
            return null;
        }
        $run = self::ensureOpenRun($topUp->salary_month, true, SalaryFunding::channelOf($topUp->salary?->payment_type));
        DB::table('salary_payments')->insert([
            'payment_run_id' => $run->id,
            'salary_month' => self::month($topUp->salary_month)->toDateString(),
            'salary_top_up_id' => $topUp->id,
            'salary_id' => null,
            'kind' => 'topup',
            'source' => 'topup',
            'amount' => round((float) $topUp->top_up_amount, 2),
            'user_id' => Auth::id(),
            'created_at' => now(),
        ]);

        return $run;
    }

    /**
     * Take a salary's payment out again (unapprove), whether its run is open or closed: the
     * money goes back on the account it came from. A closed run stays closed. What a client or
     * creditor paid stays: it is changed on the receipt or the creditor's statement.
     */
    public static function removeSalaryPayment(int $salaryId, string $why = 'Salary unapproved'): void
    {
        self::removePayments('salary_id', $salaryId, $why, true);
    }

    public static function removeTopUpPayment(int $topUpId): ?object
    {
        return self::removePayments('salary_top_up_id', $topUpId, 'Top-up reversed');
    }

    private static function removePayments(string $column, int $id, string $why, bool $evenClosed = false): ?object
    {
        $closed = $evenClosed ? null : DB::table('salary_payments')->join('payment_runs', 'payment_runs.id', '=', 'salary_payments.payment_run_id')
            ->where("salary_payments.{$column}", $id)->where('payment_runs.status', 'closed')
            ->orderByDesc('payment_runs.number')->first(['payment_runs.*']);
        if ($closed) {
            return $closed;
        }
        // Money already paid out for these rows goes back on the account it came from.
        DB::transaction(function () use ($column, $id, $why) {
            $rows = DB::table('salary_payments')->where($column, $id)->whereNotNull('payment_run_id')->get();
            SalaryFunding::unsettle($rows, $why);
            DB::table('salary_payments')->where($column, $id)->whereNotNull('payment_run_id')->delete();
            SalaryFunding::releaseClosed($rows, $why);
        });

        return null;
    }

    /** Does a closed run hold a payment of this salary? (approved before runs counts as paid) */
    public static function salaryPaidInClosedRun(int $salaryId): ?object
    {
        return DB::table('salary_payments')->join('payment_runs', 'payment_runs.id', '=', 'salary_payments.payment_run_id')
            ->where('salary_payments.salary_id', $salaryId)->where('payment_runs.status', 'closed')
            ->orderByDesc('payment_runs.number')->first(['payment_runs.*']);
    }

    /**
     * Salaries whose current net differs from what was recorded as paid.
     * Only salaries with at least one payment row (approved before runs: nothing to compare).
     * A salary others paid part of, with its balance still to pay, has not changed: left out.
     */
    public static function changedAfterPayment($month, ?array $fieldIds = null)
    {
        $paid = DB::table('salary_payments')->whereNotNull('salary_id')->where('salary_month', self::month($month)->toDateString())
            ->selectRaw('salary_id, SUM(amount) as paid, MIN(net_at_payment) as first_net, GROUP_CONCAT(DISTINCT payment_run_id) as run_ids')->groupBy('salary_id');

        return DB::table('salaries')->joinSub($paid, 'p', 'p.salary_id', '=', 'salaries.id')
            ->leftJoin('employees', 'employees.id', '=', 'salaries.employee_id')->tap(fn ($j) => self::joinRole($j))
            ->leftJoin('fields', 'fields.id', '=', 'salaries.field_id')
            ->when($fieldIds !== null, fn ($q) => $q->whereIn('salaries.field_id', $fieldIds ?: [0]))
            ->where(fn ($q) => $q->where('salaries.payment_status', 'approved')->orWhereNotNull('p.run_ids'))
            ->whereRaw('ABS(COALESCE(salaries.net_salary,0) - p.paid) >= 0.01')
            ->orderByRaw('(COALESCE(salaries.net_salary,0) - p.paid) DESC')
            ->get(['salaries.id', 'salaries.employee_id', 'salaries.payment_status', 'salaries.net_salary', 'salaries.payment_type', 'employees.name as employee_name',
                'fields.name as field_name', 'p.paid', 'p.first_net', 'p.run_ids', 'salaries.shift', 'salaries.client_id', DB::raw(self::ROLE_SQL)])
            ->map(function ($r) {
                $r->difference = round((float) $r->net_salary - (float) $r->paid, 2);

                return $r;
            });
    }

    /**
     * Pay the underpaid differences (net went up after payment) into the open run.
     *
     * @return array{count:int, amount:float, run:?object}
     */
    public static function payDifferences($month, ?array $salaryIds = null, ?array $fieldIds = null): array
    {
        $rows = self::changedAfterPayment($month, $fieldIds)->filter(fn ($r) => $r->difference > 0
            && in_array($r->payment_status, ['approved'], true)
            && ($salaryIds === null || in_array((int) $r->id, $salaryIds, true)));
        if ($rows->isEmpty()) {
            return ['count' => 0, 'amount' => 0.0, 'run' => null];
        }

        $now = now();
        $run = null;
        // Each difference goes into the open payment of its salary's channel (Bank / MoMo).
        foreach ($rows->groupBy(fn ($r) => SalaryFunding::channelOf($r->payment_type ?? null)) as $channel => $group) {
            $run = self::ensureOpenRun($month, true, $channel);
            DB::table('salary_payments')->insert($group->map(fn ($r) => [
                'payment_run_id' => $run->id,
                'salary_month' => self::month($month)->toDateString(),
                'salary_id' => $r->id,
                'kind' => 'difference',
                'source' => 'difference',
                'amount' => $r->difference,
                'net_at_payment' => round((float) $r->net_salary, 2),
                'user_id' => Auth::id(),
                'created_at' => $now,
            ])->values()->all());
        }

        // Paid out of the reserved funds now.
        SalaryFunding::settleMonth($month);

        return ['count' => $rows->count(), 'amount' => round($rows->sum('difference'), 2), 'run' => $run];
    }

    /* ------------------------------------------------------------------
     | Report: the "salary payment report" sheet, from the data
     * ------------------------------------------------------------------ */

    /**
     * Rows: per field office a main row (pending + approved salaries), a hold row
     * (hold + rejected) and a top-ups row. Columns: "Before payment runs" (approved
     * without a payment row) when it has anything, then every run.
     *
     * @param int[]|null $fieldIds null = every field office
     */
    public static function report($month, ?array $fieldIds = null): array
    {
        $m = self::month($month);
        [$from, $to] = [$m->toDateString(), $m->copy()->endOfMonth()->toDateString()];
        $runs = self::runs($m);
        $scope = fn ($q, string $col) => $fieldIds === null ? $q : $q->whereIn($col, $fieldIds ?: [0]);

        // Pay tables (what is owed now: CURRENT nets), split by how staff are paid: Bank staff
        // grouped by their bank, MoMo staff by field office (as on the salaries month page).
        $rowSql = "CASE WHEN salaries.payment_status IN ('hold','rejected') THEN 'hold' ELSE 'main' END";
        $chSql = fn (string $t) => "CASE WHEN LOWER(TRIM(COALESCE({$t}.payment_type,''))) = 'bank' THEN 'bank' ELSE 'momo' END";
        $tuChSql = "CASE WHEN LOWER(TRIM(COALESCE(tus.payment_type, salary_top_ups.payment_type, ''))) = 'bank' THEN 'bank' ELSE 'momo' END";
        $salaryOwed = $scope(DB::table('salaries')->whereBetween('salaries.salary_month', [$from, $to])
            ->whereIn('salaries.payment_status', ['pending', 'approved', 'hold', 'rejected']), 'salaries.field_id')
            ->selectRaw("salaries.field_id, salaries.bank_id, {$chSql('salaries')} as ch, {$rowSql} as row_key, COALESCE(SUM(salaries.net_salary),0) as owed, COUNT(*) as staff")
            ->groupBy('salaries.field_id', 'salaries.bank_id', 'ch', 'row_key')->get();
        $topUpOwed = $scope(DB::table('salary_top_ups')->leftJoin('salaries as tus', 'tus.id', '=', 'salary_top_ups.salary_id')
            ->whereBetween('salary_top_ups.salary_month', [$from, $to])
            ->whereIn('salary_top_ups.status', ['saved', 'approved'])->where('salary_top_ups.top_up_amount', '>', 0), 'salary_top_ups.field_id')
            ->selectRaw("salary_top_ups.field_id, tus.bank_id, {$tuChSql} as ch, 'topup' as row_key, COALESCE(SUM(salary_top_ups.top_up_amount),0) as owed, COUNT(*) as staff")
            ->groupBy('salary_top_ups.field_id', 'tus.bank_id', 'ch')->get();

        // Paid per run (FIXED amounts), allocated to the salary's current row / office / bank.
        $salaryPaid = $scope(DB::table('salary_payments')->join('salaries', 'salaries.id', '=', 'salary_payments.salary_id')
            ->where('salary_payments.salary_month', $from), 'salaries.field_id')
            ->selectRaw("salaries.field_id, salaries.bank_id, {$chSql('salaries')} as ch, {$rowSql} as row_key, " . self::RUN_KEY_SQL . " as run_id, SUM(salary_payments.amount) as paid, COUNT(DISTINCT salary_payments.salary_id) as staff")
            ->groupBy('salaries.field_id', 'salaries.bank_id', 'ch', 'row_key', 'run_id')->get();
        $topUpPaid = $scope(DB::table('salary_payments')->join('salary_top_ups', 'salary_top_ups.id', '=', 'salary_payments.salary_top_up_id')
            ->leftJoin('salaries as tus', 'tus.id', '=', 'salary_top_ups.salary_id')
            ->where('salary_payments.salary_month', $from), 'salary_top_ups.field_id')
            ->selectRaw("salary_top_ups.field_id, tus.bank_id, {$tuChSql} as ch, 'topup' as row_key, " . self::RUN_KEY_SQL . " as run_id, SUM(salary_payments.amount) as paid, COUNT(*) as staff")
            ->groupBy('salary_top_ups.field_id', 'tus.bank_id', 'ch', 'run_id')->get();

        // Paid before payment runs existed: approved with no payment row (their current net / amount).
        $beforeSalaries = $scope(DB::table('salaries')->whereBetween('salaries.salary_month', [$from, $to])
            ->where('salaries.payment_status', 'approved')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('salary_payments')->whereColumn('salary_payments.salary_id', 'salaries.id')), 'salaries.field_id')
            ->selectRaw("salaries.field_id, salaries.bank_id, {$chSql('salaries')} as ch, 'main' as row_key, 'before' as run_id, SUM(salaries.net_salary) as paid, COUNT(*) as staff")
            ->groupBy('salaries.field_id', 'salaries.bank_id', 'ch')->get();
        $beforeTopUps = $scope(DB::table('salary_top_ups')->leftJoin('salaries as tus', 'tus.id', '=', 'salary_top_ups.salary_id')
            ->whereBetween('salary_top_ups.salary_month', [$from, $to])->where('salary_top_ups.status', 'approved')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('salary_payments')->whereColumn('salary_payments.salary_top_up_id', 'salary_top_ups.id')), 'salary_top_ups.field_id')
            ->selectRaw("salary_top_ups.field_id, tus.bank_id, {$tuChSql} as ch, 'topup' as row_key, 'before' as run_id, SUM(salary_top_ups.top_up_amount) as paid, COUNT(*) as staff")
            ->groupBy('salary_top_ups.field_id', 'tus.bank_id', 'ch')->get();

        $columns = [];
        if ($beforeSalaries->sum('paid') + $beforeTopUps->sum('paid') > 0) {
            $columns[] = ['key' => 'before', 'label' => 'Before payment runs', 'run' => null];
        }
        // Paid with receipts (clients) and by creditors: no money left a bank or wallet.
        $byOthers = [];
        foreach (self::OTHERS as $key => [$label]) {
            $byOthers[$key] = ['paid' => round((float) $salaryPaid->where('run_id', $key)->sum('paid'), 2), 'staff' => (int) $salaryPaid->where('run_id', $key)->sum('staff')];
            if ($byOthers[$key]['paid'] > 0) {
                $columns[] = ['key' => $key, 'label' => $label, 'run' => null];
            }
        }
        foreach ($runs as $run) {
            $columns[] = ['key' => (string) $run->id, 'label' => 'Payment ' . $run->number, 'date' => Carbon::parse($run->run_date)->format('d.m.y'), 'run' => $run];
        }

        $names = DB::table('fields')->pluck('name', 'id')->all();
        $bankNames = DB::table('banks')->pluck('name', 'id')->all();
        $rows = [];
        // One row per channel x group (bank, or field office) x main / hold / top-up.
        $add = function ($r) use (&$rows, $names, $bankNames): string {
            $bank = $r->ch === 'bank';
            $group = (int) ($bank ? $r->bank_id : $r->field_id);
            $k = $r->ch . '|' . $group . '|' . $r->row_key;
            $rows[$k] ??= [
                'channel' => $r->ch,
                'group_id' => $group ?: null,
                'field_id' => $bank ? null : ($group ?: null),
                'bank_id' => $bank ? ($group ?: null) : null,
                'office' => $bank ? ($bankNames[$group] ?? 'Bank not set') : ($names[$group] ?? 'No field office'),
                'row' => $r->row_key,
                'owed' => 0.0, 'staff' => 0, 'paid' => [], 'paid_staff' => [],
            ];

            return $k;
        };
        foreach ($salaryOwed->concat($topUpOwed) as $r) {
            $k = $add($r);
            $rows[$k]['owed'] += (float) $r->owed;
            $rows[$k]['staff'] += (int) $r->staff;
        }
        foreach ($salaryPaid->concat($topUpPaid)->concat($beforeSalaries)->concat($beforeTopUps) as $r) {
            $k = $add($r);
            $rows[$k]['paid'][(string) $r->run_id] = ($rows[$k]['paid'][(string) $r->run_id] ?? 0) + (float) $r->paid;
            $rows[$k]['paid_staff'][(string) $r->run_id] = ($rows[$k]['paid_staff'][(string) $r->run_id] ?? 0) + (int) $r->staff;
        }

        // Bank section first, then MoMo; banks / offices by name; main, hold, top-ups.
        $order = [self::ROW_MAIN => 0, self::ROW_HOLD => 1, self::ROW_TOPUP => 2];
        uasort($rows, fn ($a, $b) => strcmp($a['channel'], $b['channel']) ?: (strcasecmp($a['office'], $b['office']) ?: $order[$a['row']] <=> $order[$b['row']]));

        // Balance after each column; totals overall and per channel (Total Bank, Total MoMo).
        $blank = fn () => ['owed' => 0.0, 'staff' => 0, 'paid' => [], 'balance' => [], 'paid_total' => 0.0];
        $totals = $blank();
        $byChannel = ['bank' => $blank(), 'momo' => $blank()];
        foreach ($rows as &$row) {
            $balance = $row['owed'];
            $row['balance'] = [];
            $ct = &$byChannel[$row['channel']];
            foreach ($columns as $c) {
                $p = round($row['paid'][$c['key']] ?? 0, 2);
                $balance -= $p;
                $row['balance'][$c['key']] = round($balance, 2);
                foreach ([&$totals, &$ct] as &$tt) {
                    $tt['paid'][$c['key']] = ($tt['paid'][$c['key']] ?? 0) + $p;
                    $tt['balance'][$c['key']] = ($tt['balance'][$c['key']] ?? 0) + round($balance, 2);
                }
                unset($tt);
            }
            $row['owed'] = round($row['owed'], 2);
            $row['paid_total'] = round(array_sum($row['paid']), 2);
            $row['outstanding'] = round($row['owed'] - $row['paid_total'], 2);
            foreach ([&$totals, &$ct] as &$tt) {
                $tt['owed'] += $row['owed'];
                $tt['staff'] += $row['staff'];
                $tt['paid_total'] += $row['paid_total'];
            }
            unset($tt, $ct);
        }
        unset($row);
        foreach ([&$totals, &$byChannel['bank'], &$byChannel['momo']] as &$tt) {
            $tt['owed'] = round($tt['owed'], 2);
            $tt['paid_total'] = round($tt['paid_total'], 2);
            $tt['outstanding'] = round($tt['owed'] - $tt['paid_total'], 2);
        }
        unset($tt);
        // Staff behind the figures: how many were paid in each payment (paid_staff, above) and how
        // many make up the balance after it (net less everything paid up to then is not zero).
        $who = $scope(DB::table('salaries')->whereBetween('salaries.salary_month', [$from, $to])
            ->whereIn('salaries.payment_status', ['pending', 'approved', 'hold', 'rejected']), 'salaries.field_id')
            ->selectRaw("'salary' as kind, salaries.id, salaries.field_id, salaries.bank_id, {$chSql('salaries')} as ch, {$rowSql} as row_key, salaries.net_salary as owed, salaries.payment_status as status")
            ->get()
            ->concat($scope(DB::table('salary_top_ups')->leftJoin('salaries as tus', 'tus.id', '=', 'salary_top_ups.salary_id')
                ->whereBetween('salary_top_ups.salary_month', [$from, $to])
                ->whereIn('salary_top_ups.status', ['saved', 'approved'])->where('salary_top_ups.top_up_amount', '>', 0), 'salary_top_ups.field_id')
                ->selectRaw("'topup' as kind, salary_top_ups.id, salary_top_ups.field_id, tus.bank_id, {$tuChSql} as ch, 'topup' as row_key, salary_top_ups.top_up_amount as owed, salary_top_ups.status as status")
                ->get());
        $paidBy = [];
        foreach (DB::table('salary_payments')->where('salary_month', $from)
            ->selectRaw('salary_id, salary_top_up_id, ' . self::RUN_KEY_SQL . ' as run_key, SUM(amount) as paid')->groupBy('salary_id', 'salary_top_up_id', 'run_key')->get() as $pp) {
            $pk = $pp->salary_top_up_id ? 'topup|' . $pp->salary_top_up_id : 'salary|' . $pp->salary_id;
            $paidBy[$pk][(string) $pp->run_key] = ($paidBy[$pk][(string) $pp->run_key] ?? 0) + (float) $pp->paid;
        }
        $staffBal = fn () => array_fill_keys(array_column($columns, 'key'), 0);
        foreach ($rows as &$row) {
            $row['balance_staff'] = $staffBal();
        }
        unset($row);
        $totals['balance_staff'] = $staffBal();
        $byChannel['bank']['balance_staff'] = $staffBal();
        $byChannel['momo']['balance_staff'] = $staffBal();
        foreach ($who as $w) {
            $k = $add($w);
            $mine = $paidBy[$w->kind . '|' . $w->id] ?? [];
            if (! $mine && $w->status === 'approved') {
                $mine = ['before' => (float) $w->owed];   // approved before payment runs
            }
            $left = (float) $w->owed;
            foreach ($columns as $c) {
                $left -= (float) ($mine[$c['key']] ?? 0);
                if (abs($left) >= 0.005) {
                    $rows[$k]['balance_staff'][$c['key']]++;
                    $totals['balance_staff'][$c['key']]++;
                    $byChannel[$w->ch]['balance_staff'][$c['key']]++;
                }
            }
        }
        foreach ($rows as $row) {
            foreach ($row['paid_staff'] as $ck => $n) {
                $totals['paid_staff'][$ck] = ($totals['paid_staff'][$ck] ?? 0) + $n;
                $byChannel[$row['channel']]['paid_staff'][$ck] = ($byChannel[$row['channel']]['paid_staff'][$ck] ?? 0) + $n;
            }
        }

        $totals['channels'] = $byChannel;

        // Funds released vs paid, per run.
        $funds = [];
        foreach ($columns as $c) {
            if ($c['run'] && $c['run']->funds_released !== null) {
                $funds[$c['key']] = ['released' => (float) $c['run']->funds_released, 'difference' => round((float) $c['run']->funds_released - ($totals['paid'][$c['key']] ?? 0), 2)];
            }
        }

        // Where the outstanding is.
        $changed = self::changedAfterPayment($m, $fieldIds);
        $changedPaid = $changed->where('payment_status', 'approved');
        $pending = (float) $scope(SalaryBalance::withPaid(DB::table('salaries'))->whereBetween('salaries.salary_month', [$from, $to])->where('salaries.payment_status', 'pending'), 'salaries.field_id')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('salary_payments')->whereColumn('salary_payments.salary_id', 'salaries.id')->whereNotNull('salary_payments.payment_run_id'))
            ->sum(DB::raw(SalaryBalance::TO_PAY));
        $held = collect($rows)->where('row', self::ROW_HOLD)->sum('outstanding');
        $topUps = collect($rows)->where('row', self::ROW_TOPUP)->sum('outstanding');
        $breakdown = [
            'not_paid' => round($pending, 2),
            'held' => round($held, 2),
            'topups' => round($topUps, 2),
            'owed_after_change' => round($changedPaid->where('difference', '>', 0)->sum('difference'), 2),
            'overpaid_after_change' => round($changedPaid->where('difference', '<', 0)->sum('difference'), 2),
        ];
        // Anything not explained above (e.g. a paid salary later put on hold) - should be 0.
        $breakdown['other'] = round($totals['outstanding'] - array_sum($breakdown), 2);

        // Total salaries: main + hold salaries, and top-ups on top, each with its staff count.
        $split = [];
        foreach ([self::ROW_MAIN, self::ROW_HOLD, self::ROW_TOPUP] as $rk) {
            $in = collect($rows)->where('row', $rk);
            $split[$rk] = ['owed' => round($in->sum('owed'), 2), 'staff' => (int) $in->sum('staff'),
                'paid' => round($in->sum('paid_total'), 2), 'outstanding' => round($in->sum('outstanding'), 2)];
        }

        return [
            'month' => $m,
            'split' => $split,
            'runs' => $runs,
            'open' => $runs->firstWhere('status', 'open'),
            'columns' => $columns,
            'rows' => array_values($rows),
            'totals' => $totals,
            'funds' => $funds,
            'changed' => $changed,
            'breakdown' => $breakdown,
            'by_receipt' => $byOthers[self::RECEIPT],
            'by_creditor' => $byOthers[self::CREDITOR],
        ];
    }

    /**
     * The people behind a number on the salary payments page: one row per salary (and per
     * top-up), with net, what was paid, what is outstanding, client, shift, and how they are
     * paid (their bank, or MoMo).
     *
     * @param  int|string|null  $field  a field id, 'none' (no field office) or null for every office
     * @param  string|null      $row    main | hold | topup, or null for all
     * @param  string|null      $filter paid | outstanding, or null
     * @param  int[]|null       $fieldIds offices the user may see (null = all)
     * @param  string|null      $run    a run id, or 'before': the payment seen cumulatively.
     *                                  Each row then also has brought_forward (net less what
     *                                  earlier payments paid), paid_in (this payment) and
     *                                  outstanding_after; only rows this payment had to pay or paid.
     * @param  string|null      $channel bank | momo: how the staff are paid
     * @param  int|string|null  $bank   the staff's bank id, or 'none' (Bank staff with no bank set)
     */
    public static function people($month, int|string|null $field = null, ?string $row = null, ?string $filter = null, ?array $fieldIds = null, ?string $run = null,
        ?string $channel = null, int|string|null $bank = null)
    {
        $m = self::month($month);
        [$from, $to] = [$m->toDateString(), $m->copy()->endOfMonth()->toDateString()];
        $holdSql = "salaries.payment_status IN ('hold','rejected')";
        $inField = function ($q, string $col) use ($field, $fieldIds) {
            if ($fieldIds !== null) {
                $q->whereIn($col, $fieldIds ?: [0]);
            }
            if ($field === 'none') {
                $q->where(fn ($w) => $w->whereNull($col)->orWhere($col, 0));
            } elseif ($field !== null) {
                $q->where($col, (int) $field);
            }
        };

        // Bank or MoMo staff, and for Bank one bank.
        $byPay = function ($q, string $t) use ($channel, $bank) {
            $type = "LOWER(TRIM(COALESCE({$t}.payment_type,'')))";
            if ($channel === 'bank') {
                $q->whereRaw("{$type} = 'bank'");
            } elseif ($channel === 'momo') {
                $q->whereRaw("{$type} <> 'bank'");
            }
            if ($bank === 'none') {
                $q->where(fn ($w) => $w->whereNull("{$t}.bank_id")->orWhere("{$t}.bank_id", 0));
            } elseif ($bank !== null) {
                $q->where("{$t}.bank_id", (int) $bank);
            }
        };

        $out = collect();
        if ($row === null || $row !== self::ROW_TOPUP) {
            $paid = DB::table('salary_payments')->whereNotNull('salary_id')->where('salary_month', $from)
                ->selectRaw('salary_id, SUM(amount) as paid')->groupBy('salary_id');
            $q = DB::table('salaries')->leftJoinSub($paid, 'p', 'p.salary_id', '=', 'salaries.id')
                ->leftJoin('employees', 'employees.id', '=', 'salaries.employee_id')->tap(fn ($j) => self::joinRole($j))
                ->leftJoin('clients', 'clients.id', '=', 'salaries.client_id')
                ->leftJoin('banks', 'banks.id', '=', 'salaries.bank_id')
                ->leftJoin('fields', 'fields.id', '=', 'salaries.field_id')
                ->whereBetween('salaries.salary_month', [$from, $to])
                ->whereIn('salaries.payment_status', ['pending', 'approved', 'hold', 'rejected']);
            $inField($q, 'salaries.field_id');
            $byPay($q, 'salaries');
            if ($row === self::ROW_HOLD) {
                $q->whereRaw($holdSql);
            } elseif ($row === self::ROW_MAIN) {
                $q->whereRaw("NOT ({$holdSql})");
            }
            $out = $out->concat($q->get([
                'salaries.id', 'salaries.employee_id', 'employees.name', 'salaries.net_salary as net', 'salaries.payment_status as status',
                'salaries.payment_type', 'salaries.bank_id', 'banks.name as bank_name', 'salaries.shift', 'salaries.field_id', 'fields.name as office',
                'clients.business_name', 'clients.name as client_contact', 'p.paid', 'salaries.client_id as salary_client', DB::raw(self::ROLE_SQL),
            ])->map(function ($r) use ($holdSql) {
                $r->kind = 'salary';
                $r->row = in_array($r->status, ['hold', 'rejected'], true) ? self::ROW_HOLD : self::ROW_MAIN;
                // Approved before payment runs existed: counted as paid in full.
                $r->paid = $r->paid === null ? ($r->status === 'approved' ? (float) $r->net : 0.0) : (float) $r->paid;

                return $r;
            }));
        }
        if ($row === null || $row === self::ROW_TOPUP) {
            $paid = DB::table('salary_payments')->whereNotNull('salary_top_up_id')->selectRaw('salary_top_up_id, SUM(amount) as paid')->groupBy('salary_top_up_id');
            $q = DB::table('salary_top_ups')->leftJoinSub($paid, 'p', 'p.salary_top_up_id', '=', 'salary_top_ups.id')
                ->leftJoin('salaries', 'salaries.id', '=', 'salary_top_ups.salary_id')
                ->leftJoin('employees', 'employees.id', '=', 'salaries.employee_id')->tap(fn ($j) => self::joinRole($j))
                ->leftJoin('clients', 'clients.id', '=', 'salaries.client_id')
                ->leftJoin('banks', 'banks.id', '=', 'salaries.bank_id')
                ->leftJoin('fields', 'fields.id', '=', 'salary_top_ups.field_id')
                ->whereBetween('salary_top_ups.salary_month', [$from, $to])
                ->whereIn('salary_top_ups.status', ['saved', 'approved'])->where('salary_top_ups.top_up_amount', '>', 0);
            $inField($q, 'salary_top_ups.field_id');
            $byPay($q, 'salaries');
            $out = $out->concat($q->get([
                'salary_top_ups.id', 'salaries.employee_id', 'employees.name', 'salary_top_ups.top_up_amount as net', 'salary_top_ups.status',
                'salaries.payment_type', 'salaries.bank_id', 'banks.name as bank_name', 'salaries.shift', 'salary_top_ups.field_id', 'fields.name as office',
                'clients.business_name', 'clients.name as client_contact', 'p.paid', 'salaries.client_id as salary_client', DB::raw(self::ROLE_SQL),
            ])->map(function ($r) {
                $r->kind = 'topup';
                $r->row = self::ROW_TOPUP;
                $r->paid = $r->paid === null ? ($r->status === 'approved' ? (float) $r->net : 0.0) : (float) $r->paid;

                return $r;
            }));
        }

        $out = $out->map(function ($r) {
            $r->net = round((float) $r->net, 2);
            $r->paid = round((float) $r->paid, 2);
            $r->outstanding = round($r->net - $r->paid, 2);
            $r->channel = SalaryFunding::channelOf($r->payment_type);
            $r->client = $r->business_name ?: $r->client_contact;
            $r->office = $r->office ?? 'No field office';

            return $r;
        });
        if ($run !== null) {
            $out = self::cumulative($m, $out, $run);
        }
        if ($filter === 'paid') {
            $out = $out->filter(fn ($r) => abs($r->paid) >= 0.005);
        } elseif ($filter === 'outstanding') {
            $out = $out->filter(fn ($r) => abs($r->outstanding) >= 0.005);
        }

        return $out->sortBy([['row', 'asc'], fn ($a, $b) => strcasecmp((string) $a->name, (string) $b->name)])->values();
    }

    /**
     * One payment seen cumulatively, like the report's columns: payments are taken in order
     * (salaries approved before payment runs first, then Payment 1, 2, ...). For each row:
     * what earlier payments paid, what this one paid, and what was left.
     */
    private static function cumulative(Carbon $m, $rows, string $run)
    {
        // Approved before runs first, then salaries clients and creditors paid (no money from us), then the runs.
        $order = ['before' => -2, self::RECEIPT => -1, self::CREDITOR => 0];
        foreach (self::runs($m) as $r) {
            $order[(string) $r->id] = (int) $r->number;
        }
        if (! isset($order[$run])) {
            return collect();
        }
        $pos = $order[$run];
        $by = DB::table('salary_payments')->where('salary_month', $m->toDateString())
            ->selectRaw('salary_id, salary_top_up_id, ' . self::RUN_KEY_SQL . ' as run_key, SUM(amount) as paid')->groupBy('salary_id', 'salary_top_up_id', 'run_key')->get();
        $paid = [];
        foreach ($by as $b) {
            $key = $b->salary_top_up_id ? 'topup|' . $b->salary_top_up_id : 'salary|' . $b->salary_id;
            $paid[$key][(string) $b->run_key] = ($paid[$key][(string) $b->run_key] ?? 0) + (float) $b->paid;
        }

        return $rows->map(function ($r) use ($paid, $order, $pos, $run) {
            $mine = $paid[$r->kind . '|' . $r->id] ?? [];
            if (! $mine && $r->paid > 0) {
                $mine = ['before' => $r->paid];   // approved before payment runs
            }
            $before = 0.0;
            foreach ($mine as $k => $v) {
                if (($order[$k] ?? PHP_INT_MAX) < $pos) {
                    $before += $v;
                }
            }
            $r->paid_before = round($before, 2);
            $r->paid_in = round((float) ($mine[$run] ?? 0), 2);
            $r->brought_forward = round($r->net - $before, 2);
            $r->outstanding_after = round($r->brought_forward - $r->paid_in, 2);

            return $r;
        })->filter(fn ($r) => abs($r->brought_forward) >= 0.005 || abs($r->paid_in) >= 0.005)->values();
    }

    /** The guard's role as his salary was made, else (older salaries) as it is now: as Salary::roleName(). */
    public const ROLE_SQL = 'COALESCE(salary_role.name, employee_role.name) as role';

    /** The joins ROLE_SQL needs, on a query with salaries and employees. */
    public static function joinRole($query): void
    {
        $query->leftJoin('roles as salary_role', 'salary_role.id', '=', 'salaries.role_id')
            ->leftJoin('roles as employee_role', 'employee_role.id', '=', 'employees.role_id');
    }

    /**
     * The three figures every list on the salary payments page shows, the same way everywhere:
     * base (net, or brought forward for one payment), paid (so far, or in that payment) and
     * left (outstanding, or outstanding after it) - each with how many staff - and split by
     * main / hold / top-ups. Rows from people() carry base / paid_amt / left (see measure()).
     */
    public static function tally($rows): array
    {
        $rows = collect($rows);
        $one = fn ($in) => [
            'staff' => $in->count(),
            'base' => round($in->sum('base'), 2),
            'paid_staff' => $in->filter(fn ($r) => abs((float) $r->paid_amt) >= 0.005)->count(),
            'paid' => round($in->sum('paid_amt'), 2),
            'left_staff' => $in->filter(fn ($r) => abs((float) $r->left) >= 0.005)->count(),
            'left' => round($in->sum('left'), 2),
        ];
        $out = $one($rows);
        foreach ([self::ROW_MAIN, self::ROW_HOLD, self::ROW_TOPUP] as $rk) {
            $out['rows'][$rk] = $one($rows->where('row', $rk));
        }

        return $out;
    }

    /** One measure for every row: base / paid_amt / left - month view, or one payment cumulatively. */
    public static function measure($people, bool $payment)
    {
        return collect($people)->map(function ($r) use ($payment) {
            $r->base = $payment ? (float) $r->brought_forward : (float) $r->net;
            $r->paid_amt = $payment ? (float) $r->paid_in : (float) $r->paid;
            $r->left = $payment ? (float) $r->outstanding_after : (float) $r->outstanding;

            return $r;
        });
    }

    /** A list grouped by field office, each with tally(). */
    public static function byOffice($people): array
    {
        return collect($people)->groupBy(fn ($r) => (int) $r->field_id)
            ->map(fn ($rows, $id) => ['key' => 'f' . ($id ?: 0), 'field_id' => $id ?: null, 'name' => $rows->first()->office] + self::tally($rows))
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    /** A list grouped by how staff are paid: each bank (the staff's bank), then MoMo, each with tally(). */
    public static function byChannel($people): array
    {
        $people = collect($people);
        $banks = $people->where('channel', 'bank')->groupBy(fn ($r) => (int) $r->bank_id)
            ->map(fn ($rows, $id) => ['key' => 'b' . ($id ?: 0), 'channel' => 'bank', 'bank_id' => $id ?: null, 'name' => $rows->first()->bank_name ?: 'Bank not set'] + self::tally($rows))
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
        $momo = $people->where('channel', 'momo');

        return array_merge($banks, $momo->isNotEmpty() ? [['key' => 'momo', 'channel' => 'momo', 'bank_id' => null, 'name' => 'MoMo'] + self::tally($momo)] : []);
    }

    /** Who was paid in one cell of the report (run x office x row). */
    public static function cell($month, string $runKey, ?int $fieldId, string $rowKey, ?array $fieldIds = null)
    {
        $m = self::month($month);
        [$from, $to] = [$m->toDateString(), $m->copy()->endOfMonth()->toDateString()];
        if ($fieldIds !== null && ! in_array((int) $fieldId, $fieldIds, true)) {
            return collect();
        }
        $fieldWhere = fn ($q, $col) => $fieldId ? $q->where($col, $fieldId) : $q->where(fn ($w) => $w->whereNull($col)->orWhere($col, 0));
        $holdSql = "salaries.payment_status IN ('hold','rejected')";

        if ($rowKey === self::ROW_TOPUP) {
            $q = DB::table('salary_top_ups')->leftJoin('salaries', 'salaries.id', '=', 'salary_top_ups.salary_id')
                ->leftJoin('employees', 'employees.id', '=', 'salaries.employee_id')->whereBetween('salary_top_ups.salary_month', [$from, $to]);
            $fieldWhere($q, 'salary_top_ups.field_id');
            if ($runKey === 'before') {
                $q->where('salary_top_ups.status', 'approved')
                    ->whereNotExists(fn ($s) => $s->select(DB::raw(1))->from('salary_payments')->whereColumn('salary_payments.salary_top_up_id', 'salary_top_ups.id'))
                    ->selectRaw("employees.id as employee_id, employees.name, 'topup' as kind, salary_top_ups.top_up_amount as amount");
            } else {
                $q->join('salary_payments', 'salary_payments.salary_top_up_id', '=', 'salary_top_ups.id')->tap(fn ($j) => self::whereRunKey($j, $runKey))
                    ->selectRaw('employees.id as employee_id, employees.name, salary_payments.kind, salary_payments.amount');
            }

            return $q->orderBy('employees.name')->get();
        }

        $q = DB::table('salaries')->leftJoin('employees', 'employees.id', '=', 'salaries.employee_id')->whereBetween('salaries.salary_month', [$from, $to]);
        $fieldWhere($q, 'salaries.field_id');
        $rowKey === self::ROW_HOLD ? $q->whereRaw($holdSql) : $q->whereRaw("NOT ({$holdSql})");
        if ($runKey === 'before') {
            $q->where('salaries.payment_status', 'approved')
                ->whereNotExists(fn ($s) => $s->select(DB::raw(1))->from('salary_payments')->whereColumn('salary_payments.salary_id', 'salaries.id'))
                ->selectRaw("employees.id as employee_id, employees.name, 'salary' as kind, salaries.net_salary as amount");
        } else {
            $q->join('salary_payments', 'salary_payments.salary_id', '=', 'salaries.id')->tap(fn ($j) => self::whereRunKey($j, $runKey))
                ->selectRaw('employees.id as employee_id, employees.name, salary_payments.kind, salary_payments.amount');
        }

        return $q->orderBy('employees.name')->get();
    }

    /** salary_payments of one report column: a run, or those clients or creditors paid. */
    private static function whereRunKey($q, string $runKey)
    {
        return match ($runKey) {
            self::RECEIPT => $q->whereNotNull('salary_payments.receipt_id'),
            self::CREDITOR => $q->whereNotNull('salary_payments.creditor_entry_id'),
            default => $q->where('salary_payments.payment_run_id', (int) $runKey),
        };
    }
}

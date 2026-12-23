<?php

namespace App\Support;

use App\Models\Salary;
use App\Models\User;
use App\Support\Access\Access;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Taking back the approval of a guard who was approved (paid): the ONE place it happens, from
 * the Bank, MoMo and Client salary pages. Guards still on a pay list are not approved yet:
 * "Remove from list" there is for them.
 *
 *  - Finance Manager only (config access.salary_unapprovers), always with a note.
 *  - The guard goes back to pending, his payment is taken out and the money goes back on the
 *    account it came from, dated today. To be paid he is saved, confirmed and approved again.
 *  - Also when the payment is CLOSED: it stays closed, its paid total goes down, and he is
 *    paid again from a newly funded payment.
 *  - Every unapproval is kept in salary_unapprovals and shown on the payment's card.
 */
class SalaryUnapproval
{
    public const MIN_NOTE = 5;
    public const MAX_NOTE = 255;

    /** The role AND payroll.pay: a Finance Manager whose "Pay out" was taken away cannot. */
    public static function allowed(?User $user): bool
    {
        return $user !== null
            && Access::roleListed($user, (array) config('access.salary_unapprovers', ['Finance Manager']))
            && $user->canDo('payroll.pay');
    }

    /** What is wrong with a note, or null. */
    public static function noteProblem(?string $note): ?string
    {
        $length = mb_strlen(trim((string) $note));

        return match (true) {
            $length < self::MIN_NOTE => 'Write a note saying why (at least ' . self::MIN_NOTE . ' characters).',
            $length > self::MAX_NOTE => 'The note is too long (' . self::MAX_NOTE . ' characters at most).',
            default => null,
        };
    }

    /**
     * Unapprove salaries. Each guard is done whole or not at all. The caller has checked
     * allowed() and the note.
     *
     * @return array{done: int, amount: float, closed: int, blocked: array, skipped: array}
     */
    public static function run(array $salaryIds, string $note): array
    {
        $note = trim($note);
        $out = ['done' => 0, 'amount' => 0.0, 'closed' => 0, 'blocked' => [], 'skipped' => []];
        $names = DB::table('salaries')->leftJoin('employees', 'employees.id', '=', 'salaries.employee_id')
            ->whereIn('salaries.id', $salaryIds ?: [0])->pluck('employees.name', 'salaries.id');

        foreach (array_unique(array_map('intval', $salaryIds)) as $id) {
            $name = ($names[$id] ?? 'Salary') . ' (ID ' . $id . ')';
            try {
                $done = DB::transaction(fn () => self::one($id, $name, $note));
            } catch (ValidationException $e) {
                // The money cannot go back (the account was closed, say): this guard stays approved.
                $out['blocked'][] = $name . ': ' . $e->getMessage();
                continue;
            }
            if (! $done) {
                $out['skipped'][] = $name;
                continue;
            }
            $out['done']++;
            $out['amount'] = round($out['amount'] + $done['amount'], 2);
            $out['closed'] += $done['closed'] ? 1 : 0;
        }

        return $out;
    }

    /** @return array{amount: float, closed: bool}|null  null when he is not approved */
    private static function one(int $id, string $name, string $note): ?array
    {
        // Locked, so two clicks cannot put the money back twice.
        $salary = Salary::lockForUpdate()->find($id);
        if (! $salary || $salary->payment_status !== 'approved') {
            return null;
        }
        // What the company paid. A part a client paid with a receipt stays, and only the balance is pending again.
        $payments = DB::table('salary_payments')->where('salary_id', $id)->whereNull('receipt_id')->get();
        if ($salary->paid_by_receipt_id && $payments->isEmpty()) {
            // The client paid him (pay salary with a receipt): changed from the receipt, not here.
            throw ValidationException::withMessages(['salary' => 'paid with receipt ' . receipt_no($salary->paid_by_receipt_id)
                . ' (the client paid him). Edit that receipt, or untick him under Pay salary on it.']);
        }
        $closed = DB::table('payment_runs')->whereIn('id', $payments->pluck('payment_run_id')->all() ?: [0])->where('status', 'closed')->pluck('id')->all();

        PaymentRuns::removeSalaryPayment($id, 'Salary of ' . $name . ' unapproved: ' . $note);

        $row = [
            'salary_id' => $id,
            'employee_id' => $salary->employee_id,
            'salary_month' => $salary->salary_month ? PaymentRuns::month($salary->salary_month)->toDateString() : null,
            'channel' => SalaryFunding::channelOf($salary),
            'approved_by' => $salary->user_id2,
            'approved_on' => $salary->approval_date?->toDateString(),
            'unapproved_by' => Auth::id(),
            'note' => $note,
            'created_at' => now(),
        ];
        // One line per payment he was paid in (a later difference can be in another payment).
        foreach ($payments->groupBy('payment_run_id') as $runId => $mine) {
            DB::table('salary_unapprovals')->insert($row + ['payment_run_id' => $runId,
                'amount' => round((float) $mine->sum('amount'), 2), 'after_close' => in_array($runId, $closed)]);
        }
        if ($payments->isEmpty()) {   // approved before payments were tracked: no money to put back
            DB::table('salary_unapprovals')->insert($row + ['payment_run_id' => null, 'amount' => 0, 'after_close' => false]);
        }

        $salary->payment_status = 'pending';
        $salary->approval_date = null;
        $salary->paid_by_receipt_id = null;
        $salary->user_id2 = Auth::id();
        $salary->save();

        return ['amount' => round((float) $payments->sum('amount'), 2), 'closed' => (bool) $closed];
    }

    /** [success | error, message] for the page. */
    public static function message(array $r): array
    {
        $parts = [];
        if ($r['done']) {
            $parts[] = $r['done'] . ' unapproved (GH₵ ' . number_format($r['amount'], 2) . ' taken back): pending again.';
        }
        if ($r['closed']) {
            $parts[] = $r['closed'] . ' had been paid in a closed payment, which stays closed: fund a new payment to pay them.';
        }
        if ($r['blocked']) {
            $parts[] = 'Could not be unapproved: ' . implode('; ', $r['blocked']);
        }
        if ($r['skipped']) {
            $parts[] = 'Not approved, so skipped: ' . implode(', ', $r['skipped']) . '.';
        }

        return [$r['blocked'] || ! $r['done'] ? 'error' : ($r['skipped'] ? 'warning' : 'success'), implode(' ', $parts) ?: 'Nothing unapproved.'];
    }

    /** What was unapproved out of a payment, latest first. */
    public static function history(int $runId): Collection
    {
        return self::query()->where('salary_unapprovals.payment_run_id', $runId)->get();
    }

    /** [salary_id => its latest unapproval] */
    public static function latest(iterable $salaryIds): Collection
    {
        // Latest first, so the first one met per salary is the one kept.
        return collect($salaryIds)->filter()->unique()->chunk(1000)
            ->flatMap(fn ($ids) => self::query()->whereIn('salary_unapprovals.salary_id', $ids->values()->all())->get())
            ->unique('salary_id')->keyBy('salary_id');
    }

    /** "Unapproved 17 Dec by Ama: wrong account" for a table cell (escaped), or ''. */
    public static function hint(?object $u): string
    {
        return $u ? '<div class="small text-danger text-wrap" style="min-width:10rem">Unapproved ' . e(\Carbon\Carbon::parse($u->created_at)->format('d M') . ' by ' . ($u->by_name ?? 'unknown') . (! empty($u->replaced_name) ? ', replaced by ' . $u->replaced_name : '') . ': ' . $u->note) . '</div>' : '';
    }

    private static function query()
    {
        return DB::table('salary_unapprovals')
            ->leftJoin('employees', 'employees.id', '=', 'salary_unapprovals.employee_id')
            ->leftJoin('users as by_user', 'by_user.id', '=', 'salary_unapprovals.unapproved_by')
            ->leftJoin('users as approver', 'approver.id', '=', 'salary_unapprovals.approved_by')
            ->leftJoin('salaries as rs', 'rs.id', '=', 'salary_unapprovals.replaced_by')
            ->leftJoin('employees as re', 're.id', '=', 'rs.employee_id')
            ->orderByDesc('salary_unapprovals.id')
            ->select(['salary_unapprovals.*', 'employees.name as employee_name', 'by_user.name as by_name', 'approver.name as approver_name', 're.name as replaced_name', 'rs.employee_id as replaced_employee_id']);
    }
}

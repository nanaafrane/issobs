<?php

namespace App\Support;

use App\Models\Salary;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * What the company still has to pay of a salary.
 *
 * A guard has one salary a month, whatever number of locations he worked. Others can pay part or
 * all of it: a client (pay salary with a receipt, App\Services\Receipts\ReceiptSalaries) or a
 * creditor, a director say (Creditors > Paid on our behalf, App\Services\Banking\CreditorBook).
 * The company pays the balance through the pay list:
 *
 *   to pay = net salary - what others paid
 *
 * In salary_payments the company's own payments have a payment run; what others paid has none.
 *
 * Every page, list and file that pays or plans money uses this, never net_salary itself. The net
 * stays whole on the salary, the payslip, tax, SSNIT and cost to company.
 */
class SalaryBalance
{
    public const NOTHING = ['amount' => 0.0, 'client' => 0.0, 'receipts' => [], 'creditors' => []];

    /** "To pay" of a salaries row in a query joined with withPaid(): use this inside SUM(). */
    public const TO_PAY = '(COALESCE(salaries.net_salary, 0) - COALESCE(others_paid.paid, 0))';

    /**
     * Join what others paid, one row per salary, to a query on salaries. Totals are then a plain
     * SUM(TO_PAY): MySQL / MariaDB refuse sql() inside a SUM with GROUP BY (error 1055), because
     * its sub-query reads salaries.id. Name the columns of salaries in full in such a query.
     *
     * @template T of \Illuminate\Contracts\Database\Query\Builder
     * @param  T  $query
     * @return T
     */
    public static function withPaid($query)
    {
        return $query->leftJoinSub(
            DB::table('salary_payments')->whereNull('payment_run_id')->whereNotNull('salary_id')
                ->selectRaw('salary_id, SUM(amount) as paid')->groupBy('salary_id'),
            'others_paid', 'others_paid.salary_id', '=', 'salaries.id'
        );
    }

    /** SQL for "to pay" of one salaries row (a column of a list). For totals use withPaid() and TO_PAY. */
    public static function sql(string $table = 'salaries'): string
    {
        return "(COALESCE({$table}.net_salary, 0) - COALESCE((SELECT SUM(cp.amount) FROM salary_payments cp"
            . " WHERE cp.salary_id = {$table}.id AND cp.payment_run_id IS NULL), 0))";
    }

    /**
     * What others paid, by salary id (only salaries somebody else paid any of).
     *
     * @return array<int, array{amount: float, client: float, receipts: int[], creditors: array<int, array{name: string, amount: float}>}>
     */
    public static function paidByOthers(iterable $salaryIds): array
    {
        $out = [];
        foreach (collect($salaryIds)->filter()->unique()->chunk(1000) as $ids) {
            $rows = DB::table('salary_payments')
                ->leftJoin('creditor_entries', 'creditor_entries.id', '=', 'salary_payments.creditor_entry_id')
                ->leftJoin('creditors', 'creditors.id', '=', 'creditor_entries.creditor_id')
                ->whereIn('salary_payments.salary_id', $ids->values()->all())->whereNull('salary_payments.payment_run_id')
                ->orderBy('salary_payments.id')
                ->get(['salary_payments.salary_id', 'salary_payments.receipt_id', 'salary_payments.creditor_entry_id', 'salary_payments.amount', 'creditors.name']);
            foreach ($rows as $p) {
                $mine = $out[(int) $p->salary_id] ?? self::NOTHING;
                $mine['amount'] = round($mine['amount'] + (float) $p->amount, 2);
                if ($p->creditor_entry_id) {
                    $mine['creditors'][(int) $p->creditor_entry_id] = ['name' => $p->name ?? 'Creditor', 'amount' => round((float) $p->amount, 2)];
                } else {
                    $mine['client'] = round($mine['client'] + (float) $p->amount, 2);
                    $mine['receipts'] = array_values(array_unique([...$mine['receipts'], (int) $p->receipt_id]));
                }
                $out[(int) $p->salary_id] = $mine;
            }
        }

        return $out;
    }

    /** Look up what others paid for many salaries at once (Salary::toPay() then needs no query). */
    public static function load(iterable $salaries): void
    {
        $salaries = collect($salaries)->filter();
        $paid = self::paidByOthers($salaries->pluck('id'));
        foreach ($salaries as $s) {
            $s->others = $paid[(int) $s->id] ?? self::NOTHING;
        }
    }

    /** Total still to pay of these salaries. */
    public static function sum(iterable $salaries): float
    {
        $salaries = collect($salaries);
        self::load($salaries->filter(fn ($s) => $s->others === null));

        return round((float) $salaries->sum(fn (Salary $s) => $s->toPay()), 2);
    }

    /** Who paid, in words: "client paid 1,500.00 (R00012) · Kofi Boss paid 500.00 (entry #3)". */
    public static function who(array $others, bool $links = false): string
    {
        $esc = fn ($t) => $links ? e($t) : $t;
        $link = fn (string $can, string $url, string $title, string $text) => $links && Auth::user()?->canDo($can)
            ? '<a href="' . e($url) . '" title="' . e($title) . '">' . e($text) . '</a>' : $esc($text);
        $parts = [];
        if ($others['receipts']) {
            $parts[] = 'client paid ' . number_format($others['client'], 2) . ' ('
                . implode(', ', array_map(fn ($id) => $link('receipts.view', route('receipt.show', $id), 'Open the receipt', receipt_no($id)), $others['receipts'])) . ')';
        }
        foreach ($others['creditors'] as $id => $c) {
            $parts[] = $esc($c['name']) . ' paid ' . number_format($c['amount'], 2) . ' ('
                . $link('creditors.view', route('creditors.entry', $id), "Open the creditor's statement", 'entry #' . $id) . ')';
        }

        return implode(' · ', $parts);
    }

    /** "Net 2,700.00 · client paid 1,500.00 (R00012)", or '' when the company pays all of it. */
    public static function text(?Salary $s): string
    {
        return $s && $s->paidByOthers() >= 0.005 ? 'Net ' . number_format((float) $s->net_salary, 2) . ' · ' . self::who($s->others) : '';
    }

    /**
     * The same under the amount in a table cell (escaped), or ''. The receipt and creditor entry
     * numbers are links for who may open them, else plain text.
     */
    public static function note(?Salary $s): string
    {
        return self::text($s) === '' ? '' : '<div class="small text-muted fw-normal text-nowrap">Net '
            . number_format((float) $s->net_salary, 2) . ' · ' . self::who($s->others, true) . '</div>';
    }

    /** What is left to pay after every payment recorded, the company's too. */
    public static function left(Salary $salary): float
    {
        return round((float) $salary->net_salary - PaymentRuns::paidForSalary($salary->id), 2);
    }

    /** Somebody else's payment was recorded: off the pay list, and approved when nothing is left. */
    public static function recorded(Salary $salary, ?int $receiptId = null): void
    {
        PayList::drop([$salary->id]);   // it was saved there with another amount
        $salary->others = null;
        if ($salary->net_salary !== null && self::left($salary) < 0.005) {   // blank net: nobody knows yet what is left
            $salary->payment_status = 'approved';
            $salary->approval_date = now();
            $salary->user_id2 = Auth::id() ?? $salary->user_id2;
            $salary->paid_by_receipt_id = $receiptId;
            $salary->save();
        }
    }

    /** Somebody else's payment was taken back: owed again. */
    public static function takenBack(Salary $salary): void
    {
        $salary->others = null;
        if ($salary->payment_status === 'approved') {   // paid in part: it never left pending / on hold
            $salary->payment_status = 'pending';
            $salary->approval_date = null;
            $salary->paid_by_receipt_id = null;
            $salary->user_id2 = Auth::id() ?? $salary->user_id2;
            $salary->save();
        }
    }

    /** A pending salary whose net went down to what others already paid: nothing is left, it is paid. */
    public static function settleIfCovered(Salary $salary): void
    {
        if ($salary->net_salary === null) {
            return;
        }
        $last = DB::table('salary_payments')->where('salary_id', $salary->id)->whereNull('payment_run_id')->orderByDesc('id')->first(['receipt_id']);
        if ($last && self::left($salary) < 0.005) {
            self::recorded($salary, $last->receipt_id ? (int) $last->receipt_id : null);
        }
    }
}

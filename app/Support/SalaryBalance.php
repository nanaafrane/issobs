<?php

namespace App\Support;

use App\Models\Salary;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * What the company still has to pay of a salary.
 *
 * A guard has one salary a month, whatever number of locations he worked. A client can pay part
 * of it (pay salary with a receipt, App\Services\Receipts\ReceiptSalaries); the company pays the
 * balance through the pay list:
 *
 *   to pay = net salary - what clients paid with receipts
 *
 * Every page, list and file that pays or plans money uses this, never net_salary itself. The net
 * stays whole on the salary, the payslip, tax, SSNIT and cost to company.
 */
class SalaryBalance
{
    /** SQL for "to pay" of a salaries row, for sums. */
    public static function sql(string $table = 'salaries'): string
    {
        return "(COALESCE({$table}.net_salary, 0) - COALESCE((SELECT SUM(cp.amount) FROM salary_payments cp"
            . " WHERE cp.salary_id = {$table}.id AND cp.receipt_id IS NOT NULL), 0))";
    }

    /** @return array<int, array{amount: float, receipts: int[]}> by salary id, only salaries clients paid (part of) */
    public static function clientPaid(iterable $salaryIds): array
    {
        $out = [];
        foreach (collect($salaryIds)->filter()->unique()->chunk(1000) as $ids) {
            foreach (DB::table('salary_payments')->whereIn('salary_id', $ids->values()->all())->whereNotNull('receipt_id')
                ->orderBy('id')->get(['salary_id', 'receipt_id', 'amount']) as $p) {
                $mine = $out[(int) $p->salary_id] ?? ['amount' => 0.0, 'receipts' => []];
                $mine['amount'] = round($mine['amount'] + (float) $p->amount, 2);
                $mine['receipts'] = array_values(array_unique([...$mine['receipts'], (int) $p->receipt_id]));
                $out[(int) $p->salary_id] = $mine;
            }
        }

        return $out;
    }

    /** Look up what clients paid for many salaries at once (Salary::toPay() then needs no query). */
    public static function load(iterable $salaries): void
    {
        $salaries = collect($salaries)->filter();
        $paid = self::clientPaid($salaries->pluck('id'));
        foreach ($salaries as $s) {
            $s->clientPart = $paid[(int) $s->id] ?? ['amount' => 0.0, 'receipts' => []];
        }
    }

    /** Total still to pay of these salaries. */
    public static function sum(iterable $salaries): float
    {
        $salaries = collect($salaries);
        self::load($salaries->filter(fn ($s) => $s->clientPart === null));

        return round((float) $salaries->sum(fn (Salary $s) => $s->toPay()), 2);
    }

    /** "Net 2,700.00 · client paid 1,500.00 (R00012)", or '' when no client paid any of it. */
    public static function text(?Salary $s): string
    {
        if (! $s || $s->clientPaid() < 0.005) {
            return '';
        }

        return 'Net ' . number_format((float) $s->net_salary, 2) . ' · client paid ' . number_format($s->clientPaid(), 2)
            . ' (' . implode(', ', array_map(fn ($id) => receipt_no($id), $s->clientPart['receipts'])) . ')';
    }

    /**
     * The same under the amount in a table cell (escaped), or ''. The receipt numbers open the
     * receipt; plain text for who cannot see receipts (the receipt page refuses them: receipts.view).
     */
    public static function note(?Salary $s): string
    {
        if (self::text($s) === '') {
            return '';
        }
        $links = Auth::user()?->canDo('receipts.view');
        $receipts = array_map(fn ($id) => $links
            ? '<a href="' . e(route('receipt.show', $id)) . '" title="Open the receipt">' . e(receipt_no($id)) . '</a>'
            : e(receipt_no($id)), $s->clientPart['receipts']);

        return '<div class="small text-muted fw-normal text-nowrap">Net ' . number_format((float) $s->net_salary, 2)
            . ' · client paid ' . number_format($s->clientPaid(), 2) . ' (' . implode(', ', $receipts) . ')</div>';
    }
}

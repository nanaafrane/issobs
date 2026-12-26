<?php

namespace App\Support;

use App\Exports\SalaryBankExport;
use App\Models\Bank;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * "Salary file for this bank": the Excel file a bank is given (App\Exports\SalaryBankExport), of the
 * guards a page lists now. Used by the Bank month, Salary budget, Pay list and Salary payments pages,
 * so the same columns come out everywhere and a filtered list gives a filtered file.
 *
 * $lines is [salary id => ['amount' => what the bank pays him, or null for what is to pay, 'note' => text
 * for the STATUS column]]: one line per guard.
 */
class BankSalaryFile
{
    /** A bank id from a filter ("12", "bank-12", "b12"), or null when it is not one bank. */
    public static function bankId(mixed $key): ?int
    {
        return is_scalar($key) && preg_match('/^(?:bank-|b)?([1-9]\d*)$/', (string) $key, $m) ? (int) $m[1] : null;
    }

    /** @param string $filters what the list is filtered to, in words; '' for everyone */
    public static function download(?int $bankId, $month, array $lines, string $filters = '')
    {
        abort_unless(Auth::user()?->canDo('payroll.print'), 403, 'You need "Print / export" (Payroll) to download a bank\'s salary file.');
        if (! $bankId) {
            return back()->with('error', 'Choose one bank first: the salary file is for one bank at a time.');
        }
        $bank = Bank::findOrFail($bankId);
        if (! $lines) {
            return back()->with('error', 'No salary to pay through ' . $bank->name . ' in this list.');
        }
        $m = PaymentRuns::month($month);
        $name = $bank->name . ' Salaries For ' . $m->format('F, Y') . ($filters !== '' ? ' (filtered)' : '') . '.xlsx';

        return (new SalaryBankExport($m, $bank->id, [$bank->name, $m->format('F, Y'), $filters], $lines))->download(str_replace(['/', '\\'], '-', $name));
    }

    /**
     * Lines from rows that may name a guard more than once (his salary and a top-up): added up.
     *
     * @param iterable<array{salary: int, amount: float, topup: bool}> $rows
     */
    public static function lines(iterable $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $x = $out[$r['salary']] ?? ['amount' => 0.0, 'topups' => 0.0];
            $x['amount'] = round($x['amount'] + $r['amount'], 2);
            $x['topups'] = round($x['topups'] + ($r['topup'] ? $r['amount'] : 0), 2);
            $out[$r['salary']] = $x;
        }

        return array_map(fn ($x) => ['amount' => $x['amount'],
            'note' => $x['topups'] <= 0 ? '' : ($x['topups'] === $x['amount'] ? 'top-up' : 'incl. top-up ' . number_format($x['topups'], 2))], $out);
    }

    /**
     * Lines for a list of the salary payments page (PaymentRuns::people(), measured), of one bank.
     * The amount is the column on screen: Paid or Outstanding when that is shown, else what the
     * company pays. What clients and creditors paid themselves never goes to the bank, and held
     * salaries are left out unless the list is of what was already paid.
     *
     * @param string|null $show 'paid' | 'left' | null (all)
     * @param string|null $run the payment the list is of: its id, 'before', or null for the month
     */
    public static function linesForPeople(Collection $people, int $bankId, ?string $show, ?string $run): array
    {
        $people = $people->filter(fn ($p) => $p->channel === 'bank' && (int) $p->bank_id === $bankId
            && ($show === 'paid' || $p->row !== PaymentRuns::ROW_HOLD));
        $others = SalaryBalance::paidByOthers($people->where('kind', 'salary')->pluck('id'));
        $salaryOf = [];
        foreach ($people->where('kind', 'topup')->pluck('id')->chunk(1000) as $ids) {
            $salaryOf += DB::table('salary_top_ups')->whereIn('id', $ids->values()->all())->pluck('salary_id', 'id')->all();
        }

        $rows = [];
        foreach ($people as $p) {
            $topup = $p->kind === 'topup';
            $amount = (float) match ($show) { 'paid' => $p->paid_amt, 'left' => $p->left, default => $p->base };
            // Take off what others paid, where the figure on screen still has it: the month's paid and
            // total, and what is owed "before payment runs". A numbered payment's own figures are without it.
            if ($run === null ? $show !== 'left' : ($run === 'before' && $show !== 'paid')) {
                $amount -= $topup ? 0 : ($others[(int) $p->id]['amount'] ?? 0);
            }
            $salary = (int) ($topup ? ($salaryOf[$p->id] ?? 0) : $p->id);
            if (! $salary || (round($amount, 2) < 0.005 && ! ($p->no_net && $show === null))) {   // nothing to pay (or overpaid)
                continue;
            }
            $rows[] = ['salary' => $salary, 'amount' => max(0.0, round($amount, 2)), 'topup' => $topup];
        }

        return self::lines($rows);
    }
}

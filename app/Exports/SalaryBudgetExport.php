<?php

namespace App\Exports;

use App\Exports\Sheets\TableSheet;
use App\Support\SalaryBudget;
use App\Support\SalaryFunding;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * The salary budget as it is filtered on the page: its guards, then the same guards added up per
 * bank and per MoMo office.
 */
class SalaryBudgetExport implements WithMultipleSheets
{
    /** @param array<int, array> $info SalaryBudget::info() of these salaries */
    public function __construct(private Collection $salaries, private array $info, private string $title, private string $scope)
    {
    }

    public function sheets(): array
    {
        $sum = fn ($list) => round((float) $list->sum(fn ($s) => $s->toPay()), 2);
        $intro = [$this->title, $this->scope . ' · downloaded ' . now()->format('d M Y H:i')];
        $rows = $this->salaries->values()->map(fn ($s, $i) => [
            $i + 1, employee_no($s->employee_id), $s->employee?->name, $this->info[$s->id]['role'], $s->net_salary === null ? 'In budget, net pay not worked out' : 'In budget', $this->info[$s->id]['client'], $this->info[$s->id]['category'],
            $this->info[$s->id]['shift'], $s->field?->name, $this->info[$s->id]['paid_by'], round((float) $s->net_salary, 2), $s->paidByOthers(), $s->toPay(), \App\Support\SalaryBalance::text($s),
        ])->all();
        $n = $this->salaries->count();

        $groups = [];
        foreach (SalaryBudget::groups($this->salaries) as $channel => $list) {
            foreach ($list as $g) {
                $groups[] = [count($groups) + 1, SalaryFunding::CHANNELS[$channel], $g->name, $g->staff, $g->amount, $g->free, $g->short > 0 ? $g->short : null];
            }
        }

        return [
            new TableSheet('Guards', $intro, ['#', 'ID', 'Name', 'Role', 'Status', 'Client', 'Category', 'Shift', 'Office', 'Bank / MoMo', 'Total salaries', 'Paid', 'Outstanding', 'Paid by others'], $rows,
                ['Total', $n . ' ' . ($n === 1 ? 'guard' : 'guards'), '', '', '', '', '', '', '', '',
                    round((float) $this->salaries->sum('net_salary'), 2), round((float) $this->salaries->sum(fn ($s) => $s->paidByOthers()), 2), $sum($this->salaries), ''],
                [1 => TableSheet::INT, 11 => TableSheet::MONEY, 12 => TableSheet::MONEY, 13 => TableSheet::MONEY],
                [1 => 7, 2 => 13, 3 => 30, 4 => 20, 5 => 14, 6 => 30, 7 => 13, 8 => 12, 9 => 16, 10 => 22, 11 => 16, 12 => 16, 13 => 16, 14 => 40]),
            new TableSheet('By bank and office', $intro, ['#', 'Channel', 'Bank / office', 'Staff', 'Budget', 'Free in account', 'Short by'], $groups,
                ['Total', '', '', $n, $sum($this->salaries), '', ''],
                [1 => TableSheet::INT, 4 => TableSheet::INT, 5 => TableSheet::MONEY, 6 => TableSheet::MONEY, 7 => TableSheet::MONEY], [1 => 7, 2 => 10, 3 => 30, 4 => 8, 5 => 16, 6 => 18, 7 => 16]),
        ];
    }
}

<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

/**
 * The staff list of the salary-payments people modal (Total salaries, Paid, Outstanding, …)
 * as a sheet, filtered as it was on screen: a title block, one row per salary, a total row.
 */
class SalaryPaymentPeopleExport implements FromArray, WithTitle, WithEvents, WithColumnFormatting
{
    private const HEAD_ROW = 4;

    private const ROWS = ['main' => 'Main', 'hold' => 'Hold', 'topup' => 'Top-up'];

    /** @param array{base: string, paid: string, left: string} $labels */
    public function __construct(private Collection $people, private array $labels, private string $heading, private string $scope)
    {
    }

    public function title(): string
    {
        return 'Staff';
    }

    public function array(): array
    {
        $out = [
            [$this->heading],
            [($this->scope !== '' ? $this->scope . ' · ' : '') . 'downloaded ' . now()->format('d M Y H:i')],
            [''],   // a blank row (an empty array would be dropped)
            ['ID', 'Name', 'Type', 'Status', 'Client', 'Shift', 'Office', 'Bank / MoMo', $this->labels['base'], $this->labels['paid'], $this->labels['left']],
        ];
        foreach ($this->people as $p) {
            $out[] = [
                $p->employee_id,
                $p->name ?? 'Unknown',
                self::ROWS[$p->row] ?? $p->row,
                $p->row === 'hold' ? $p->status : null,
                $p->client,
                $p->shift,
                $p->office,
                $p->channel === 'bank' ? ($p->bank_name ?: 'Bank not set') : 'MoMo',
                round((float) $p->base, 2),
                round((float) $p->paid_amt, 2),
                round((float) $p->left, 2),
            ];
        }
        $count = fn ($k) => $this->people->filter(fn ($p) => abs((float) $p->{$k}) >= 0.005)->count();
        $out[] = ['Total', $this->people->count() . ' staff', null, null, null, null, null, null,
            round($this->people->sum(fn ($p) => (float) $p->base), 2),
            round($this->people->sum(fn ($p) => (float) $p->paid_amt), 2),
            round($this->people->sum(fn ($p) => (float) $p->left), 2)];
        $out[] = ['Staff', null, null, null, null, null, null, null, $this->people->count(), $count('paid_amt'), $count('left')];

        return $out;
    }

    public function columnFormats(): array
    {
        return ['I' => '#,##0.00', 'J' => '#,##0.00', 'K' => '#,##0.00'];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $e) {
                $sheet = $e->sheet->getDelegate();
                $total = self::HEAD_ROW + $this->people->count() + 1;
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
                $sheet->getStyle('A' . self::HEAD_ROW . ':K' . self::HEAD_ROW)->getFont()->setBold(true);
                $sheet->getStyle('A' . $total . ':K' . ($total + 1))->getFont()->setBold(true);
                $sheet->getStyle('I' . ($total + 1) . ':K' . ($total + 1))->getNumberFormat()->setFormatCode('0');
                $sheet->freezePane('A' . (self::HEAD_ROW + 1));
                $sheet->setAutoFilter('A' . self::HEAD_ROW . ':K' . max(self::HEAD_ROW, $total - 1));
                foreach (['A' => 12, 'B' => 30, 'C' => 9, 'D' => 14, 'E' => 30, 'F' => 10, 'G' => 18, 'H' => 18, 'I' => 16, 'J' => 18, 'K' => 18] as $col => $w) {
                    $sheet->getColumnDimension($col)->setWidth($w);
                }
            },
        ];
    }
}

<?php

namespace App\Exports;

use App\Support\PaymentRuns;
use App\Support\SalaryFunding;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * The "Payment report" table of the salary payments page, as it is on screen: Bank salaries by
 * bank, MoMo salaries by field office, each with its total, then the overall total; and for
 * every payment Staff paid | Paid | Balance | Staff left. From the same PaymentRuns::report().
 */
class SalaryPaymentReportExport implements FromArray, WithStrictNullComparison, WithStyles, WithTitle
{
    private const FIRST_DATA_ROW = 4;
    private const MONEY = '#,##0.00;[Red]-#,##0.00';

    /** @var array<int, string> sheet row => section | hold | topup | sub | grand | foot */
    private array $kinds = [];

    public function __construct(private array $report)
    {
    }

    public function title(): string
    {
        return 'Payment report';
    }

    private function lastColumn(): string
    {
        return Coordinate::stringFromColumnIndex(5 + 4 * count($this->report['columns']));
    }

    public function array(): array
    {
        $r = $this->report;
        $t = $r['totals'];
        $this->kinds = [];

        $head = ['Bank / office', 'Staff', 'Total salaries'];
        $sub = ['', '', ''];
        foreach ($r['columns'] as $c) {
            $channel = $c['run'] ? SalaryFunding::channelLabel($c['run']) : '';
            array_push($head, $c['label'] . ($channel !== '' ? ' · ' . $channel : '') . (! empty($c['date']) ? ' · ' . $c['date'] : ''), '', '', '');
            array_push($sub, 'Staff paid', 'Paid', 'Balance', 'Staff left');
        }
        array_push($head, 'Total paid', 'Outstanding');
        array_push($sub, '', '');
        $out = [['Salary payment report · ' . $r['month']->format('F Y')], $head, $sub];

        $add = function (array $line, string $kind = '') use (&$out) {
            $out[] = $line;
            $this->kinds[count($out)] = $kind;
        };

        $shown = 0;
        foreach (['bank' => 'Bank salaries · by the staff\'s bank', 'momo' => 'MoMo salaries · by field office'] as $channel => $name) {
            $rows = collect($r['rows'])->where('channel', $channel);
            if ($rows->isEmpty()) {
                continue;
            }
            if ($shown++) {
                $add([''], 'gap');
            }
            $add([$name], 'section');
            foreach ($rows as $row) {
                // The bank / office is named on its hold and top-up rows too, so a row still says whose it is once sorted or filtered.
                $label = $row['office'] . match ($row['row']) {
                    PaymentRuns::ROW_HOLD => ' · Hold',
                    PaymentRuns::ROW_TOPUP => ' · Top-ups',
                    default => '',
                };
                $add($this->line($label, $row), $row['row']);
            }
            $add($this->line('Total ' . SalaryFunding::CHANNELS[$channel], $t['channels'][$channel]), 'sub');
        }
        if (! $shown) {
            $add(['No salaries for ' . $r['month']->format('F Y') . '.']);
        }
        $add($this->line('Total', $t), 'grand');

        if ($r['funds']) {
            foreach (['released' => 'Funds released', 'difference' => 'Variance (released − paid)'] as $key => $label) {
                $line = [$label, '', ''];
                foreach ($r['columns'] as $c) {
                    array_push($line, '', $r['funds'][$c['key']][$key] ?? '', '', '');
                }
                $add(array_merge($line, ['', '']), 'foot');
            }
        }

        return $out;
    }

    /** One line of figures: a bank / office row, a channel total or the overall total. */
    private function line(string $label, array $f): array
    {
        $line = [$label, (int) $f['staff'], round($f['owed'], 2)];
        foreach ($this->report['columns'] as $c) {
            $k = $c['key'];
            array_push($line, (int) ($f['paid_staff'][$k] ?? 0), round($f['paid'][$k] ?? 0, 2), round($f['balance'][$k] ?? 0, 2), (int) ($f['balance_staff'][$k] ?? 0));
        }
        array_push($line, round($f['paid_total'], 2), round($f['outstanding'], 2));

        return $line;
    }

    public function styles(Worksheet $sheet)
    {
        $last = $this->lastColumn();
        $lastIndex = Coordinate::columnIndexFromString($last);
        $end = array_key_last($this->kinds);
        $first = self::FIRST_DATA_ROW;
        $fill = fn (string $range, string $rgb) => $sheet->getStyle($range)->getFill()->setFillType('solid')->getStartColor()->setRGB($rgb);

        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle("A2:{$last}3")->getFont()->setBold(true);
        $sheet->getStyle("A2:{$last}3")->getAlignment()->setHorizontal('center')->setVertical('center')->setWrapText(true);
        $sheet->getStyle("A2:{$last}{$end}")->getBorders()->getAllBorders()->setBorderStyle('thin')->getColor()->setRGB('D1D5DB');
        $fill("A2:{$last}3", 'EEF2FF');

        // Headings over two rows, each payment over its four columns.
        foreach ([1, 2, 3, $lastIndex - 1, $lastIndex] as $i) {
            $col = Coordinate::stringFromColumnIndex($i);
            $sheet->mergeCells("{$col}2:{$col}3");
        }
        $sheet->getStyle("B{$first}:B{$end}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("C{$first}:{$last}{$end}")->getNumberFormat()->setFormatCode(self::MONEY);
        $sheet->getColumnDimension('A')->setWidth(36);
        $sheet->getColumnDimension('B')->setWidth(8);
        for ($i = 3; $i <= $lastIndex; $i++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setWidth(16);
        }
        for ($i = 4; $i < $lastIndex - 1; $i += 4) {
            [$from, $to] = [Coordinate::stringFromColumnIndex($i), Coordinate::stringFromColumnIndex($i + 3)];
            $sheet->mergeCells("{$from}2:{$to}2");
            foreach ([$from, $to] as $col) {   // the two staff counts
                $sheet->getStyle("{$col}{$first}:{$col}{$end}")->getNumberFormat()->setFormatCode('#,##0');
                $sheet->getColumnDimension($col)->setWidth(9);
            }
        }

        foreach ($this->kinds as $n => $kind) {
            $range = "A{$n}:{$last}{$n}";
            if (in_array($kind, ['section', 'sub', 'grand', 'foot'], true)) {
                $sheet->getStyle($range)->getFont()->setBold(true);
            }
            match ($kind) {
                'section' => $fill($range, 'EEF2FF'),
                'sub', 'foot' => $fill($range, 'F8FAFC'),
                'grand' => $fill($range, 'E5E7EB'),
                PaymentRuns::ROW_HOLD, PaymentRuns::ROW_TOPUP => $sheet->getStyle("A{$n}")->getAlignment()->setIndent(1),
                default => null,
            };
        }
        $sheet->freezePane('D4');
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(2, 3);

        return [];
    }
}

<?php

namespace App\Exports\Sheets;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/**
 * One table on a sheet: a few title lines, a header row, the rows and an optional bold
 * total row. Header frozen, filters on, number formats and widths by column (1-based).
 * Used for every sheet of the receipts report workbook.
 */
class TableSheet implements FromArray, WithTitle, WithEvents, WithStrictNullComparison
{
    public const MONEY = '#,##0.00';
    public const INT = '#,##0';
    public const PCT = '0.0%';
    public const DATE = 'dd mmm yyyy';

    /**
     * @param list<string> $intro title lines (the first is bold)
     * @param list<string> $head column headings
     * @param list<list<mixed>> $rows
     * @param list<mixed>|null $total
     * @param array<int, string> $formats column number => number format
     * @param array<int, int> $widths column number => width
     */
    public function __construct(
        private string $title,
        private array $intro,
        private array $head,
        private array $rows,
        private ?array $total = null,
        private array $formats = [],
        private array $widths = [],
        private array $subtotals = [],   // bold rows between the table and the total (e.g. standard / state)
    ) {
    }

    public function title(): string
    {
        return mb_substr(trim(preg_replace('/[\\\\\/?*\[\]:]+/', ' ', $this->title)), 0, 31) ?: 'Sheet';
    }

    private function headRow(): int
    {
        return count($this->intro) + 2; // intro lines, a blank line, then the header
    }

    public function array(): array
    {
        $out = array_map(fn ($line) => [$line], $this->intro);
        $out[] = [''];
        $out[] = $this->head;
        foreach ($this->rows as $row) {
            $out[] = array_values($row);
        }
        foreach ($this->subtotals as $row) {
            $out[] = array_values($row);
        }
        if ($this->total !== null) {
            $out[] = array_values($this->total);
        }

        return $out;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $e) {
                $sheet = $e->sheet->getDelegate();
                $head = $this->headRow();
                $lastCol = Coordinate::stringFromColumnIndex(max(1, count($this->head)));
                $firstBold = $head + count($this->rows) + 1;
                $lastRow = $head + count($this->rows) + count($this->subtotals) + ($this->total !== null ? 1 : 0);

                if ($this->intro) {
                    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
                }
                $sheet->getStyle("A{$head}:{$lastCol}{$head}")->getFont()->setBold(true);
                $sheet->getStyle("A{$head}:{$lastCol}{$head}")->getAlignment()->setWrapText(true);
                $sheet->freezePane('B' . ($head + 1));
                if ($this->rows) {
                    $sheet->setAutoFilter("A{$head}:{$lastCol}" . ($head + count($this->rows)));
                }
                if ($this->total !== null || $this->subtotals) {
                    $sheet->getStyle("A{$firstBold}:{$lastCol}{$lastRow}")->getFont()->setBold(true);
                }
                if ($lastRow > $head) {
                    foreach ($this->formats as $col => $format) {
                        $c = Coordinate::stringFromColumnIndex($col);
                        $sheet->getStyle($c . ($head + 1) . ':' . $c . $lastRow)->getNumberFormat()->setFormatCode($format);
                    }
                }
                foreach ($this->widths as $col => $width) {
                    $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col))->setWidth($width);
                }
            },
        ];
    }
}

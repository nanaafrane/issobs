<?php

namespace App\Support\Imports\Sheets;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * The sheet people fill in, laid out like the employee template: an instruction on row 1,
 * headers on row 2 (red = required, a note on hover), rows from row 3 with dropdowns, and
 * a grey "Row check" column that flags missing required cells and repeats before upload.
 */
class DataSheet implements FromArray, WithTitle, WithEvents
{
    public const FIRST_ROW = 3;

    /** @param Column[] $columns */
    public function __construct(private string $name, private array $columns, private int $maxRows, private array $uniqueKeys = [])
    {
    }

    public function title(): string
    {
        return $this->name;
    }

    public function array(): array
    {
        $headers = array_map(fn (Column $c) => $c->label(), $this->columns);
        $headers[] = 'Row check (automatic)';

        return [
            ['Fill in one row per line from row 3. Red headers are required; hover over a header to see what it expects. Do not rename, move or delete columns.'],
            $headers,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $ws = $event->sheet->getDelegate();
                $first = self::FIRST_ROW;
                $last = $first + $this->maxRows - 1;
                $n = count($this->columns);
                $L = fn (int $i) => Coordinate::stringFromColumnIndex($i);
                $lastCol = $L($n);
                $checkCol = $L($n + 1);
                $fill = fn ($range, $argb) => $ws->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB($argb);
                $col = [];

                $ws->getParent()->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);
                $ws->mergeCells('A1:' . $checkCol . '1');
                $ws->getStyle('A1')->getFont()->setBold(true)->getColor()->setARGB('FF1F3864');
                $ws->getStyle('A1')->getAlignment()->setWrapText(true);
                $ws->getRowDimension(1)->setRowHeight(30);
                $fill('A' . $first . ':' . $lastCol . $last, 'FFFFF2CC');

                foreach (array_values($this->columns) as $i => $column) {
                    $c = $L($i + 1);
                    $col[$column->key] = $c;
                    $ws->getColumnDimension($c)->setWidth($column->width);
                    $fill($c . '2', $column->required ? 'FFC00000' : 'FF1F3864');
                    if ($column->note !== '') {
                        $ws->getComment($c . '2')->getText()->createTextRun($column->note);
                        $ws->getComment($c . '2')->setWidth('240pt')->setHeight('60pt');
                    }
                    $range = $c . $first . ':' . $c . $last;
                    $this->format($ws, $column, $range);
                }

                $ws->getStyle('A2:' . $lastCol . '2')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
                $ws->getStyle('A2:' . $checkCol . '2')->getAlignment()->setWrapText(true)->setVertical('center')->setHorizontal('center');
                $ws->getRowDimension(2)->setRowHeight(34);

                $fill($checkCol . '2', 'FFE7E6E6');
                $ws->getStyle($checkCol . '2')->getFont()->setBold(true);
                $ws->getColumnDimension($checkCol)->setWidth(30);
                $required = array_filter($this->columns, fn (Column $c) => $c->required);
                for ($r = $first; $r <= $last; $r++) {
                    $tests = [];
                    if ($required) {
                        $tests[] = ['OR(' . implode(',', array_map(fn (Column $c) => $col[$c->key] . $r . '=""', $required)) . ')', 'Missing required field'];
                    }
                    foreach ($this->uniqueKeys as $key) {
                        if (isset($col[$key])) {
                            $k = $col[$key];
                            $tests[] = ["AND({$k}{$r}<>\"\",COUNTIF(\${$k}\${$first}:\${$k}\${$last},{$k}{$r})>1)", 'Repeated in this file'];
                        }
                    }
                    $formula = '"OK"';
                    foreach (array_reverse($tests) as [$test, $message]) {
                        $formula = "IF({$test},\"{$message}\",{$formula})";
                    }
                    $ws->setCellValue($checkCol . $r, "=IF(COUNTA(A{$r}:{$lastCol}{$r})=0,\"\",{$formula})");
                }
                $fill($checkCol . $first . ':' . $checkCol . $last, 'FFE7E6E6');
                $ws->getStyle($checkCol . $first . ':' . $checkCol . $last)->getFont()->setBold(true);
                $ws->freezePane('B3');
            },
        ];
    }

    private function format($ws, Column $column, string $range): void
    {
        $list = $column->listName();
        if ($list !== null) {
            $ws->setDataValidation($range, (new DataValidation())->setType(DataValidation::TYPE_LIST)
                ->setErrorStyle(DataValidation::STYLE_STOP)->setAllowBlank(true)->setShowDropDown(true)->setShowErrorMessage(true)
                ->setErrorTitle('Choose from the list')->setError('Pick a value from the list.')->setFormula1($list));

            return;
        }
        match ($column->kind) {
            'text' => $ws->getStyle($range)->getNumberFormat()->setFormatCode('@'),
            'date' => tap($ws->getStyle($range)->getNumberFormat()->setFormatCode('dd/mm/yyyy'), fn () => $ws->setDataValidation($range,
                (new DataValidation())->setType(DataValidation::TYPE_DATE)->setOperator(DataValidation::OPERATOR_BETWEEN)
                    ->setFormula1('DATE(1990,1,1)')->setFormula2('DATE(2100,12,31)')->setAllowBlank(true)->setShowErrorMessage(true)
                    ->setErrorTitle('Date')->setError('Enter a real date, e.g. 31/12/2026.'))),
            'money' => $ws->getStyle($range)->getNumberFormat()->setFormatCode('#,##0.00'),
            'number' => tap($ws->getStyle($range)->getNumberFormat()->setFormatCode('0'), fn () => $ws->setDataValidation($range,
                (new DataValidation())->setType(DataValidation::TYPE_WHOLE)->setOperator(DataValidation::OPERATOR_GREATERTHANOREQUAL)
                    ->setFormula1('0')->setAllowBlank(true)->setShowErrorMessage(true)->setErrorTitle('Whole number')->setError('Enter a whole number of 0 or more.'))),
            default => null,
        };
    }
}

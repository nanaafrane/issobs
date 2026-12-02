<?php

namespace App\Support\Imports\Sheets;

use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * The rows that were not imported, in the template's columns plus "Errors" and "Sheet row".
 * Fix them and upload this file again: the extra columns are ignored.
 */
class ErrorReportExport extends DefaultValueBinder implements FromArray, WithTitle, WithEvents, WithCustomValueBinder
{
    use Exportable;

    /** @param Column[] $columns */
    public function __construct(private string $sheetName, private array $columns, private array $rows, public array $results)
    {
    }

    public function title(): string
    {
        return $this->sheetName;
    }

    public function array(): array
    {
        $out = [
            ['Rows that were NOT imported. Fix them using the Errors column, then upload this file again (the Errors and Sheet row columns are ignored).'],
            array_merge(array_map(fn (Column $c) => $c->label(), $this->columns), ['Errors', 'Sheet row']),
        ];
        foreach ($this->results as $result) {
            if (! $result['errors']) {
                continue;
            }
            $values = array_map(fn (Column $c) => $this->rows[$result['row']][$c->key] ?? null, $this->columns);
            $out[] = array_merge($values, [implode("\n", $result['errors']), (string) $result['row']]);
        }

        return $out;
    }

    public function bindValue(Cell $cell, $value)
    {
        if ($value === null || $value === '') {
            return parent::bindValue($cell, $value);
        }
        $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

        return true;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $ws = $event->sheet->getDelegate();
                $n = count($this->columns);
                $errCol = Coordinate::stringFromColumnIndex($n + 1);
                $rowCol = Coordinate::stringFromColumnIndex($n + 2);
                $ws->getStyle('A1')->getFont()->setBold(true)->getColor()->setARGB('FFC00000');
                $ws->getStyle('A2:' . $rowCol . '2')->getFont()->setBold(true);
                foreach (array_values($this->columns) as $i => $c) {
                    $ws->getColumnDimension(Coordinate::stringFromColumnIndex($i + 1))->setWidth($c->width);
                }
                $ws->getColumnDimension($errCol)->setWidth(60);
                $last = $ws->getHighestRow();
                if ($last >= 3) {
                    $ws->getStyle($errCol . '3:' . $errCol . $last)->getFont()->getColor()->setARGB('FFC00000');
                    $ws->getStyle($errCol . '3:' . $errCol . $last)->getAlignment()->setWrapText(true);
                }
                $ws->freezePane('B3');
            },
        ];
    }
}

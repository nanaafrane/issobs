<?php

namespace App\Support\Imports\Sheets;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/** First sheet of a template: how to fill it in, then every column with an example. */
class InstructionsSheet implements FromArray, WithTitle, WithEvents
{
    private array $headingRows = [];

    private int $tableHeaderRow = 0;

    /** @param Column[] $columns */
    public function __construct(private string $title, private array $lines, private array $columns)
    {
    }

    public function title(): string
    {
        return 'Instructions';
    }

    public function array(): array
    {
        $out = [[$this->title], ['']];
        foreach ($this->lines as [$text, $style]) {
            $out[] = [$text];
            if ($style === 'h') {
                $this->headingRows[] = count($out);
            }
        }
        $out[] = [''];
        $out[] = ['Columns'];
        $this->headingRows[] = count($out);
        $out[] = ['Column', 'Required', 'What to enter', 'Example'];
        $this->tableHeaderRow = count($out);
        foreach ($this->columns as $c) {
            $out[] = [$c->header, $c->required ? 'Yes' : '', $c->note, $c->example ?? ''];
        }

        return $out;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $ws = $event->sheet->getDelegate();
                $ws->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setARGB('FF1F3864');
                foreach ($this->headingRows as $r) {
                    $ws->getStyle('A' . $r)->getFont()->setBold(true)->getColor()->setARGB('FF1F3864');
                }
                $h = $this->tableHeaderRow;
                $ws->getStyle("A{$h}:D{$h}")->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
                $ws->getStyle("A{$h}:D{$h}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF1F3864');
                $last = $h + count($this->columns);
                $ws->getStyle("C{$h}:C{$last}")->getAlignment()->setWrapText(true);
                $ws->getColumnDimension('A')->setWidth(28);
                $ws->getColumnDimension('B')->setWidth(10);
                $ws->getColumnDimension('C')->setWidth(70);
                $ws->getColumnDimension('D')->setWidth(26);
            },
        ];
    }
}

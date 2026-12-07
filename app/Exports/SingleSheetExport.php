<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Downloads one prepared sheet (e.g. a Sheets\TableSheet) as its own workbook. */
class SingleSheetExport implements WithMultipleSheets
{
    public function __construct(private object $sheet)
    {
    }

    public function sheets(): array
    {
        return [$this->sheet];
    }
}

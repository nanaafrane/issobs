<?php

namespace App\Exports;

use App\Support\InvoiceList;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * The invoice list as a workbook, with the filters on the page:
 *   Invoices  one row per invoice: amount, received, withheld, outstanding and how it was paid
 *   Payments  one row per payment (each once, in full): the sheet to tick against a bank statement
 */
class InvoiceListExport implements WithMultipleSheets
{
    use Exportable;

    public function __construct(private readonly InvoiceList $list)
    {
    }

    public function sheets(): array
    {
        return [new InvoicesSheet($this->list), new InvoicePaymentsSheet($this->list)];
    }
}

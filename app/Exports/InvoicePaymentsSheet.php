<?php

namespace App\Exports;

use App\Support\InvoiceList;
use App\Support\InvoicePayments;
use App\Support\ReceiptReport;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** One row per payment and mode, oldest first, each in full and once: tick it against the bank statement. */
class InvoicePaymentsSheet implements FromGenerator, WithHeadings, WithStyles, WithTitle, ShouldAutoSize
{
    public function __construct(private readonly InvoiceList $list)
    {
    }

    public function title(): string
    {
        return 'Payments';
    }

    public function headings(): array
    {
        return ['Receipt Date', 'Receipt No.', 'Client', 'Field Office', 'Mode', 'Amount', 'Reference', "Client's Bank", 'Paid Into', 'Date Banked', 'Where it is', 'Approved', 'Invoices Paid'];
    }

    public function generator(): \Generator
    {
        $filter = $this->list->payments;
        for ($page = 1; ; $page++) {
            $receipts = $this->list->receipts()->with(['client.field'])
                ->orderByRaw(ReceiptReport::DATE_SQL)->orderBy('receipts.id')->forPage($page, 500)->get();
            if ($receipts->isEmpty()) {
                return;
            }
            $lines = InvoicePayments::lines($receipts);
            $receipts->load('allocations');
            foreach ($receipts as $r) {
                foreach ($lines[$r->id] as $l) {
                    if ($filter->mode && $l['mode'] !== $filter->mode) {
                        continue;
                    }
                    yield [
                        InvoicePayments::date($r)?->format('Y-m-d') ?? '',
                        receipt_prefix() . $r->id,
                        trim((string) ($r->client?->business_name ?: $r->client?->name)),
                        $r->client?->field?->name,
                        $l['label'], $l['amount'], $l['ref'], $l['payer'], $l['bank'] ?? '',
                        $l['banked']?->format('Y-m-d') ?? '', $l['where'],
                        $r->ho_status === 'approved' ? 'Yes' : 'No',
                        $r->allocations->pluck('invoice_id')->unique()->map(fn ($id) => invoice_prefix() . $id)->implode(', '),
                    ];
                }
            }
        }
    }

    public function styles(Worksheet $sheet)
    {
        $sheet->freezePane('A2');

        return [1 => ['font' => ['bold' => true]]];
    }
}

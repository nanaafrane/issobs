<?php

namespace App\Exports;

use App\Support\ClientType;
use App\Support\InvoiceList;
use App\Support\InvoicePayments;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** One row per invoice. Several payments on one invoice are joined with "; " in the payment columns. */
class InvoicesSheet implements FromQuery, WithHeadings, WithMapping, WithStyles, WithTitle, ShouldAutoSize
{
    public function __construct(private readonly InvoiceList $list)
    {
    }

    public function title(): string
    {
        return 'Invoices';
    }

    public function query()
    {
        return $this->list->ordered($this->list->matching());
    }

    /** Called by the exporter with each chunk of rows: load their payments in one go. */
    public function prepareRows($rows)
    {
        $payments = InvoicePayments::forInvoices($rows->pluck('id'));

        return $rows->each(fn ($i) => $i->setAttribute('payment_list', $payments[$i->id] ?? []));
    }

    public function headings(): array
    {
        return ['Invoice No.', 'Invoice Month', 'Client', 'Client type', 'Field Office', 'Amount', 'Received', 'WHT', 'VAT 7%', 'Other deductions', 'Outstanding',
            'Status', 'Receipt Date', 'Receipt No.', 'Mode of Payment', 'Reference', 'Paid Into', 'Due Date', 'Phone', 'Staff', 'Date Created'];
    }

    public function map($i): array
    {
        $join = fn (callable $one) => collect($i->payment_list)->map($one)->filter(fn ($v) => $v !== '')->unique()->implode('; ');
        $lines = fn (callable $one) => collect($i->payment_list)->flatMap(fn ($p) => $p['lines'])->map($one)->filter(fn ($v) => $v !== '')->unique()->implode('; ');

        return [
            invoice_prefix() . $i->id,
            $i->invoice_month ? Carbon::parse($i->invoice_month)->format('F Y') : '',
            trim((string) ($i->client_business_name ?: $i->client_name)),
            ClientType::SHORT[ClientType::of($i)],
            $i->field_name,
            (float) $i->total, round((float) $i->received, 2), round((float) $i->wht, 2), round((float) $i->vat7, 2), round((float) $i->deducted, 2),
            round((float) $i->total - (float) $i->settled, 2),
            InvoiceList::STATUSES[InvoiceList::stateOf($i)] . (collect($i->payment_list)->contains('approved', false) ? ' (payment not approved)' : ''),
            $join(fn ($p) => $p['date']?->format('Y-m-d') ?? ''),
            $join(fn ($p) => receipt_prefix() . $p['receipt_id']),
            $join(fn ($p) => $p['opening'] ? 'Credit from the old system' : collect($p['lines'])->pluck('label')->implode(' + ')),
            $lines(fn ($l) => $l['ref']),
            $lines(fn ($l) => $l['where']),
            $i->due_date ? Carbon::parse($i->due_date)->format('Y-m-d') : '',
            $i->phone_number,
            $i->staff_name,
            $i->created_at ? $i->created_at->format('Y-m-d H:i') : '',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        $sheet->freezePane('A2');

        return [1 => ['font' => ['bold' => true]]];
    }
}

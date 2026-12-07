<?php

namespace App\Exports;

use App\Support\ReceiptReport;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

/**
 * The receipts report's field-office drill-down as a sheet: a title block with the
 * receipt dates and invoice months, a summary, one row per client and a total row.
 */
class FieldOfficeReceiptsExport implements FromArray, WithTitle, WithEvents, WithColumnFormatting, WithStrictNullComparison
{
    private const HEAD_ROW = 13;
    private const LAST_COL = 'M';
    private const STATUS = ['paid' => 'Fully paid', 'part' => 'Part paid', 'unpaid' => 'Unpaid', 'none' => 'No invoices'];

    /**
     * @param Collection<int, array> $rows ReceiptReport::fieldClientsWithInvoices(), possibly filtered
     * @param string|null $filter a ReceiptReport::FIELD_CLIENT_FILTERS key, or null for every client
     */
    public function __construct(
        private Collection $rows,
        private ReceiptReport $report,
        private string $office,
        private ?string $filter = null,
        private ?int $allClients = null,
    ) {
    }

    public function title(): string
    {
        return mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $this->office), 0, 31);
    }

    public function array(): array
    {
        $r = $this->rows;
        $months = $this->report->invoiceMonthCount();
        $men = $months > 1 ? 'Men (summed over ' . $months . ' months)' : 'Men';

        $out = [
            ['Field office details — ' . $this->office],
            ['Receipts dated ' . $this->report->label() . ($this->report->hasInvoiceFilter() ? ' that paid ' . $this->report->invoiceFilterLabel() : '')],
            ['Invoices for ' . $this->report->invoiceMonthsLabel() . ' · paid / outstanding balances as at ' . now()->format('d M Y')],
            [$this->filter
                ? 'Showing: ' . ReceiptReport::FIELD_CLIENT_FILTERS[$this->filter] . ' (' . $r->count() . ' of ' . ($this->allClients ?? $r->count()) . ' clients)'
                : 'Showing: all ' . $r->count() . ' clients'],
            [''],
            ['Summary', 'Count', 'Amount (GH₵)'],
            ['Receipts (head-office approved)', $r->sum('entries'), round($r->sum('total'), 2)],
            ['Invoices', $r->sum('invoices'), round($r->sum('billed'), 2)],
            ['Paid invoices (count fully paid · amount settled)', $r->sum('paid_cnt'), round($r->sum('paid_amt'), 2)],
            ['Outstanding invoices (' . $r->sum('part_cnt') . ' part paid)', $r->sum('os_cnt'), round($r->sum('os_amt'), 2)],
            [$men, $r->sum('men') + 0, null],
            [''],
            ['Client', 'Status', 'Receipts', 'Received (GH₵)', 'Invoices', $men, 'Billed (GH₵)', 'Paid invoices', 'Paid (GH₵)', 'Outstanding invoices', 'Outstanding (GH₵)', 'Share of received', 'Paid on (receipt dates)'],
        ];

        $received = (float) $r->sum('total');
        foreach ($r as $c) {
            $out[] = [
                $c['client'], self::STATUS[$c['status'] ?? 'none'] ?? '', $c['entries'], $c['total'], $c['invoices'], $c['men'] + 0, $c['billed'],
                $c['paid_cnt'], $c['paid_amt'], $c['os_cnt'], $c['os_amt'],
                $received > 0 ? $c['total'] / $received : 0,
                implode(', ', array_map(fn ($d) => \Carbon\Carbon::parse($d)->format('d M Y'), $c['paid_on'] ?? [])),
            ];
        }
        $out[] = ['Total (' . $r->count() . ' clients)', '', $r->sum('entries'), round($received, 2), $r->sum('invoices'), $r->sum('men') + 0,
            round($r->sum('billed'), 2), $r->sum('paid_cnt'), round($r->sum('paid_amt'), 2), $r->sum('os_cnt'), round($r->sum('os_amt'), 2), $received > 0 ? 1 : 0, ''];

        return $out;
    }

    public function columnFormats(): array
    {
        return ['D' => '#,##0.00', 'F' => '#,##0.##', 'G' => '#,##0.00', 'I' => '#,##0.00', 'K' => '#,##0.00', 'L' => '0.0%'];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $e) {
                $sheet = $e->sheet->getDelegate();
                $head = self::HEAD_ROW;
                $last = $head + $this->rows->count() + 1;
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
                $sheet->getStyle('A4')->getFont()->setItalic(true);
                $sheet->getStyle('A6:C6')->getFont()->setBold(true);
                $sheet->getStyle('C7:C10')->getNumberFormat()->setFormatCode('#,##0.00');
                $sheet->getStyle('A' . $head . ':' . self::LAST_COL . $head)->getFont()->setBold(true);
                $sheet->getStyle('A' . $head . ':' . self::LAST_COL . $head)->getAlignment()->setWrapText(true);
                $sheet->getStyle('A' . $last . ':' . self::LAST_COL . $last)->getFont()->setBold(true);
                $sheet->freezePane('B' . ($head + 1));
                $sheet->setAutoFilter('A' . $head . ':' . self::LAST_COL . max($head, $last - 1));
                foreach (['A' => 40, 'B' => 12, 'C' => 10, 'D' => 15, 'E' => 10, 'F' => 12, 'G' => 15, 'H' => 11, 'I' => 15, 'J' => 13, 'K' => 16, 'L' => 11, 'M' => 40] as $col => $w) {
                    $sheet->getColumnDimension($col)->setWidth($w);
                }
            },
        ];
    }
}

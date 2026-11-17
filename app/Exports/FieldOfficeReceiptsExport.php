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
    private const HEAD_ROW = 12;
    private const LAST_COL = 'K';

    /** @param Collection<int, array> $rows ReceiptReport::fieldClientsWithInvoices() */
    public function __construct(private Collection $rows, private ReceiptReport $report, private string $office)
    {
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
            [''],
            ['Summary', 'Count', 'Amount (GH₵)'],
            ['Receipts (head-office approved)', $r->sum('entries'), round($r->sum('total'), 2)],
            ['Invoices', $r->sum('invoices'), round($r->sum('billed'), 2)],
            ['Paid invoices (count fully paid · amount settled)', $r->sum('paid_cnt'), round($r->sum('paid_amt'), 2)],
            ['Outstanding invoices (' . $r->sum('part_cnt') . ' part paid)', $r->sum('os_cnt'), round($r->sum('os_amt'), 2)],
            [$men, $r->sum('men') + 0, null],
            [''],
            ['Client', 'Receipts', 'Received (GH₵)', 'Invoices', $men, 'Billed (GH₵)', 'Paid invoices', 'Paid (GH₵)', 'Outstanding invoices', 'Outstanding (GH₵)', 'Share of received'],
        ];

        $received = (float) $r->sum('total');
        foreach ($r as $c) {
            $out[] = [
                $c['client'], $c['entries'], $c['total'], $c['invoices'], $c['men'] + 0, $c['billed'],
                $c['paid_cnt'], $c['paid_amt'], $c['os_cnt'], $c['os_amt'],
                $received > 0 ? $c['total'] / $received : 0,
            ];
        }
        $out[] = ['Total (' . $r->count() . ' clients)', $r->sum('entries'), round($received, 2), $r->sum('invoices'), $r->sum('men') + 0,
            round($r->sum('billed'), 2), $r->sum('paid_cnt'), round($r->sum('paid_amt'), 2), $r->sum('os_cnt'), round($r->sum('os_amt'), 2), $received > 0 ? 1 : 0];

        return $out;
    }

    public function columnFormats(): array
    {
        return ['C' => '#,##0.00', 'E' => '#,##0.##', 'F' => '#,##0.00', 'H' => '#,##0.00', 'J' => '#,##0.00', 'K' => '0.0%'];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $e) {
                $sheet = $e->sheet->getDelegate();
                $head = self::HEAD_ROW;
                $last = $head + $this->rows->count() + 1;
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
                $sheet->getStyle('A5:C5')->getFont()->setBold(true);
                $sheet->getStyle('A' . $head . ':' . self::LAST_COL . $head)->getFont()->setBold(true);
                $sheet->getStyle('A' . $head . ':' . self::LAST_COL . $head)->getAlignment()->setWrapText(true);
                $sheet->getStyle('A' . $last . ':' . self::LAST_COL . $last)->getFont()->setBold(true);
                $sheet->freezePane('B' . ($head + 1));
                $sheet->setAutoFilter('A' . $head . ':' . self::LAST_COL . max($head, $last - 1));
                foreach (['A' => 40, 'B' => 10, 'C' => 15, 'D' => 10, 'E' => 12, 'F' => 15, 'G' => 11, 'H' => 15, 'I' => 13, 'J' => 16, 'K' => 11] as $col => $w) {
                    $sheet->getColumnDimension($col)->setWidth($w);
                }
            },
        ];
    }
}

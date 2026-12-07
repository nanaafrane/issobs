<?php

namespace App\Exports;

use App\Support\ReceiptReport;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/**
 * The receipts report's field-office drill-down as a sheet: a title block with the
 * receipt dates and invoice months, a summary, one row per client and a total row.
 * With $withOffice, a "Field office" column is added (the all-offices sheet of the
 * report's Excel download, which is this same sheet for every office together).
 */
class FieldOfficeReceiptsExport implements FromArray, WithTitle, WithEvents, WithStrictNullComparison
{
    private const HEAD_ROW = 13;
    private const STATUS = ['paid' => 'Fully paid', 'part' => 'Part paid', 'unpaid' => 'Unpaid', 'none' => 'No invoices'];

    /**
     * @param Collection<int, array> $rows ReceiptReport::fieldClientsWithInvoices(), possibly filtered
     *                                     (with $withOffice: each row also has 'office')
     * @param string|null $filter a ReceiptReport::FIELD_CLIENT_FILTERS key, or null for every client
     */
    public function __construct(
        private Collection $rows,
        private ReceiptReport $report,
        private string $office,
        private ?string $filter = null,
        private ?int $allClients = null,
        private bool $withOffice = false,
        private ?string $sheetTitle = null,
    ) {
    }

    public function title(): string
    {
        return mb_substr(trim(preg_replace('/[\\\\\/?*\[\]:]+/', ' ', $this->sheetTitle ?? $this->office)), 0, 31) ?: 'Field office';
    }

    /** Column heading => [number format, width]. */
    private function columns(): array
    {
        $months = $this->report->invoiceMonthCount();
        $men = $months > 1 ? 'Men (summed over ' . $months . ' months)' : 'Men';

        return array_merge(
            ['Client' => [null, 40]],
            $this->withOffice ? ['Field office' => [null, 18]] : [],
            [
                'Status' => [null, 12], 'Receipts' => [null, 10], 'Received (GH₵)' => ['#,##0.00', 15], 'Invoices' => [null, 10],
                $men => ['#,##0.##', 12], 'Billed (GH₵)' => ['#,##0.00', 15], 'Paid invoices' => [null, 11], 'Paid (GH₵)' => ['#,##0.00', 15],
                'Outstanding invoices' => [null, 13], 'Outstanding (GH₵)' => ['#,##0.00', 16], 'Share of received' => ['0.0%', 11],
                'Paid on (receipt dates)' => [null, 40],
            ],
        );
    }

    public function array(): array
    {
        $r = $this->rows;
        $months = $this->report->invoiceMonthCount();
        $men = $months > 1 ? 'Men (summed over ' . $months . ' months)' : 'Men';
        $what = $this->withOffice ? 'clients in every field office' : 'clients';

        $out = [
            ['Field office details — ' . $this->office],
            ['Receipts dated ' . $this->report->label() . ($this->report->hasInvoiceFilter() ? ' that paid ' . $this->report->invoiceFilterLabel() : '')],
            ['Invoices for ' . $this->report->invoiceMonthsLabel() . ' · paid / outstanding balances as at ' . now()->format('d M Y')],
            [$this->filter
                ? 'Showing: ' . ReceiptReport::FIELD_CLIENT_FILTERS[$this->filter] . ' (' . $r->count() . ' of ' . ($this->allClients ?? $r->count()) . ' clients)'
                : 'Showing: all ' . $r->count() . ' ' . $what],
            [''],
            ['Summary', 'Count', 'Amount (GH₵)'],
            ['Receipts (head-office approved)', $r->sum('entries'), round($r->sum('total'), 2)],
            ['Invoices', $r->sum('invoices'), round($r->sum('billed'), 2)],
            ['Paid invoices (count fully paid · amount settled)', $r->sum('paid_cnt'), round($r->sum('paid_amt'), 2)],
            ['Outstanding invoices (' . $r->sum('part_cnt') . ' part paid)', $r->sum('os_cnt'), round($r->sum('os_amt'), 2)],
            [$men, $r->sum('men') + 0, null],
            [''],
            array_keys($this->columns()),
        ];

        $received = (float) $r->sum('total');
        $office = $this->withOffice ? fn ($c) => [$c['office'] ?? ''] : fn ($c) => [];
        foreach ($r as $c) {
            $out[] = array_merge([$c['client']], $office($c), [
                self::STATUS[$c['status'] ?? 'none'] ?? '', $c['entries'], $c['total'], $c['invoices'], $c['men'] + 0, $c['billed'],
                $c['paid_cnt'], $c['paid_amt'], $c['os_cnt'], $c['os_amt'],
                $received > 0 ? $c['total'] / $received : 0,
                implode(', ', array_map(fn ($d) => \Carbon\Carbon::parse($d)->format('d M Y'), $c['paid_on'] ?? [])),
            ]);
        }
        $out[] = array_merge(['Total (' . $r->count() . ' clients)'], $this->withOffice ? [''] : [], [
            '', $r->sum('entries'), round($received, 2), $r->sum('invoices'), $r->sum('men') + 0,
            round($r->sum('billed'), 2), $r->sum('paid_cnt'), round($r->sum('paid_amt'), 2), $r->sum('os_cnt'), round($r->sum('os_amt'), 2), $received > 0 ? 1 : 0, '',
        ]);

        return $out;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $e) {
                $sheet = $e->sheet->getDelegate();
                $columns = $this->columns();
                $lastCol = Coordinate::stringFromColumnIndex(count($columns));
                $head = self::HEAD_ROW;
                $last = $head + $this->rows->count() + 1;
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
                $sheet->getStyle('A4')->getFont()->setItalic(true);
                $sheet->getStyle('A6:C6')->getFont()->setBold(true);
                $sheet->getStyle('C7:C10')->getNumberFormat()->setFormatCode('#,##0.00');
                $sheet->getStyle("A{$head}:{$lastCol}{$head}")->getFont()->setBold(true);
                $sheet->getStyle("A{$head}:{$lastCol}{$head}")->getAlignment()->setWrapText(true);
                $sheet->getStyle("A{$last}:{$lastCol}{$last}")->getFont()->setBold(true);
                $sheet->freezePane('B' . ($head + 1));
                $sheet->setAutoFilter("A{$head}:{$lastCol}" . max($head, $last - 1));
                $i = 0;
                foreach ($columns as [$format, $width]) {
                    $col = Coordinate::stringFromColumnIndex(++$i);
                    if ($format) {
                        $sheet->getStyle($col . ($head + 1) . ':' . $col . $last)->getNumberFormat()->setFormatCode($format);
                    }
                    $sheet->getColumnDimension($col)->setWidth($width);
                }
            },
        ];
    }
}

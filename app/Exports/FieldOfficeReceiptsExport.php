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
    private const HEAD_ROW = 17;
    private const STATUS = ['paid' => 'Fully paid', 'part' => 'Part paid', 'unpaid' => 'Unpaid', 'none' => 'No invoices'];

    /**
     * @param Collection<int, array> $rows ReceiptReport::fieldClientsWithInvoices(.., withDetails: true),
     *                                     possibly filtered (with $withOffice: each row also has 'office')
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

    /**
     * Column heading => [value (row key or closure), number format, width, total (closure or null)].
     * One list, so the header, rows, total row, formats and widths always line up.
     */
    private function columns(): array
    {
        $months = $this->report->invoiceMonthCount();
        $men = $months > 1 ? 'Men (summed over ' . $months . ' months)' : 'Men';
        $r = $this->rows;
        $received = (float) $r->sum('total');
        $money = '#,##0.00';
        $sum = fn ($k) => fn () => round((float) $r->sum($k), 2);

        $modes = [];
        foreach (ReceiptReport::MODES as $mode => [$label]) {
            if ($mode === 'other' && $r->sum('other') <= 0.004) {
                continue; // no "Other" column when nothing was paid that way
            }
            $modes[$label . ' (GH₵)'] = [$mode, $money, 13, $sum($mode)];
        }

        return array_merge(
            ['Client' => ['client', null, 40, null]],
            $this->withOffice ? ['Field office' => ['office', null, 18, null]] : [],
            ['Client type' => [fn ($c) => \App\Support\ClientType::SHORT[($c['client_type'] ?? null) === \App\Support\ClientType::STATE ? \App\Support\ClientType::STATE : \App\Support\ClientType::STANDARD], null, 11, null]],
            [
                'Status' => [fn ($c) => self::STATUS[$c['status'] ?? 'none'] ?? '', null, 12, null],
                'Receipts' => ['entries', null, 10, fn () => $r->sum('entries')],
                'Received (GH₵)' => ['total', $money, 15, fn () => round($received, 2)],
            ],
            $modes,
            [
                'Payment details (MoMo ID · cheque no. · transfer ref., bank → account)' => ['details', null, 60, null],
                'Invoices' => ['invoices', null, 10, fn () => $r->sum('invoices')],
                'Invoice no. (invoice month)' => ['invoice_list', null, 40, null],
                $men => [fn ($c) => $c['men'] + 0, '#,##0.##', 12, fn () => $r->sum('men') + 0],
                'Billed (GH₵)' => ['billed', $money, 15, $sum('billed')],
                'Paid invoices' => ['paid_cnt', null, 11, fn () => $r->sum('paid_cnt')],
                'Paid (GH₵)' => ['paid_amt', $money, 15, $sum('paid_amt')],
                'Outstanding invoices' => ['os_cnt', null, 13, fn () => $r->sum('os_cnt')],
                'Outstanding (GH₵)' => ['os_amt', $money, 16, $sum('os_amt')],
                'Share of received' => [fn ($c) => $received > 0 ? $c['total'] / $received : 0, '0.0%', 11, fn () => $received > 0 ? 1 : 0],
                'Paid on (receipt dates)' => [fn ($c) => implode(', ', array_map(fn ($d) => \Carbon\Carbon::parse($d)->format('d M Y'), $c['paid_on'] ?? [])), null, 40, null],
            ],
        );
    }

    public function array(): array
    {
        $r = $this->rows;
        $months = $this->report->invoiceMonthCount();
        $men = $months > 1 ? 'Men (summed over ' . $months . ' months)' : 'Men';
        $what = $this->withOffice ? 'clients in every field office' : 'clients';
        $columns = $this->columns();
        $state = $r->filter(fn ($c) => ($c['client_type'] ?? null) === \App\Support\ClientType::STATE);
        $std = $r->reject(fn ($c) => ($c['client_type'] ?? null) === \App\Support\ClientType::STATE);
        if ($this->report->clientType) {
            $what = \App\Support\ClientType::LABELS[$this->report->clientType] . ' — ' . $what;
        }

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
            ['   from standard clients', $std->sum('entries'), round($std->sum('total'), 2)],
            ['   from state institutions', $state->sum('entries'), round($state->sum('total'), 2)],
            ['Invoices', $r->sum('invoices'), round($r->sum('billed'), 2)],
            ['Paid invoices (count fully paid · amount settled)', $r->sum('paid_cnt'), round($r->sum('paid_amt'), 2)],
            ['Outstanding invoices (' . $r->sum('part_cnt') . ' part paid)', $r->sum('os_cnt'), round($r->sum('os_amt'), 2)],
            ['   owed by standard clients', $std->sum('os_cnt'), round($std->sum('os_amt'), 2)],
            ['   owed by state institutions', $state->sum('os_cnt'), round($state->sum('os_amt'), 2)],
            [$men, $r->sum('men') + 0, null],
            [''],
            array_keys($columns),
        ];

        foreach ($r as $c) {
            $out[] = array_map(fn ($col) => is_callable($col[0]) ? $col[0]($c) : ($c[$col[0]] ?? ''), array_values($columns));
        }
        $total = [];
        foreach (array_values($columns) as $i => $col) {
            $total[] = $i === 0 ? 'Total (' . $r->count() . ' clients)' : ($col[3] ? ($col[3])() : '');
        }
        $out[] = $total;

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
                $sheet->getStyle('C7:C14')->getNumberFormat()->setFormatCode('#,##0.00');
                $sheet->getStyle('A8:C9')->getFont()->setItalic(true);
                $sheet->getStyle('A13:C14')->getFont()->setItalic(true);
                $sheet->getStyle("A{$head}:{$lastCol}{$head}")->getFont()->setBold(true);
                $sheet->getStyle("A{$head}:{$lastCol}{$head}")->getAlignment()->setWrapText(true);
                $sheet->getStyle("A{$last}:{$lastCol}{$last}")->getFont()->setBold(true);
                $sheet->freezePane('B' . ($head + 1));
                $sheet->setAutoFilter("A{$head}:{$lastCol}" . max($head, $last - 1));
                $i = 0;
                foreach ($columns as [, $format, $width]) {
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

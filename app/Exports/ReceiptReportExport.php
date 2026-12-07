<?php

namespace App\Exports;

use App\Exports\Sheets\TableSheet;
use App\Models\Field;
use App\Support\ReceiptReport;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * The whole receipts report as one workbook, for exactly what the page shows (same
 * window, invoice-month filter and office scope): Summary, By field office, By invoice
 * month, Receipt × invoice month (when the page shows it), Receipts (one row per
 * receipt, every office in scope), Top clients, Top collectors.
 */
class ReceiptReportExport implements WithMultipleSheets
{
    public function __construct(private ReceiptReport $report)
    {
    }

    public function sheets(): array
    {
        $intro = $this->intro();

        return array_values(array_filter([
            $this->summary($intro),
            $this->byField($intro),
            $this->byInvoiceMonth($intro),
            $this->matrix($intro),
            self::receiptsSheet($this->report->receiptRows(), 'Receipts', array_merge($intro, ['One row per receipt. A receipt that paid several invoices lists them all.'])),
            $this->top('Top clients', 'Client', $this->report->topClients(), $intro),
            $this->top('Top collectors', 'Collector', $this->report->topCollectors(), $intro),
        ]));
    }

    /** Title lines shared by every sheet. */
    private function intro(): array
    {
        $r = $this->report;
        $offices = $r->fieldIds === null
            ? 'All field offices'
            : (Field::whereIn('id', $r->fieldIds ?: [0])->orderBy('name')->pluck('name')->implode(', ') ?: 'No field office');

        return [
            'Receipts report — ' . $r->label(),
            'Receipts dated ' . $r->label() . ($r->hasInvoiceFilter() ? ' that paid ' . $r->invoiceFilterLabel() : '') . ' · ' . $offices,
            'Head-office approved receipts only · downloaded ' . now()->format('d M Y H:i'),
        ];
    }

    private function summary(array $intro): TableSheet
    {
        $t = $this->report->totals();
        $previous = $this->report->shifted(1);
        $p = $previous->totals();
        $pending = $this->report->awaitingApproval();
        $change = fn ($a, $b) => $b > 0.004 ? ($a - $b) / $b : null;

        $modes = array_keys(ReceiptReport::MODES);
        $rows = [];
        foreach ([
            'Receipts' => 'cnt',
            'Money received (GH₵)' => 'received',
            '  Cash' => 'cash',
            '  MoMo' => 'momo',
            '  Cheque' => 'cheque',
            '  Transfer' => 'transfer',
            '  Other' => 'other',
            'Withholding tax (GH₵)' => 'wht',
            '7% VAT withheld (GH₵)' => 'vat',
            'Deductions (GH₵)' => 'deductions',
            'Cleared off invoices (GH₵)' => 'settled',
            'Clients who paid' => 'clients',
            'Average receipt (GH₵)' => 'avg',
            'Full payments' => 'full_cnt',
            'Part payments' => 'part_cnt',
        ] as $label => $key) {
            // Share of money received: payment modes only.
            $share = in_array($key, $modes, true) && $t->received > 0 ? $t->{$key} / $t->received : null;
            $rows[] = [$label, round($t->{$key}, 2), round($p->{$key}, 2), $change($t->{$key}, $p->{$key}), $share];
        }
        $rows[] = ['Awaiting head-office approval (not counted above)', $pending->cnt . ' receipts', round($pending->received, 2), null, null];

        return new TableSheet('Summary', $intro,
            ['', 'This period', 'Previous period (' . $previous->label() . ')', 'Change', 'Share of received'],
            $rows, null,
            [2 => TableSheet::MONEY, 3 => TableSheet::MONEY, 4 => TableSheet::PCT, 5 => TableSheet::PCT],
            [1 => 44, 2 => 18, 3 => 26, 4 => 11, 5 => 12]);
    }

    private function byField(array $intro): TableSheet
    {
        $rows = $this->report->byFieldWithInvoices();
        $received = (float) $rows->sum('total');
        $out = $rows->map(fn ($r) => [
            $r->field_name, $r->cnt, round($r->total, 2), $received > 0 ? $r->total / $received : 0,
            $r->invoices, $r->men + 0, $r->billed, $r->paid_cnt, $r->paid_amt, $r->os_cnt, $r->os_amt,
        ])->all();

        return new TableSheet('By field office', array_merge($intro, ['Invoices for ' . $this->report->invoiceMonthsLabel() . ' · paid / outstanding as at ' . now()->format('d M Y')]),
            ['Field office', 'Receipts', 'Received (GH₵)', 'Share', 'Invoices', 'Men', 'Billed (GH₵)', 'Paid invoices', 'Paid (GH₵)', 'Outstanding invoices', 'Outstanding (GH₵)'],
            $out,
            ['Total', $rows->sum('cnt'), round($received, 2), $received > 0 ? 1 : 0, $rows->sum('invoices'), $rows->sum('men') + 0,
                round($rows->sum('billed'), 2), $rows->sum('paid_cnt'), round($rows->sum('paid_amt'), 2), $rows->sum('os_cnt'), round($rows->sum('os_amt'), 2)],
            [3 => TableSheet::MONEY, 4 => TableSheet::PCT, 6 => '#,##0.##', 7 => TableSheet::MONEY, 9 => TableSheet::MONEY, 11 => TableSheet::MONEY],
            [1 => 28, 2 => 10, 3 => 16, 4 => 9, 5 => 10, 6 => 10, 7 => 16, 8 => 11, 9 => 16, 10 => 13, 11 => 16]);
    }

    private function byInvoiceMonth(array $intro): TableSheet
    {
        $months = $this->report->byInvoiceMonth();
        $timing = ReceiptReport::TIMING;
        $head = array_merge(['Invoice month', 'Receipts', 'Clients', 'Invoices', 'Received (GH₵)'], array_map(fn ($t) => $t[0] . ' (GH₵)', array_values($timing)));

        $rows = [];
        foreach ($months as $m) {
            $rows[] = array_merge([$m['label'], $m['cnt'], $m['clients'], $m['invoices'], round($m['total'], 2)],
                array_map(fn ($k) => round($m['timing'][$k] ?? 0, 2), array_keys($timing)));
        }
        $total = array_merge(['Total', array_sum(array_column($months, 'cnt')), null, null, round(array_sum(array_column($months, 'total')), 2)],
            array_map(fn ($k) => round(array_sum(array_map(fn ($m) => $m['timing'][$k] ?? 0, $months)), 2), array_keys($timing)));

        $formats = [5 => TableSheet::MONEY];
        $widths = [1 => 20, 2 => 10, 3 => 10, 4 => 10, 5 => 16];
        foreach (array_keys(array_values($timing)) as $i) {
            $formats[6 + $i] = TableSheet::MONEY;
            $widths[6 + $i] = 16;
        }

        return new TableSheet('By invoice month', array_merge($intro, ['Which invoice months the receipts paid, and how long after the invoice month they were paid.']),
            $head, $rows, $total, $formats, $widths);
    }

    private function matrix(array $intro): ?TableSheet
    {
        $m = $this->report->matrix();
        if (! $m) {
            return null;
        }
        $head = array_merge(['Receipt month'], array_column($m['cols'], 'label'), ['Total']);
        $rows = array_map(fn ($r) => array_merge([$r['label']], array_values($r['cells']), [$r['total']]), $m['rows']);
        $formats = [];
        $widths = [1 => 16];
        for ($i = 2; $i <= count($head); $i++) {
            $formats[$i] = TableSheet::MONEY;
            $widths[$i] = 14;
        }
        $total = ['Total'];
        foreach ($m['cols'] as $c) {
            $total[] = round(array_sum(array_map(fn ($r) => $r['cells'][$c['key']], $m['rows'])), 2);
        }
        $total[] = round(array_sum(array_column($m['rows'], 'total')), 2);

        return new TableSheet('Receipt x invoice month', array_merge($intro, ['Money received (GH₵): rows are the month received, columns the invoice month paid.']),
            $head, $rows, $total, $formats, $widths);
    }

    private function top(string $title, string $col, $rows, array $intro): TableSheet
    {
        $received = (float) $this->report->totals()->received;
        $out = collect($rows)->map(fn ($r) => [
            $col === 'Client' ? ($r->business_name ?: $r->name) : $r->name,
            (int) $r->cnt, round((float) $r->total, 2), $received > 0 ? $r->total / $received : 0,
        ])->all();

        return new TableSheet($title, $intro, [$col, 'Receipts', 'Received (GH₵)', 'Share of all received'], $out, null,
            [3 => TableSheet::MONEY, 4 => TableSheet::PCT], [1 => 40, 2 => 10, 3 => 16, 4 => 12]);
    }

    /**
     * Receipt-by-receipt sheet (the workbook's "Receipts" sheet, and the field-office
     * Receipts tab download).
     *
     * @param iterable<array> $rows ReceiptReport::receiptRows()
     */
    public static function receiptsSheet(iterable $rows, string $title, array $intro): TableSheet
    {
        $rows = collect($rows);
        $out = $rows->map(fn ($r) => [
            $r['date'] ? ExcelDate::stringToExcel($r['date']) : null,
            $r['no'], $r['office'], $r['client'], $r['invoices'], $r['status'],
            $r['cash'], $r['momo'], $r['cheque'], $r['cheque_bank'], $r['cheque_ref'],
            $r['transfer'], $r['transfer_bank'], $r['transfer_ref'], $r['other'],
            $r['received'], $r['wht'], $r['vat'], $r['deductions'], $r['collector'],
        ])->all();
        $sum = fn ($k) => round((float) $rows->sum($k), 2);

        return new TableSheet($title, $intro,
            ['Receipt date', 'Receipt no.', 'Field office', 'Client', 'Invoices paid', 'Full / part',
                'Cash (GH₵)', 'MoMo (GH₵)', 'Cheque (GH₵)', 'Cheque bank', 'Cheque ref.', 'Transfer (GH₵)', 'Transfer bank', 'Transfer ref.', 'Other (GH₵)',
                'Received (GH₵)', 'WHT (GH₵)', '7% VAT (GH₵)', 'Deductions (GH₵)', 'Collector'],
            $out,
            ['Total (' . $rows->count() . ' receipts)', null, null, null, null, null,
                $sum('cash'), $sum('momo'), $sum('cheque'), null, null, $sum('transfer'), null, null, $sum('other'),
                $sum('received'), $sum('wht'), $sum('vat'), $sum('deductions'), null],
            [1 => TableSheet::DATE, 7 => TableSheet::MONEY, 8 => TableSheet::MONEY, 9 => TableSheet::MONEY, 12 => TableSheet::MONEY,
                15 => TableSheet::MONEY, 16 => TableSheet::MONEY, 17 => TableSheet::MONEY, 18 => TableSheet::MONEY, 19 => TableSheet::MONEY],
            [1 => 13, 2 => 13, 3 => 16, 4 => 34, 5 => 30, 6 => 9, 7 => 13, 8 => 13, 9 => 13, 10 => 16, 11 => 14, 12 => 13, 13 => 16, 14 => 16,
                15 => 12, 16 => 14, 17 => 12, 18 => 12, 19 => 13, 20 => 20]);
    }
}

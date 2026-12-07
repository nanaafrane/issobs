<?php

namespace App\Exports;

use App\Exports\Sheets\TableSheet;
use App\Support\ReceiptReport;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * The receipts report's Excel download: the Field Office Details sheet for every field
 * office (same window, invoice-month filter and office scope as the page).
 *
 *   All field offices   the drill-down's client table for every office together, with a
 *                       Field office column and one summary for all of them
 *   <each office>       exactly the drill-down's own Excel (FieldOfficeReceiptsExport)
 *   All receipts        one row per receipt, every payment mode with its details
 *   Cash, MoMo, Cheque, Transfer (and Other when used)
 *                       the receipts paid that way, with that mode's details
 */
class ReceiptReportExport implements WithMultipleSheets
{
    private array $titles = [];

    public function __construct(private ReceiptReport $report)
    {
    }

    public function sheets(): array
    {
        $offices = $this->report->byFieldWithInvoices();
        $perOffice = [];
        $all = collect();
        foreach ($offices as $o) {
            $fieldId = $o->field_id !== null ? (int) $o->field_id : null;
            $clients = $this->report->fieldClientsWithInvoices($fieldId, true);
            $perOffice[] = new FieldOfficeReceiptsExport($clients, $this->report, $o->field_name, null, null, false, $this->title($o->field_name));
            $all = $all->concat($clients->map(fn ($c) => $c + ['office' => $o->field_name]));
        }

        $sheets = [new FieldOfficeReceiptsExport($all, $this->report, 'All field offices', null, null, true, $this->title('All field offices'))];
        array_push($sheets, ...$perOffice);

        $receipts = $this->report->receiptRows();
        $intro = $this->intro();
        $sheets[] = self::receiptsSheet($receipts, $this->title('All receipts'),
            array_merge(['All receipts — every field office'], $intro, ['One row per receipt, with the details of each payment mode it used.']));
        foreach (ReceiptReport::MODES as $mode => [$label]) {
            $paid = $receipts->filter(fn ($r) => in_array($mode, $r['modes'], true));
            if ($mode === 'other' && $paid->isEmpty()) {
                continue;
            }
            $sheets[] = self::modeSheet($paid, $mode, $this->title($label), array_merge([$label . ' receipts — every field office'], $intro));
        }

        return $sheets;
    }

    /** Sheet titles must be unique (and at most 31 characters). */
    private function title(string $name): string
    {
        $base = mb_substr(trim(preg_replace('/[\\\\\/?*\[\]:]+/', ' ', $name)), 0, 28) ?: 'Sheet';
        $title = $base;
        for ($n = 2; in_array(mb_strtolower($title), $this->titles, true); $n++) {
            $title = $base . ' ' . $n;
        }
        $this->titles[] = mb_strtolower($title);

        return $title;
    }

    private function intro(): array
    {
        $r = $this->report;

        return [
            'Receipts dated ' . $r->label() . ($r->hasInvoiceFilter() ? ' that paid ' . $r->invoiceFilterLabel() : '')
                . ($r->clientType ? ' · ' . \App\Support\ClientType::LABELS[$r->clientType] . ' only' : '')
                . ' · head-office approved · downloaded ' . now()->format('d M Y H:i'),
        ];
    }

    /**
     * Columns shared by the receipt sheets: heading => [receiptRows key or closure, format, width, totalled].
     */
    private static function leadColumns(): array
    {
        return [
            'Receipt date' => [fn ($r) => $r['date'] ? ExcelDate::stringToExcel($r['date']) : null, TableSheet::DATE, 13, false],
            'Receipt no.' => ['no', null, 13, false],
            'Field office' => ['office', null, 16, false],
            'Client' => ['client', null, 32, false],
            'Client type' => [fn ($r) => \App\Support\ClientType::SHORT[($r['client_type'] ?? null) === \App\Support\ClientType::STATE ? \App\Support\ClientType::STATE : \App\Support\ClientType::STANDARD], null, 11, false],
            'Payer' => ['payer', null, 22, false],
            'Invoices paid' => ['invoice_nos', null, 22, false],
            'Invoice month' => ['invoice_months', null, 14, false],
        ];
    }

    private static function tailColumns(): array
    {
        return [
            'Collector' => ['collector', null, 20, false],
        ];
    }

    /** Builds a TableSheet from receipt rows and a column spec (with a total row). */
    private static function sheet(iterable $rows, array $columns, string $title, array $intro): TableSheet
    {
        $rows = collect($rows)->values();
        $value = fn ($spec, $r) => is_callable($spec) ? $spec($r) : ($r[$spec] ?? null);

        $out = $rows->map(fn ($r) => array_map(fn ($c) => $value($c[0], $r), array_values($columns)))->all();

        // Standard / state subtotals (when the sheet has both).
        $subtotals = [];
        $byType = $rows->groupBy(fn ($r) => ($r['client_type'] ?? null) === \App\Support\ClientType::STATE ? \App\Support\ClientType::STATE : \App\Support\ClientType::STANDARD);
        if ($byType->count() > 1) {
            foreach ([\App\Support\ClientType::STANDARD, \App\Support\ClientType::STATE] as $type) {
                $these = $byType[$type];
                $line = [];
                $j = 0;
                foreach ($columns as [$key, , , $totalled]) {
                    $j++;
                    $line[] = $j === 1 ? \App\Support\ClientType::LABELS[$type] . ' (' . $these->count() . ')'
                        : ($totalled ? round((float) $these->sum(fn ($r) => (float) $value($key, $r)), 2) : null);
                }
                $subtotals[] = $line;
            }
        }
        $total = [];
        $formats = [];
        $widths = [];
        $i = 0;
        foreach ($columns as [$key, $format, $width, $totalled]) {
            $i++;
            $total[] = $i === 1 ? 'Total (' . $rows->count() . ' ' . ($rows->count() === 1 ? 'receipt' : 'receipts') . ')'
                : ($totalled ? round((float) $rows->sum(fn ($r) => (float) $value($key, $r)), 2) : null);
            if ($format) {
                $formats[$i] = $format;
            }
            $widths[$i] = $width;
        }

        return new TableSheet($title, $intro, array_keys($columns), $out, $total, $formats, $widths, $subtotals);
    }

    /**
     * Every receipt with all its payment details (the workbook's "All receipts" sheet, and
     * the field-office Receipts tab download for all modes).
     *
     * @param iterable<array> $rows ReceiptReport::receiptRows()
     */
    public static function receiptsSheet(iterable $rows, string $title, array $intro): TableSheet
    {
        $m = TableSheet::MONEY;
        $columns = self::leadColumns() + [
            'Full / part' => ['status', null, 9, false],
            'Cash (GH₵)' => ['cash', $m, 13, true],
            'MoMo (GH₵)' => ['momo', $m, 13, true],
            'MoMo transaction ID' => ['momo_ref', null, 18, false],
            'Into wallet' => ['momo_into', null, 16, false],
            'Cheque (GH₵)' => ['cheque', $m, 13, true],
            "Client's bank" => ['cheque_bank', null, 16, false],
            'Cheque no.' => ['cheque_ref', null, 14, false],
            'Banked into' => ['cheque_into', null, 16, false],
            'Transfer (GH₵)' => ['transfer', $m, 13, true],
            'From bank' => ['transfer_bank', null, 16, false],
            'Transfer reference' => ['transfer_ref', null, 18, false],
            'Into account' => ['transfer_into', null, 16, false],
            'Other (GH₵)' => ['other', $m, 12, true],
            'Received (GH₵)' => ['received', $m, 14, true],
            'WHT (GH₵)' => ['wht', $m, 12, true],
            '7% VAT (GH₵)' => ['vat', $m, 12, true],
            'Deductions (GH₵)' => ['deductions', $m, 13, true],
        ] + self::tailColumns();

        return self::sheet($rows, $columns, $title, $intro);
    }

    /**
     * The receipts paid by one mode: the amount paid that way, that mode's details
     * (ReceiptReport::MODE_DETAILS) and the whole receipt.
     *
     * @param iterable<array> $rows ReceiptReport::receiptRows(), already those paid this way
     */
    public static function modeSheet(iterable $rows, string $mode, string $title, array $intro): TableSheet
    {
        $label = ReceiptReport::MODES[$mode][0];
        $details = [];
        foreach (ReceiptReport::MODE_DETAILS[$mode] ?? [] as $key => $heading) {
            $details[$heading] = [$key, null, 18, false];
        }
        $columns = self::leadColumns()
            + [$label . ' (GH₵)' => [$mode, TableSheet::MONEY, 14, true]]
            + $details
            + ['Whole receipt (GH₵)' => ['received', TableSheet::MONEY, 15, true]]
            + self::tailColumns();

        return self::sheet($rows, $columns, $title, $intro);
    }
}

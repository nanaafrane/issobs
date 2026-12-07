<?php

namespace App\Exports;

use App\Support\OutstandingInvoices;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

/** The outstanding-invoices list as a sheet: a title block, one row per invoice, a total row. */
class OutstandingInvoicesExport implements FromArray, WithTitle, WithEvents, WithColumnFormatting
{
    private const HEAD_ROW = 4;

    private int $subtotals = 0;

    public function __construct(private Collection $rows, private OutstandingInvoices $book, private string $scope, private ?string $status)
    {
    }

    public function title(): string
    {
        return 'Outstanding invoices';
    }

    public function array(): array
    {
        $what = $this->status ? OutstandingInvoices::STATUSES[$this->status] : 'Unpaid and part paid';
        $out = [
            ['Outstanding invoices — ' . $this->book->monthsLabel()],
            [$what . ' · ' . $this->scope . ($this->book->clientType ? ' · ' . \App\Support\ClientType::LABELS[$this->book->clientType] . ' only' : '') . ' · balances as at ' . now()->format('d M Y')],
            [''],   // a blank row (an empty array would be dropped)
            ['Invoice', 'Invoice month', 'Client', 'Client type', 'Office', 'Due date', 'Days overdue', 'Status', 'Invoice total', 'Paid', 'Outstanding'],
        ];
        foreach ($this->rows as $r) {
            $out[] = [
                invoice_prefix() . $r->id,
                $r->invoice_month?->format('M Y'),
                $r->client,
                \App\Support\ClientType::SHORT[\App\Support\ClientType::of($r)],
                $r->office,
                $r->due?->format('d/m/Y'),
                $r->days_overdue ?: null,
                OutstandingInvoices::STATUSES[$r->state],
                $r->total,
                $r->paid,
                $r->owed,
            ];
        }
        // Standard / state subtotals, then the total.
        $this->subtotals = 0;
        if (! $this->book->clientType) {
            foreach ([\App\Support\ClientType::STANDARD, \App\Support\ClientType::STATE] as $type) {
                $these = $this->rows->filter(fn ($r) => \App\Support\ClientType::of($r) === $type);
                $out[] = [\App\Support\ClientType::LABELS[$type], null, $these->count() . ' invoices', null, null, null, null, null,
                    round($these->sum('total'), 2), round($these->sum('paid'), 2), round($these->sum('owed'), 2)];
                $this->subtotals++;
            }
        }
        $out[] = ['Total', null, $this->rows->count() . ' invoices', null, null, null, null, null,
            round($this->rows->sum('total'), 2), round($this->rows->sum('paid'), 2), round($this->rows->sum('owed'), 2)];

        return $out;
    }

    public function columnFormats(): array
    {
        return ['I' => '#,##0.00', 'J' => '#,##0.00', 'K' => '#,##0.00', 'G' => '0'];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $e) {
                $sheet = $e->sheet->getDelegate();
                $first = self::HEAD_ROW + $this->rows->count() + 1;
                $last = $first + $this->subtotals;
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
                $sheet->getStyle('A' . self::HEAD_ROW . ':K' . self::HEAD_ROW)->getFont()->setBold(true);
                $sheet->getStyle('A' . $first . ':K' . $last)->getFont()->setBold(true);
                $sheet->freezePane('A' . (self::HEAD_ROW + 1));
                $sheet->setAutoFilter('A' . self::HEAD_ROW . ':K' . max(self::HEAD_ROW, $first - 1));
                foreach (['A' => 12, 'B' => 13, 'C' => 36, 'D' => 11, 'E' => 16, 'F' => 12, 'G' => 13, 'H' => 11, 'I' => 15, 'J' => 15, 'K' => 15] as $col => $w) {
                    $sheet->getColumnDimension($col)->setWidth($w);
                }
            },
        ];
    }
}

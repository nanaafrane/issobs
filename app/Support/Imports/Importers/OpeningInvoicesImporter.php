<?php

namespace App\Support\Imports\Importers;

use App\Models\DataImport;
use App\Models\Invoice;
use App\Models\Receipt;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Receipts\ClientLedger;
use App\Support\Company;
use App\Support\Imports\AfterImport;
use App\Support\Imports\FindsClients;
use App\Support\Imports\HasControlTotal;
use App\Support\Imports\Sheets\Column;
use App\Support\Imports\SpreadsheetImporter;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Every invoice still unpaid or part paid in the old system at the cut-over date, one row
 * each (or one "B/F" balance per client when the old system cannot list invoices).
 *
 * Each becomes an ISSOBS invoice (origin = opening) whose total is what is still owed, so
 * receipts, ageing, statements and aged receivables treat it like any other invoice. The
 * old number, original amount, what was paid and the tax already withheld are kept for the
 * record; the tax still to be withheld pre-fills the receipt.
 */
class OpeningInvoicesImporter extends SpreadsheetImporter implements \App\Support\Imports\OpeningBalance, HasControlTotal, AfterImport
{
    use FindsClients;

    /** invoices.total holds up to this (decimal(8,2)). */
    public const MAX_AMOUNT = 999999.99;

    /** @var array<int, true> clients whose statement must be rebuilt after the import */
    private array $touched = [];

    public function type(): string
    {
        return 'opening_invoices';
    }

    public function noun(): array
    {
        return ['open invoice', 'open invoices'];
    }

    public function label(): string
    {
        return 'Open invoices';
    }

    public function description(): string
    {
        return 'Every invoice still unpaid or part paid at the cut-over date, with what is still owed.';
    }

    public function sheetName(): string
    {
        return 'Open invoices';
    }

    public function maxRows(): int
    {
        return 3000;
    }

    public function existingCount(): int
    {
        return Invoice::where('origin', Invoice::OPENING)->count();
    }

    public function dependsOn(): array
    {
        return ['clients' => 'Each invoice belongs to a client.'];
    }

    public function columns(): array
    {
        return [
            new Column('code', 'Client code', false, 'text', 14, 'The client code from the Clients import. Either this or the client name is needed; the code is safer.', 'ECO-014'),
            new Column('client', 'Client', false, 'list:Clients', 30, 'The client as listed, e.g. "Ecobank (Spintex)".', 'Ecobank (Spintex)'),
            new Column('legacy_number', 'Old invoice number', true, 'text', 16,
                'The invoice number in the old system. Use B/F for a single balance brought forward when the old system cannot list invoices.', 'INV-0453'),
            new Column('invoice_month', 'Invoice month', true, 'text', 12, 'The month billed, e.g. Aug 2026 or 08/2026. Drives ageing and the statement date.', 'Aug 2026'),
            new Column('due_date', 'Due date', false, 'date', 12, 'Blank = the last day of the invoice month.', '15/09/2026'),
            new Column('original_total', 'Original total (GH₵)', true, 'money', 15, 'The invoice as first raised, VAT included.', '12,500.00'),
            new Column('owed', 'Still owed (GH₵)', true, 'money', 15, 'What the client still owes on it at the cut-over date. Becomes the ISSOBS invoice total.', '4,500.00'),
            new Column('wht_before', 'WHT already withheld (GH₵)', false, 'money', 15, 'Withholding tax the client deducted on earlier part payments.', '600.00'),
            new Column('wht_certificate', 'WHT certificate no.', false, 'text', 16, 'The certificate for that WHT. Blank = still to collect (listed on WHT before go-live).', 'WHT/2026/0187'),
            new Column('vat7_before', '7% VAT already withheld (GH₵)', false, 'money', 15, 'For state institutions: 7% VAT already withheld.', ''),
            new Column('wht_expected', 'WHT still to be withheld (GH₵)', false, 'money', 15, 'Pre-fills WHT when the client pays. Blank = 0 (the cashier types it).', '337.50'),
            new Column('vat7_expected', '7% VAT still to be withheld (GH₵)', false, 'money', 15, 'Pre-fills 7% VAT when the client pays.', ''),
            new Column('guards', 'Guards billed', false, 'number', 10, 'Guards on the invoice, for the guard-count reports of that month.', '10'),
            new Column('note', 'Note', false, 'text', 28, 'Shown on the invoice, e.g. "Disputed: 2 guards absent".', ''),
        ];
    }

    protected function lists(\App\Models\User $user): array
    {
        return ['Clients' => $this->clientList()];
    }

    protected function rules(): array
    {
        return [
            ['-  One row per invoice that is still open. Fully paid invoices are not brought over.', null],
            ['-  Original total = still owed + paid before go-live + WHT and 7% VAT already withheld. Paid before go-live is worked out from that.', null],
            ['-  Old invoice numbers must not repeat (except B/F) or already be in ISSOBS. Invoice months cannot be after the cut-over date.', null],
            ['-  On the upload page, type the receivables total from the old system\'s aged-debtors report: the preview shows whether the file adds up to it.', null],
        ];
    }

    public function previewKeys(): array
    {
        return ['code', 'client', 'legacy_number', 'invoice_month', 'original_total', 'owed', 'wht_expected'];
    }

    public function controlLabel(): string
    {
        return 'Total still owed';
    }

    public function amountOf(array $result): float
    {
        return (float) ($result['data']['total'] ?? 0);
    }

    protected function checkRows(array $rows, User $user): array
    {
        $cutover = Company::get('cutover_date');
        $lastMonth = Carbon::parse($cutover ?: now())->startOfMonth()->toDateString();
        $existing = Invoice::whereNotNull('legacy_number')->where('legacy_number', '!=', 'B/F')
            ->pluck('legacy_number')->mapWithKeys(fn ($n) => [mb_strtolower($n) => true])->all();
        $credit = Receipt::where('unapplied_amount', '>', 0)->groupBy('client_id')->selectRaw('client_id, SUM(unapplied_amount) as c')->pluck('c', 'client_id')->all();
        $seen = [];
        $results = [];

        foreach ($rows as $row => $v) {
            $e = [];
            $w = [];

            [$clientId, $problem] = $this->findClient($v['code'], $v['client']);
            if ($problem) {
                $e[] = $problem;
            } elseif (($credit[$clientId] ?? 0) > 0) {
                $w[] = 'This client has GH₵' . number_format($credit[$clientId], 2) . ' unused credit in ISSOBS: use Apply credit on that receipt to pay this invoice.';
            }

            $legacy = $v['legacy_number'];
            $isBf = $legacy !== null && in_array(mb_strtolower(str_replace(' ', '', $legacy)), ['b/f', 'bf', 'b.f', 'b/fwd'], true);
            if ($isBf) {
                $legacy = 'B/F';
            }
            if ($legacy === null) {
                $e[] = 'Old invoice number is required (B/F for a balance brought forward).';
            } elseif (mb_strlen($legacy) > 60) {
                $e[] = 'Old invoice number is longer than 60 characters.';
            } elseif (! $isBf) {
                $k = mb_strtolower($legacy);
                if (isset($existing[$k])) {
                    $e[] = "Old invoice $legacy is already in ISSOBS.";
                } elseif (isset($seen[$k])) {
                    $e[] = "Old invoice $legacy is also on row {$seen[$k]}.";
                }
                $seen[$k] ??= $row;
            }

            $month = self::month($v['invoice_month']);
            if ($v['invoice_month'] === null) {
                $e[] = 'Invoice month is required.';
            } elseif ($month === false) {
                $e[] = "Invoice month \"{$v['invoice_month']}\" is not a month (e.g. Aug 2026).";
            } elseif ($month > $lastMonth) {
                $e[] = 'The invoice month is after the cut-over date' . ($cutover ? ' (' . Carbon::parse($cutover)->format('j M Y') . ')' : '') . ': raise it in ISSOBS instead.';
            }

            $due = self::date($v['due_date']);
            if ($due === false) {
                $e[] = "Due date \"{$v['due_date']}\" is not a date.";
            }

            $amounts = [];
            foreach (['original_total' => 'Original total', 'owed' => 'Still owed', 'wht_before' => 'WHT already withheld', 'vat7_before' => '7% VAT already withheld',
                'wht_expected' => 'WHT still to be withheld', 'vat7_expected' => '7% VAT still to be withheld'] as $key => $label) {
                $amount = self::money($v[$key]);
                if ($amount === false) {
                    $e[] = "$label \"{$v[$key]}\" is not an amount.";
                    $amount = null;
                } elseif ($amount !== null && $amount < 0) {
                    $e[] = "$label cannot be negative.";
                }
                $amounts[$key] = $amount;
            }
            $original = $amounts['original_total'];
            $owed = $amounts['owed'];
            if ($v['original_total'] === null) {
                $e[] = 'Original total is required.';
            }
            if ($v['owed'] === null) {
                $e[] = 'Still owed is required.';
            } elseif ($owed !== null && $owed <= 0) {
                $e[] = 'Still owed must be more than 0: fully paid invoices are not brought over.';
            } elseif ($owed !== null && $owed > self::MAX_AMOUNT) {
                $e[] = 'Still owed is more than GH₵999,999.99, the most one invoice can hold: split it into two rows.';
            }

            $paidBefore = null;
            if ($original !== null && $owed !== null) {
                $taxBefore = (float) $amounts['wht_before'] + (float) $amounts['vat7_before'];
                $paidBefore = round($original - $owed - $taxBefore, 2);
                if ($paidBefore < -0.005) {
                    $e[] = 'Still owed plus tax already withheld (GH₵' . number_format($owed + $taxBefore, 2) . ') is more than the original total (GH₵' . number_format($original, 2) . ').';
                }
                $paidBefore = max(0, $paidBefore);
            }
            $taxToCome = (float) $amounts['wht_expected'] + (float) $amounts['vat7_expected'];
            if ($owed !== null && $taxToCome - $owed > 0.005) {
                $e[] = 'Tax still to be withheld (GH₵' . number_format($taxToCome, 2) . ') is more than what is still owed.';
            }
            if ($v['wht_certificate'] !== null && ! ($amounts['wht_before'] > 0)) {
                $w[] = 'A WHT certificate number without WHT already withheld is ignored.';
            }
            if ($v['wht_certificate'] !== null && mb_strlen($v['wht_certificate']) > 60) {
                $e[] = 'WHT certificate no. is longer than 60 characters.';
            }
            $guards = self::whole($v['guards']);
            if ($guards === false || ($guards !== null && $guards > 10000)) {
                $e[] = 'Guards billed must be a whole number.';
                $guards = null;
            }

            $results[$row] = [
                'row' => $row, 'errors' => $e, 'warnings' => $w,
                'client_id' => $clientId,
                'display' => ['client' => $clientId ? $this->clientLabelOf($clientId) : null],
                'guards' => $guards,
                'data' => [
                    'legacy_number' => $legacy,
                    'invoice_month' => is_string($month) ? $month : null,
                    'due_date' => is_string($due) ? $due : (is_string($month) ? Carbon::parse($month)->endOfMonth()->toDateString() : null),
                    'original_total' => $original,
                    'total' => $owed,
                    'paid_before_golive' => $paidBefore,
                    'wht_before_golive' => $amounts['wht_before'] ?: null,
                    'vat7_before_golive' => $amounts['vat7_before'] ?: null,
                    'wht_certificate_ref' => $amounts['wht_before'] > 0 ? $v['wht_certificate'] : null,
                    'wht_expected' => $amounts['wht_expected'] ?: null,
                    'vat7_expected' => $amounts['vat7_expected'] ?: null,
                    'opening_note' => $v['note'] !== null ? mb_substr($v['note'], 0, 255) : null,
                ],
            ];
        }

        return $results;
    }

    public function save(array $result, User $user, DataImport $import): int
    {
        $d = $result['data'];
        $invoice = new Invoice();
        $invoice->forceFill($d + [
            'client_id' => $result['client_id'],
            'origin' => Invoice::OPENING,
            'import_id' => $import->id,
            'sub_amount' => $d['total'],
            'status' => 'unpaid',
            'balance' => 0,
            'user_id' => $user->id,
        ]);
        $invoice->save();

        $label = 'Balance on ' . ($d['legacy_number'] === 'B/F' ? 'account brought forward' : 'old invoice ' . $d['legacy_number'])
            . ' (' . Carbon::parse($d['invoice_month'])->format('M Y') . ')';
        DB::table('invoice_data')->insert([
            'invoice_id' => $invoice->id,
            'service_name' => 'Opening balance',
            'counts_as_guards' => $result['guards'] !== null,
            'description' => $label . ($d['opening_note'] ? ' - ' . $d['opening_note'] : ''),
            'quantity' => $result['guards'] ?? 1,
            'unit_price' => $result['guards'] ? round($d['total'] / $result['guards'], 2) : $d['total'],
            'amount' => $d['total'],
        ]);

        // The old transactions table is still written for one more release (docs/receipts-and-payments.md).
        Transaction::create(['client_id' => $result['client_id'], 'invoice_id' => $invoice->id, 'invoice_amount' => $d['total'], 'status' => 'unpaid']);

        $this->touched[$result['client_id']] = true;

        return $invoice->id;
    }

    public function afterImport(DataImport $import, User $user): void
    {
        foreach (array_keys($this->touched) as $clientId) {
            app(ClientLedger::class)->sync($clientId, 'Opening invoices imported from the old system');
        }
        $this->touched = [];
    }
}

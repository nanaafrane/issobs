<?php

namespace App\Support\Imports\Importers;

use App\Models\DataImport;
use App\Models\Invoice;
use App\Models\Receipt;
use App\Models\User;
use App\Services\Receipts\ClientLedger;
use App\Services\Receipts\CreditApplier;
use App\Support\Company;
use App\Support\Imports\AfterImport;
use App\Support\Imports\FindsClients;
use App\Support\Imports\HasControlTotal;
use App\Support\Imports\Sheets\Column;
use App\Support\Imports\SpreadsheetImporter;
use Carbon\Carbon;

/**
 * Money clients paid ahead in the old system, one row per client. Each becomes a receipt
 * (origin = opening) holding only credit: no cash, cheque or transfer, so it is not counted
 * as money received, banked or collected in ISSOBS. The credit is used like any other:
 * Apply credit on the receipt, automatically on new invoices, or straight away on the
 * client's open invoices when the upload asks for it.
 */
class ClientCreditImporter extends SpreadsheetImporter implements \App\Support\Imports\OpeningBalance, HasControlTotal, AfterImport
{
    use FindsClients;

    /** @var array<int, true> */
    private array $touched = [];

    public function type(): string
    {
        return 'client_credit';
    }

    public function noun(): array
    {
        return ['client credit', 'client credits'];
    }

    public function label(): string
    {
        return 'Client credit';
    }

    public function description(): string
    {
        return 'Money clients paid ahead in the old system, kept as credit for their invoices.';
    }

    public function sheetName(): string
    {
        return 'Client credit';
    }

    public function maxRows(): int
    {
        return 1000;
    }

    public function existingCount(): int
    {
        return Receipt::where('origin', Receipt::OPENING)->count();
    }

    public function dependsOn(): array
    {
        return ['clients' => 'Credit belongs to a client.', 'opening_invoices' => 'Credit can then be used on the open invoices.'];
    }

    public function columns(): array
    {
        return [
            new Column('code', 'Client code', false, 'text', 14, 'The client code from the Clients import. Either this or the client name is needed.', 'GWC-31'),
            new Column('client', 'Client', false, 'list:Clients', 30, 'The client as listed, e.g. "Ghana Water (Kasoa)".', 'Ghana Water (Kasoa)'),
            new Column('amount', 'Credit (GH₵)', true, 'money', 15, 'What the client has paid ahead and not yet used, at the cut-over date.', '800.00'),
            new Column('date', 'Date received', false, 'date', 13, 'When the money was received. Blank = the cut-over date.', '20/12/2026'),
            new Column('reference', 'Reference', false, 'text', 30, 'Shown on the statement, e.g. the old receipt number.', 'Old receipt R-2291'),
        ];
    }

    protected function lists(User $user): array
    {
        return ['Clients' => $this->clientList()];
    }

    protected function rules(): array
    {
        return [
            ['-  One row per client: put the client\'s total credit on one row.', null],
            ['-  The credit is not money received in ISSOBS: it is not added to any bank, cash or collection.', null],
            ['-  A client whose credit was already brought over cannot get more this way: void that receipt first to replace it.', null],
        ];
    }

    public function options(): array
    {
        return [[
            'name' => 'apply_now',
            'label' => 'Use the credit on each client\'s open invoices now, oldest first',
            'help' => 'Leave unticked to keep it as credit; it can be applied later from the receipt, and is used automatically on new invoices for clients with that switched on.',
        ]];
    }

    public function previewKeys(): array
    {
        return ['code', 'client', 'amount', 'date', 'reference'];
    }

    public function controlLabel(): string
    {
        return 'Total credit';
    }

    public function amountOf(array $result): float
    {
        return (float) ($result['amount'] ?? 0);
    }

    protected function checkRows(array $rows, User $user): array
    {
        $cutover = Company::get('cutover_date') ?: now()->toDateString();
        $already = Receipt::where('origin', Receipt::OPENING)->pluck('id', 'client_id')->all();
        $open = Invoice::whereIn('status', ['unpaid', 'uncompleted'])
            ->leftJoinSub(\Illuminate\Support\Facades\DB::table('receipt_allocations')->selectRaw('invoice_id, SUM(settled) as s')->groupBy('invoice_id'), 'a', 'a.invoice_id', '=', 'invoices.id')
            ->groupBy('invoices.client_id')->selectRaw('invoices.client_id, SUM(invoices.total - COALESCE(a.s, 0)) as owed')
            ->pluck('owed', 'client_id')->all();
        $seen = [];
        $results = [];

        foreach ($rows as $row => $v) {
            $e = [];
            $w = [];

            [$clientId, $problem] = $this->findClient($v['code'], $v['client']);
            if ($problem) {
                $e[] = $problem;
            } elseif (isset($already[$clientId])) {
                $e[] = 'This client\'s credit was already brought over (' . receipt_no($already[$clientId]) . '). Void that receipt first to replace it.';
            } elseif (isset($seen[$clientId])) {
                $e[] = "This client is also on row {$seen[$clientId]}: put the total on one row.";
            }
            if ($clientId) {
                $seen[$clientId] ??= $row;
            }

            $amount = self::money($v['amount']);
            if ($v['amount'] === null) {
                $e[] = 'Credit is required.';
            } elseif ($amount === false) {
                $e[] = "Credit \"{$v['amount']}\" is not an amount.";
            } elseif ($amount <= 0) {
                $e[] = 'Credit must be more than 0.';
            } elseif ($amount > 9999999) {
                $e[] = 'Credit is more than GH₵9,999,999.';
            }

            $date = self::date($v['date']);
            if ($date === false) {
                $e[] = "Date received \"{$v['date']}\" is not a date.";
            } elseif (is_string($date) && $date > now()->toDateString()) {
                $e[] = 'Date received cannot be in the future.';
            }
            if ($v['reference'] !== null && mb_strlen($v['reference']) > 255) {
                $e[] = 'Reference is too long.';
            }

            if ($clientId && ! $e && ($open[$clientId] ?? 0) > 0.004) {
                $w[] = 'The client also owes GH₵' . number_format($open[$clientId], 2) . ' on open invoices.';
            }

            $results[$row] = [
                'row' => $row, 'errors' => $e, 'warnings' => $w,
                'client_id' => $clientId,
                'display' => ['client' => $clientId ? $this->clientLabelOf($clientId) : null],
                'amount' => is_float($amount) ? $amount : 0.0,
                'date' => is_string($date) ? $date : min($cutover, now()->toDateString()),
                'reference' => $v['reference'],
            ];
        }

        return $results;
    }

    public function save(array $result, User $user, DataImport $import): int
    {
        $receipt = new Receipt();
        $receipt->forceFill([
            'client_id' => $result['client_id'],
            'from' => $this->clientLabelOf($result['client_id']),
            'mode' => [],
            'advance_payment' => 'advance',
            'receipt_month' => $result['date'],
            'description' => $result['reference'] ? mb_substr($result['reference'], 0, 255) : null,
            'unapplied_amount' => $result['amount'],
            'opening_amount' => $result['amount'],
            'total' => 0,                  // no money received in ISSOBS
            'origin' => Receipt::OPENING,
            'import_id' => $import->id,
            'status' => 'completed',
            'ho_status' => 'approved',
            'ho_date' => now()->toDateString(),
            'user_id' => $user->id,
        ]);
        $receipt->save();

        if ($import->option('apply_now')) {
            $open = Invoice::where('client_id', $result['client_id'])->whereIn('status', ['unpaid', 'uncompleted'])
                ->orderBy('invoice_month')->orderBy('id')->pluck('id')->all();
            if ($open) {
                app(CreditApplier::class)->apply($receipt, array_fill_keys($open, null));
            }
        }
        $this->touched[$result['client_id']] = true;

        return $receipt->id;
    }

    public function afterImport(DataImport $import, User $user): void
    {
        foreach (array_keys($this->touched) as $clientId) {
            app(ClientLedger::class)->sync($clientId, 'Client credit brought from the old system');
        }
        $this->touched = [];
    }
}

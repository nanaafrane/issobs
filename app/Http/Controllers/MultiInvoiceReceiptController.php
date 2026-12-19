<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Role;
use App\Http\Requests\StoreMultiInvoiceReceiptRequest;
use App\Models\Bank;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Receipt;
use App\Models\User;
use App\Models\Wht;
use App\Services\Receipts\ReceiptRecorder;
use App\Services\Receipts\CreditApplier;
use App\Services\Receipts\ClientLedger;
use App\Services\Receipts\ReceiptSalaries;
use App\Support\SubmissionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * One receipt, many invoices.
 *
 * The cashier picks a client, ticks the invoices the payment covers, enters
 * the money received once (cash / momo / cheque / transfer / other), and the
 * amount is spread over the ticked invoices oldest first (or as typed).
 * Anything left over stays on the receipt as client credit and can be
 * applied to later invoices from the receipt page.
 */
class MultiInvoiceReceiptController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function create(Request $request)
    {
        $clients = $this->scopeToUserFields(Client::query())
            ->whereHas('invoices', fn ($q) => $q->whereIn('status', ['unpaid', 'uncompleted']))
            ->with('field')
            ->orderBy('business_name')
            ->get();

        $client = null;
        $invoices = collect();
        $creditReceipts = collect();

        // Opened from a particular invoice ("Create receipt" on the invoice list): that
        // invoice is ticked and its client chosen. ?invoice= can be one id or several.
        $preselected = array_values(array_filter(array_map('intval', (array) $request->input('invoice', []))));
        $clientId = $request->integer('client_id') ?: ($preselected ? (int) Invoice::whereKey($preselected[0])->value('client_id') : 0);

        if ($clientId) {
            $client = $this->scopeToUserFields(Client::query())->with('field')->findOrFail($clientId);
            $invoices = $this->openInvoices($client->id)->get();
            $creditReceipts = Receipt::where('client_id', $client->id)
                ->where('unapplied_amount', '>', 0)
                ->orderBy('id')
                ->get();
        }

        $mode = DB::table('receipt_mode')->get();
        $banks = Bank::banksOnly()->operating()->orderBy('name')->get();
        $wallets = Bank::where('kind', 'momo')->operating()->orderBy('name')->get();
        $wht_rate = new Wht();
        $assign_staff = $this->assignableStaff();
        [$salaryMonths, $salaryMonth] = ReceiptSalaries::months();
        $salaryPrefill = ['on' => false, 'month' => $salaryMonth];

        return view('sales.receipt_multi_create', compact(
            'clients', 'client', 'invoices', 'creditReceipts', 'mode', 'banks', 'wallets', 'wht_rate', 'assign_staff', 'preselected',
            'salaryMonths', 'salaryPrefill'
        ));
    }

    /**
     * Edit a receipt on the same screen as a new one: the client is fixed, the invoices
     * it pays are ticked with their amounts, its payment details are filled in. Saving
     * goes to ReceiptController@update (ReceiptRecorder::revise).
     */
    public function edit(Receipt $receipt, ReceiptRecorder $recorder)
    {
        if ($receipt->isOpening()) {
            return redirect()->route('receipt.show', ['receipt' => $receipt->id])->with('error', ReceiptController::OPENING_NOT_EDITABLE);
        }
        $client = $this->scopeToUserFields(Client::query())->with('field')->findOrFail($receipt->client_id);

        if (\App\Services\Banking\DepositBook::anyPartDeposited(\App\Models\Collection::where('receipt_id', $receipt->id)->first())) {
            return redirect()->route('receipt.show', ['receipt' => $receipt->id])
                ->with('error', 'Money on this receipt has already been deposited, so it cannot be edited. Reverse the deposit first (Bank Deposit › the deposit › Reverse). To pay guards\' salaries with its deduction, use "Pay salary" on this page.');
        }

        // What this receipt itself paid on each invoice (its credit applied elsewhere stays as it is).
        $own = $receipt->allocations()->where(fn ($q) => $q->where('source', '!=', 'credit')->orWhereNull('source'))->get()->keyBy('invoice_id');
        $creditLines = $receipt->allocations()->where('source', 'credit')->get();
        $creditUsed = $recorder->creditUsed($receipt);

        $prefill = $own->map(fn ($a) => [
            'applied' => (float) $a->amount_applied,
            'wht' => (float) $a->wht_amount,
            'vat7' => (float) $a->vat7_amount,
            // The whole deduction, salaries the client paid included (they show in it); 'salary' is that part.
            'deduction' => (float) $a->deduction_amount,
            'salary' => (float) $a->salary_amount,
        ])->all();
        // A receipt from before allocations existed: its one invoice with the receipt's own figures.
        if (! $prefill && $receipt->invoice_id && $creditLines->isEmpty()) {
            $prefill[$receipt->invoice_id] = [
                'applied' => null,
                'wht' => (float) $receipt->wht_amount,
                'vat7' => (float) $receipt->vat7_value,
                'deduction' => (float) $receipt->dAmount,
                'salary' => (float) $receipt->salary_amount,
            ];
        }

        // Open invoices plus the ones this receipt pays; amounts as if this receipt were not there.
        $notMine = fn ($q) => $q->where(fn ($w) => $w->where('receipt_id', '!=', $receipt->id)->orWhere('source', 'credit'));
        $invoices = Invoice::where('client_id', $client->id)
            ->where(fn ($q) => $q->whereIn('status', ['unpaid', 'uncompleted'])->orWhereIn('id', array_keys($prefill) ?: [0]))
            ->withSum(['allocations as settled_sum' => $notMine], 'settled')
            ->withSum(['allocations as wht_taken' => $notMine], 'wht_amount')
            ->withSum(['allocations as vat_taken' => $notMine], 'vat7_amount')
            ->orderBy('invoice_month')->orderBy('id')
            ->get()
            ->filter(fn ($inv) => isset($prefill[$inv->id]) || round((float) $inv->total - (float) $inv->settled_sum, 2) > 0.004)
            ->values();

        $creditReceipts = Receipt::where('client_id', $client->id)->where('unapplied_amount', '>', 0)
            ->where('id', '!=', $receipt->id)->orderBy('id')->get();
        $clients = collect([$client]);
        $mode = DB::table('receipt_mode')->get();
        $banks = Bank::banksOnly()->operating()->orderBy('name')
            ->orWhereIn('id', array_filter([$receipt->cheque_to_bank_id, $receipt->transfer_to_bank_id]))->get();
        $wallets = Bank::where('kind', 'momo')->where(fn ($q) => $q->where('is_active', true)->orWhereNull('is_active')->orWhere('id', (int) $receipt->momo_to_bank_id))
            ->orderBy('name')->get();
        $wht_rate = new Wht();
        $assign_staff = collect();     // the approval routing is not changed by an edit
        $preselected = array_keys($prefill);
        $editing = $receipt;
        [$salaryMonths, $salaryMonth] = ReceiptSalaries::months();
        $paidMonth = DB::table('receipt_salary_payments')->where('receipt_id', $receipt->id)->value('salary_month');
        $salaryPrefill = ['on' => (bool) $paidMonth, 'month' => $paidMonth ? substr($paidMonth, 0, 7) : $salaryMonth];
        if ($paidMonth && ! isset($salaryMonths[$salaryPrefill['month']])) {
            $salaryMonths[$salaryPrefill['month']] = \Carbon\Carbon::parse($paidMonth)->format('F Y');
        }

        return view('sales.receipt_multi_create', compact(
            'clients', 'client', 'invoices', 'creditReceipts', 'mode', 'banks', 'wallets', 'wht_rate', 'assign_staff', 'preselected',
            'editing', 'prefill', 'creditLines', 'creditUsed', 'salaryMonths', 'salaryPrefill'
        ));
    }

    public function store(StoreMultiInvoiceReceiptRequest $request, ReceiptRecorder $recorder, SubmissionGuard $guard)
    {
        $client = $this->scopeToUserFields(Client::query())->findOrFail($request->integer('client_id'));

        // Saved once per form: a re-sent form (dropped connection, double click) shows the first receipt.
        return $guard->once($request, 'receipt', function () use ($request, $recorder, $client) {
        $receipt = $recorder->create($client, ReceiptRecorder::multiInvoiceInput($request), $request->file('image'));

        $count = $receipt->allocations()->count();
        $message = 'Receipt ' . receipt_prefix() . $receipt->id . ' created for ' . $count . ' invoice' . ($count === 1 ? '' : 's') . '.';
        if ($receipt->hasUnappliedCredit()) {
            $message .= ' GH₵' . number_format($receipt->unapplied_amount, 2) . ' kept as client credit.';
        }
        if ($recorder->notes) {
            $message .= ' ' . implode(' ', $recorder->notes);
        }

        return redirect()->route('receipt.show', ['receipt' => $receipt->id])->with($recorder->notes ? 'warning' : 'primary', $message);
        });
    }

    /**
     * Apply a receipt's unapplied credit (advance / overpayment) to the
     * client's open invoices. No new money moves, so collections and bank
     * balances are untouched.
     */
    public function applyCredit(Request $request, Receipt $receipt, CreditApplier $credits, SubmissionGuard $guard)
    {
        $request->validate([
            'invoices' => ['required', 'array'],
            'invoices.*.selected' => ['nullable', 'in:1'],
            'invoices.*.applied' => ['nullable', 'numeric', 'min:0'],
        ]);

        // Only from a client this user may work with.
        $this->scopeToUserFields(Client::query())->findOrFail($receipt->client_id);

        $invoices = collect((array) $request->input('invoices', []))
            ->filter(fn ($row) => ($row['selected'] ?? null) === '1')
            ->map(fn ($row) => $row['applied'] ?? null)
            ->all();

        return $guard->once($request, 'apply_credit', function () use ($credits, $receipt, $invoices) {
            $credits->apply($receipt, $invoices);

            return redirect()->route('receipt.show', ['receipt' => $receipt->id])
                ->with('primary', 'Credit applied. Remaining credit on this receipt: GH₵' . number_format($receipt->fresh()->unapplied_amount, 2));
        });
    }

    /* ------------------------------------------------------------------
     | Pay salary with a receipt (App\Services\Receipts\ReceiptSalaries)
     * ------------------------------------------------------------------ */

    /** The guards of a client for a month, for the "Pay salary" list on the receipt form. */
    public function salaryGuards(Request $request, ReceiptSalaries $salaries)
    {
        $client = $this->scopeToUserFields(Client::query())->findOrFail($request->integer('client_id'));
        $month = ReceiptSalaries::monthOf($request->input('month')) ?? now()->startOfMonth();
        $receiptId = $request->integer('receipt_id') ?: null;
        if ($receiptId) {
            abort_unless(Receipt::whereKey($receiptId)->where('client_id', $client->id)->exists(), 404);
        }
        $salaries->linkAwaiting($month);
        $guards = $salaries->guards($client->id, $month, $receiptId);

        return response()->json([
            'month' => $month->format('Y-m'),
            'label' => $month->format('F Y'),
            'guards' => $guards->values(),
            'counts' => ['all' => $guards->count(), 'open' => $guards->where('state', 'open')->count(), 'paid' => $guards->where('state', 'paid')->count(),
                'awaiting' => $guards->where('state', 'awaiting')->count()],
        ]);
    }

    /**
     * Pay salary with a receipt already saved - an invoice paid earlier, deposited or not: part
     * or all of the receipt's deduction becomes the salaries the client paid. Its money and what
     * it settles do not change.
     */
    public function editSalaries(Request $request, Receipt $receipt, ReceiptSalaries $salaries)
    {
        abort_if($receipt->isOpening(), 404);
        $client = $this->scopeToUserFields(Client::query())->with('field')->findOrFail($receipt->client_id);
        [$salaryMonths, $default] = ReceiptSalaries::months();
        $paidMonth = DB::table('receipt_salary_payments')->where('receipt_id', $receipt->id)->value('salary_month');
        $month = ReceiptSalaries::monthOf(old('pay_salary.month', $request->input('month'))) ?? ReceiptSalaries::monthOf($paidMonth) ?? ReceiptSalaries::monthOf($default);
        $salaryMonths[$month->format('Y-m')] ??= $month->format('F Y');
        $salaries->linkAwaiting($month);

        $own = $receipt->allocations()->where(fn ($q) => $q->where('source', '!=', 'credit')->orWhereNull('source'))->with('invoice')->get();
        $deductions = round((float) $own->sum('deduction_amount'), 2);

        return view('sales.receipt_salaries', [
            'receipt' => $receipt, 'client' => $client, 'month' => $month, 'salaryMonths' => $salaryMonths,
            'guards' => $salaries->guards($client->id, $month, $receipt->id),
            'allocations' => $own, 'deductions' => $deductions,
            'otherMonths' => DB::table('receipt_salary_payments')->where('receipt_id', $receipt->id)->where('salary_month', '!=', $month->toDateString())->count(),
        ]);
    }

    public function saveSalaries(Request $request, Receipt $receipt, ReceiptSalaries $salaries, ClientLedger $ledger, SubmissionGuard $guard)
    {
        abort_if($receipt->isOpening(), 404);
        $this->scopeToUserFields(Client::query())->findOrFail($receipt->client_id);
        $request->validate(['pay_salary.month' => ['required', 'date_format:Y-m'], 'pay_salary.amount.*' => ['nullable', 'numeric', 'min:0']]);

        return $guard->once($request, 'receipt_salaries', function () use ($request, $receipt, $salaries, $ledger) {
            $resolved = $salaries->reassign($receipt, ReceiptSalaries::input($request), $ledger);
            $n = count($resolved['lines']);

            return redirect()->route('receipt.show', ['receipt' => $receipt->id])->with('primary', $n
                ? 'Receipt ' . receipt_no($receipt->id) . ' pays the salary of ' . $n . ' ' . ($n === 1 ? 'guard' : 'guards') . ' for '
                    . \Carbon\Carbon::parse($resolved['month'] . '-01')->format('F Y') . ' (GH₵' . number_format($resolved['total'], 2) . '). They show as "Paid with receipts" under Salary payments.'
                : 'Receipt ' . receipt_no($receipt->id) . ' no longer pays any salary; its deduction stays as an ordinary deduction.');
        });
    }

    /** Invoices still owing money, oldest first, with what has already been settled. */
    private function openInvoices(int $clientId)
    {
        return Invoice::where('client_id', $clientId)
            ->whereIn('status', ['unpaid', 'uncompleted'])
            ->withSum('allocations as settled_sum', 'settled')
            ->withSum('allocations as wht_taken', 'wht_amount')     // WHT already withheld on earlier receipts
            ->withSum('allocations as vat_taken', 'vat7_amount')    // 7% VAT already withheld
            ->orderBy('invoice_month')
            ->orderBy('id');
    }

    /** Same office rules as the receipt list: the receipts office scope (User::officeIdsFor). */
    private function scopeToUserFields($query)
    {
        $user = Auth::user();
        $fieldIds = $user ? $user->officeIdsFor('receipts') : [];
        if ($fieldIds === null) {
            return $query;
        }

        return $fieldIds ? $query->whereIn('field_id', $fieldIds) : $query->whereRaw('1 = 0');
    }

    /** Who the receipt can be sent to for approval (ReceiptWorkflow::approversFor). */
    private function assignableStaff()
    {
        return \App\Services\Receipts\ReceiptWorkflow::approversFor(Auth::user());
    }
}

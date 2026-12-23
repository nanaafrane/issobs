<?php

namespace App\Support;

use App\Http\Controllers\Concerns\SearchesDates;
use App\Models\Invoice;
use App\Models\Receipt;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The invoice list: every invoice with what was received, withheld and is still owed, and the
 * payments behind it. The table, its cards and the Excel file read this one query.
 *
 *   Amount − Received − Withheld / deducted = Outstanding
 *
 * All from receipt_allocations, the same figures as aged receivables and the statements. Only the
 * offices the user's Invoices permission covers.
 *
 * Filters: from / to (invoice month), client_type, status (STATUSES), and on the payments
 * paid_from / paid_to (receipt date), mode, bank (InvoicePayments).
 */
final class InvoiceList
{
    use SearchesDates;

    public const STATUSES = [
        'paid' => 'Paid in full',
        'part' => 'Part paid',
        'unpaid' => 'Unpaid',
        'overdue' => 'Overdue',               // part paid or unpaid, past the due date
        'pending' => 'Payment not approved',  // a payment head office has not approved: not in the bank books yet
    ];

    public const OWED = '(invoices.total - COALESCE(s.settled, 0))';

    /** Table columns: index => SQL to sort by. Column 0 is the row actions. */
    private const SORT = [
        1 => 'invoices.id', 2 => 'invoices.invoice_month', 3 => 'clients.business_name', 4 => 'fields.name', 5 => 'invoices.total',
        6 => 's.received', 7 => 's.withheld', 8 => self::OWED, 9 => 'invoices.status', 10 => 's.last_paid',
        14 => 'invoices.due_date', 15 => 'clients.phone_number', 16 => 'users.name', 17 => 'invoices.created_at',
    ];

    public readonly InvoicePayments $payments;

    public function __construct(private readonly ?User $user, private readonly Request $request)
    {
        $mode = $this->requestString($request, 'mode');
        $bank = $this->requestString($request, 'bank');
        $from = $this->day('paid_from');
        $to = $this->day('paid_to');
        if ($from && $to && $from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        $this->payments = new InvoicePayments($from, $to,
            isset(InvoicePayments::MODES[$mode]) ? $mode : null,
            $bank === InvoicePayments::NOT_BANKED || ($bank !== null && ctype_digit($bank)) ? $bank : null);
    }

    private function day(string $key): ?Carbon
    {
        $v = $this->requestString($this->request, $key);

        return $v && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? Carbon::createFromFormat('!Y-m-d', $v) : null;
    }

    /** Every invoice the user may see, with its settled figures. */
    public function base(): Builder
    {
        $settled = DB::table('receipt_allocations')->leftJoin('receipts', 'receipts.id', '=', 'receipt_allocations.receipt_id')
            ->selectRaw('receipt_allocations.invoice_id, SUM(receipt_allocations.settled) as settled, SUM(receipt_allocations.amount_applied) as received,
                SUM(COALESCE(receipt_allocations.wht_amount, 0) + COALESCE(receipt_allocations.vat7_amount, 0) + COALESCE(receipt_allocations.deduction_amount, 0)) as withheld,
                SUM(receipt_allocations.wht_amount) as wht, SUM(receipt_allocations.vat7_amount) as vat7, SUM(receipt_allocations.deduction_amount) as deducted,
                MAX(' . ReceiptReport::DATE_SQL . ') as last_paid')
            ->groupBy('receipt_allocations.invoice_id');
        $ids = $this->user?->officeIdsFor('invoices');

        return Invoice::query()
            ->leftJoin('clients', 'clients.id', '=', 'invoices.client_id')
            ->leftJoin('fields', 'fields.id', '=', 'clients.field_id')
            ->leftJoin('users', 'users.id', '=', 'invoices.user_id')
            ->leftJoinSub($settled, 's', 's.invoice_id', '=', 'invoices.id')
            ->when($ids !== null, fn ($q) => $q->whereIn('clients.field_id', $ids ?: [0]));
    }

    public function matching(bool $withStatus = true): Builder
    {
        $request = $this->request;
        $q = $this->base();
        // invoice_month is always the 1st: whole months.
        $this->whereWithinRange($q, 'invoices.invoice_month', $this->requestString($request, 'from'), $this->requestString($request, 'to'), true);

        $type = $this->requestString($request, 'client_type');
        if (in_array($type, [ClientType::STANDARD, ClientType::STATE], true)) {
            ClientType::apply($q, $type);
        }
        if ($this->payments->isFiltered()) {
            $this->wherePayment($q, fn ($r) => $this->payments->apply($r));
        }
        if ($withStatus) {
            $this->whereStatus($q, $this->requestString($request, 'status'));
        }

        $this->search($q, trim((string) $this->requestString($request, 'search.value')));
        foreach ((array) $request->input('columns', []) as $i => $column) {
            $value = $this->columnFilterValue($column);
            if ($value === '') {
                continue;
            }
            $like = $this->likeTerm($value);
            match ((int) $i) {
                1 => $q->where(function ($w) use ($value, $like) {
                    $w->where(fn ($id) => $this->whereIdMatches($id, 'invoices.id', $value))->orWhere('invoices.legacy_number', 'like', $like);
                }),
                2 => $this->whereDateMatches($q, 'invoices.invoice_month', $value),
                3 => $q->where(fn ($w) => $w->where('clients.business_name', 'like', $like)->orWhere('clients.name', 'like', $like)),
                4 => $q->where('fields.name', 'like', $like),
                5 => $this->whereNumberMatches($q, 'invoices.total', $value),
                6 => $this->whereNumberMatches($q, 'COALESCE(s.received, 0)', $value),
                7 => $this->whereNumberMatches($q, 'COALESCE(s.withheld, 0)', $value),
                8 => $this->whereNumberMatches($q, self::OWED, $value),
                10 => $this->wherePayment($q, fn ($r) => $this->whereReceiptDate($r, $value)),
                12 => $this->wherePayment($q, fn ($r) => $this->whereReference($r, $value)),
                14 => $this->whereDateMatches($q, 'invoices.due_date', $value),
                15 => $q->where('clients.phone_number', 'like', $like),
                16 => $q->where('users.name', 'like', $like),
                17 => $this->whereDateMatches($q, 'invoices.created_at', $value),
                default => null,
            };
        }

        return $q;
    }

    /** The search box also finds a line of a bank statement: a reference, or the exact amount paid. */
    private function search(Builder $q, string $text): void
    {
        if ($text === '') {
            return;
        }
        $like = $this->likeTerm($text);
        $amount = str_replace([',', ' ', 'GH₵'], '', $text);
        $q->where(function ($w) use ($text, $like, $amount) {
            $w->where('invoices.status', 'like', $like)
                ->orWhere('clients.business_name', 'like', $like)
                ->orWhere('clients.name', 'like', $like)
                ->orWhere('clients.phone_number', 'like', $like)
                ->orWhere('fields.name', 'like', $like)
                ->orWhere('users.name', 'like', $like)
                ->orWhere('invoices.legacy_number', 'like', $like)
                ->orWhere(fn ($d) => $this->whereDateMatches($d, 'invoices.invoice_month', $text))
                ->orWhere(fn ($d) => $this->whereDateMatches($d, 'invoices.created_at', $text))
                ->orWhere(fn ($d) => $this->whereDateMatches($d, 'invoices.due_date', $text))
                ->orWhere(fn ($p) => $this->wherePayment($p, fn ($r) => $r->where(fn ($m) => $m
                    ->where(fn ($ref) => $this->whereReference($ref, $text))
                    ->when(is_numeric($amount), function ($m) use ($amount) {
                        foreach (InvoicePayments::AMOUNT as $column) {
                            $m->orWhere("receipts.$column", round((float) $amount, 2));
                        }
                    }))));
            if (is_numeric($amount)) {
                $w->orWhere('invoices.total', round((float) $amount, 2));
            }
            if (Company::looksLikeAnyId($text)) {
                $w->orWhere('invoices.id', 'like', '%' . preg_replace('/\D/', '', $text) . '%');
            }
        });
    }

    /** Invoices with a payment (receipt) that $where accepts. */
    private function wherePayment($q, callable $where): void
    {
        $q->whereExists(fn ($s) => $where($s->select(DB::raw(1))->from('receipt_allocations')
            ->join('receipts', 'receipts.id', '=', 'receipt_allocations.receipt_id')
            ->whereColumn('receipt_allocations.invoice_id', 'invoices.id')));
    }

    private function whereReceiptDate($r, string $value): void
    {
        $r->where(fn ($w) => $w->where(fn ($d) => $this->whereDateMatches($d, 'receipts.receipt_month', $value))
            ->orWhere(fn ($d) => $d->whereNull('receipts.receipt_month')->where(fn ($c) => $this->whereDateMatches($c, 'receipts.created_at', $value))));
    }

    /** Cheque number, transfer / MoMo reference, the payer's bank, what "other" was, or the receipt number itself. */
    private function whereReference($r, string $value): void
    {
        $like = $this->likeTerm($value);
        $r->where(function ($w) use ($like, $value) {
            foreach (['cheque_reference', 'transfer_reference', 'momo_transactin_id', 'cheque_bank', 'transfer_bank', 'other_payment_descri'] as $column) {
                $w->orWhere("receipts.$column", 'like', $like);
            }
            $prefix = preg_quote(receipt_prefix(), '/');
            if (preg_match("/^#?$prefix(\d+)$/i", trim($value), $m)) {
                $w->orWhere('receipts.id', (int) $m[1]);
            }
        });
    }

    private function whereStatus(Builder $q, ?string $status): void
    {
        match ($status) {
            'paid' => $q->whereRaw(self::OWED . ' <= 0.004'),
            'part' => $q->whereRaw(self::OWED . ' > 0.004 AND COALESCE(s.settled, 0) > 0.004'),
            'unpaid' => $q->whereRaw(self::OWED . ' > 0.004 AND COALESCE(s.settled, 0) <= 0.004'),
            'overdue' => $q->whereRaw(...$this->overdueSql()),
            'pending' => $this->wherePayment($q, fn ($r) => $r->where(fn ($w) => $w->whereNull('receipts.ho_status')->orWhere('receipts.ho_status', '!=', 'approved'))),
            default => null,
        };
    }

    /** Owed and past due; without a due date, due at the end of the month after the invoice month (as aged receivables). */
    private function overdueSql(): array
    {
        return [self::OWED . ' > 0.004 AND (invoices.due_date < ? OR (invoices.due_date IS NULL AND invoices.invoice_month < ?))',
            [now()->startOfDay()->toDateTimeString(), now()->startOfMonth()->subMonthNoOverflow()->toDateString()]];
    }

    public function ordered(Builder $q): Builder
    {
        $column = (int) $this->request->input('order.0.column', 17);
        $dir = $this->request->input('order.0.dir', 'desc') === 'asc' ? 'asc' : 'desc';

        return $q->select(['invoices.id', 'invoices.client_id', 'invoices.user_id', 'invoices.due_date', 'invoices.invoice_month', 'invoices.created_at',
            'invoices.total', 'invoices.status', 'invoices.origin', 'invoices.legacy_number',
            'clients.business_name as client_business_name', 'clients.name as client_name', 'clients.phone_number', 'clients.state_institution',
            'fields.name as field_name', 'users.name as staff_name', 's.settled', 's.received', 's.withheld', 's.wht', 's.vat7', 's.deducted'])
            ->orderByRaw((self::SORT[$column] ?? self::SORT[17]) . ' ' . $dir)->orderBy('invoices.id', $dir);
    }

    /** paid | part | unpaid, from the money, not the stored status word. */
    public static function stateOf(Invoice $i): string
    {
        $owed = (float) $i->total - (float) $i->settled;

        return $owed <= 0.004 ? 'paid' : ((float) $i->settled > 0.004 ? 'part' : 'unpaid');
    }

    /** For the cards: invoices per status (the status filter itself left out), and the payments behind the list. */
    public function summary(): array
    {
        $figures = 'COUNT(*) as cnt, COALESCE(SUM(invoices.total), 0) as billed, COALESCE(SUM(s.received), 0) as received,
            COALESCE(SUM(s.withheld), 0) as withheld, COALESCE(SUM(' . self::OWED . '), 0) as owed';
        $round = fn ($r) => ['cnt' => (int) $r->cnt] + collect(['billed', 'received', 'withheld', 'owed'])->mapWithKeys(fn ($k) => [$k => round((float) $r->{$k}, 2)])->all();

        $status = [];
        foreach (array_merge([''], array_keys(self::STATUSES)) as $key) {
            $q = $this->matching(false);
            $this->whereStatus($q, $key);
            $status[$key ?: 'all'] = $round($q->toBase()->selectRaw($figures)->first());
        }

        return ['status' => $status, 'payments' => $this->paymentTotals()];
    }

    /** Receipts behind the list that match the payment filters. */
    public function receipts(): Builder
    {
        return $this->payments->apply(Receipt::query()
            ->whereIn('receipts.id', DB::table('receipt_allocations')->select('receipt_id')->whereIn('invoice_id', $this->matching()->toBase()->select('invoices.id'))));
    }

    /** Money received per mode on those receipts: each payment once, in full, however many invoices it paid. */
    private function paymentTotals(): array
    {
        $modes = $this->payments->mode ? [$this->payments->mode] : array_keys(InvoicePayments::MODES);
        $out = [];
        foreach ($modes as $mode) {
            $only = new InvoicePayments(null, null, $mode, $this->payments->bank);   // that mode, in the bank asked for
            $r = $only->apply($this->receipts())->toBase()->selectRaw('COUNT(*) as cnt, COALESCE(SUM(receipts.' . InvoicePayments::AMOUNT[$mode] . '), 0) as total')->first();
            if ($r->cnt) {
                $out[] = ['mode' => $mode, 'label' => InvoicePayments::MODES[$mode], 'cnt' => (int) $r->cnt, 'total' => round((float) $r->total, 2)];
            }
        }

        return ['total' => round(array_sum(array_column($out, 'total')), 2), 'modes' => $out];
    }
}

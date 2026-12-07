<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Receipts report: the reporting window, and every figure on the report page and
 * its drill-downs. One class so the page, the drill-downs and the comparison all
 * use the same window, the same money definition and the same field-office scope.
 *
 * Money received = cash + MoMo + cheque + transfer + other, as entered on the
 * receipt. NOT receipts.amount_received: ReceiptController only fills that column
 * when withholding tax is ticked (NULL on create, 0.00 on update otherwise), so
 * summing it silently dropped every receipt without WHT.
 *
 * Receipt date = receipts.receipt_month (the payment date typed on the receipt),
 * falling back to the date the receipt was entered when it is empty, so undated
 * receipts are not invisible.
 *
 * Only head-office approved receipts count; receipts still awaiting approval are
 * reported separately.
 *
 * Invoice month = invoices.invoice_month of the invoice a receipt pays
 * (receipts.invoice_id). A receipt that pays several invoices is counted under
 * its first (oldest) invoice here; an advance with no invoice shows as
 * "No invoice linked". The per-invoice "received to date" figure uses
 * receipt_allocations, so it is split correctly. The optional invoice-month filter (inv_from /
 * inv_to, either end open) narrows EVERY figure to receipts for those invoices,
 * e.g. "receipts in October for September invoices".
 *
 * Payment timing compares the receipt's month with its invoice month:
 * before = paid in advance, same month, 1, 2, or 3+ months after.
 */
class ReceiptReport
{
    public const PERIODS = [
        'daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly', 'quarterly' => 'Quarterly',
        'semiannual' => 'Half-year', 'yearly' => 'Yearly', 'custom' => 'Date range',
    ];

    /** Longest custom range accepted (keeps the trend and queries bounded). */
    public const MAX_RANGE_DAYS = 1830;

    /** Effective receipt date (SQL). */
    public const DATE_SQL = 'COALESCE(receipts.receipt_month, DATE(receipts.created_at))';

    /** Months between the invoice month and the receipt's month (negative = paid in advance). */
    public const LAG_SQL = "PERIOD_DIFF(DATE_FORMAT(COALESCE(receipts.receipt_month, DATE(receipts.created_at)), '%Y%m'), DATE_FORMAT(invoices.invoice_month, '%Y%m'))";

    /** Timing buckets, in display order: key => [label, colour]. */
    public const TIMING = [
        'advance' => ['Paid in advance', '#7c3aed'],
        'same' => ['Same month', '#059669'],
        'm1' => ['1 month after', '#0891b2'],
        'm2' => ['2 months after', '#d97706'],
        'm3' => ['3+ months after', '#dc2626'],
        'none' => ['No invoice linked', '#94a3b8'],
    ];

    /** Money actually received (SQL). */
    public const RECEIVED_SQL = '(COALESCE(receipts.cash_amount,0) + COALESCE(receipts.momo_amount,0) + COALESCE(receipts.cheque_amount,0) + COALESCE(receipts.transfer_amount,0) + COALESCE(receipts.other_payment_amnt,0))';

    public string $period;
    public Carbon $from;   // start of first day
    public Carbon $to;     // end of last day
    public Carbon $anchor; // the date the named period was built around
    public int $days;
    public ?Carbon $invFrom = null; // invoice-month filter (first day of month), either end may be open
    public ?Carbon $invTo = null;
    public ?string $clientType = null; // ?type=standard|state (App\Support\ClientType), null = all clients

    /** @param int[]|null $fieldIds null = every field office (see ReceiptController::reportAllowedFieldIds) */
    public function __construct(public ?array $fieldIds, string $period, Carbon $from, Carbon $to, Carbon $anchor)
    {
        $this->period = $period;
        $this->from = $from->copy()->startOfDay();
        $this->to = $to->copy()->endOfDay();
        $this->anchor = $anchor;
        $this->days = (int) $this->from->copy()->startOfDay()->diffInDays($this->to->copy()->startOfDay()) + 1;
    }

    /* ------------------------------------------------------------------
     | Window
     * ------------------------------------------------------------------ */

    /**
     * Read the window from the request: ?period=<named>&date=Y-m-d, or
     * ?period=custom&from=Y-m-d&to=Y-m-d. Bad or missing input falls back
     * to this month instead of a server error.
     */
    public static function fromRequest(Request $request, ?array $fieldIds): self
    {
        $report = self::windowFromRequest($request, $fieldIds);

        // Invoice months: ?inv_from=Y-m&inv_to=Y-m, either may be empty (open-ended).
        $invFrom = self::month($request->input('inv_from'));
        $invTo = self::month($request->input('inv_to'));
        if ($invFrom && $invTo && $invFrom->gt($invTo)) {
            [$invFrom, $invTo] = [$invTo, $invFrom];
        }

        return $report->withInvoiceMonths($invFrom, $invTo)->withClientType(ClientType::fromRequest($request));
    }

    /** Narrow to standard clients or state institutions (null = all). */
    public function withClientType(?string $type): self
    {
        $this->clientType = in_array($type, [ClientType::STANDARD, ClientType::STATE], true) ? $type : null;

        return $this;
    }

    /** The same report for every client type (switch counts, split totals). */
    public function allClientTypes(): self
    {
        return (clone $this)->withClientType(null);
    }

    public function withInvoiceMonths(?Carbon $from, ?Carbon $to): self
    {
        $this->invFrom = $from?->copy()->startOfMonth();
        $this->invTo = $to?->copy()->startOfMonth();

        return $this;
    }

    public function hasInvoiceFilter(): bool
    {
        return $this->invFrom !== null || $this->invTo !== null;
    }

    public function invoiceFilterLabel(): string
    {
        $f = $this->invFrom?->format('M Y');
        $t = $this->invTo?->format('M Y');

        return match (true) {
            $f && $t && $f === $t => $f . ' invoices',
            $f && $t => 'invoices for ' . $f . ' – ' . $t,
            (bool) $f => 'invoices for ' . $f . ' onwards',
            (bool) $t => 'invoices for ' . $t . ' and earlier',
            default => 'all invoices',
        };
    }

    private static function month($value): ?Carbon
    {
        $value = trim((string) $value);
        if (! preg_match('/^(\d{4})-(\d{2})$/', $value, $m) || (int) $m[2] < 1 || (int) $m[2] > 12) {
            return null;
        }

        return Carbon::create((int) $m[1], (int) $m[2], 1)->startOfDay();
    }

    private static function windowFromRequest(Request $request, ?array $fieldIds): self
    {
        $period = array_key_exists((string) $request->input('period'), self::PERIODS) ? (string) $request->input('period') : 'monthly';
        $today = Carbon::today();

        if ($period === 'custom') {
            $from = self::date($request->input('from'));
            $to = self::date($request->input('to'));
            if ($from && $to) {
                if ($from->gt($to)) {
                    [$from, $to] = [$to, $from]; // entered the wrong way round
                }
                if ($from->diffInDays($to) >= self::MAX_RANGE_DAYS) {
                    $from = $to->copy()->subDays(self::MAX_RANGE_DAYS - 1);
                }

                return new self($fieldIds, 'custom', $from, $to, $to);
            }
            $period = 'monthly'; // incomplete range: show this month
        }

        // ?date=Y-m-d, or ?month=YYYY-MM from the month picker (monthly, quarterly, half-year, yearly)
        $anchor = (PeriodPicker::anchor($request) ?? $today)->min($today);
        [$from, $to] = self::namedWindow($period, $anchor);

        return new self($fieldIds, $period, $from, $to, $anchor);
    }

    private static function date($value): ?Carbon
    {
        $value = trim((string) $value);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            $d = Carbon::createFromFormat('!Y-m-d', $value);

            return $d && $d->format('Y-m-d') === $value ? $d : null; // rejects 2026-02-31
        } catch (\Throwable) {
            return null;
        }
    }

    /** Calendar window for a named period containing $anchor. */
    public static function namedWindow(string $period, Carbon $anchor): array
    {
        $a = $anchor->copy();

        return match ($period) {
            'daily' => [$a->copy()->startOfDay(), $a->copy()->endOfDay()],
            'weekly' => [$a->copy()->startOfWeek(), $a->copy()->endOfWeek()],
            'quarterly' => [$a->copy()->startOfQuarter(), $a->copy()->endOfQuarter()],
            'semiannual' => $a->month <= 6
                ? [$a->copy()->startOfYear(), $a->copy()->startOfYear()->addMonths(5)->endOfMonth()]
                : [$a->copy()->startOfYear()->addMonths(6), $a->copy()->endOfYear()],
            'yearly' => [$a->copy()->startOfYear(), $a->copy()->endOfYear()],
            default => [$a->copy()->startOfMonth(), $a->copy()->endOfMonth()],
        };
    }

    /** The window $n steps back: previous calendar periods, or equal-length windows for a custom range. */
    public function shifted(int $n): self
    {
        if ($this->period === 'custom') {
            $from = $this->from->copy()->subDays($this->days * $n);

            return (new self($this->fieldIds, 'custom', $from, $from->copy()->addDays($this->days - 1), $from))
                ->withInvoiceMonths($this->invFrom, $this->invTo)->withClientType($this->clientType);
        }

        $anchor = match ($this->period) {
            'daily' => $this->from->copy()->subDays($n),
            'weekly' => $this->from->copy()->subWeeks($n),
            'quarterly' => $this->from->copy()->subMonthsNoOverflow(3 * $n),
            'semiannual' => $this->from->copy()->subMonthsNoOverflow(6 * $n),
            'yearly' => $this->from->copy()->subYears($n),
            default => $this->from->copy()->subMonthsNoOverflow($n),
        };
        [$from, $to] = self::namedWindow($this->period, $anchor);

        // Same invoice months: "the previous window, for the same invoices".
        return (new self($this->fieldIds, $this->period, $from, $to, $anchor))->withInvoiceMonths($this->invFrom, $this->invTo)->withClientType($this->clientType);
    }

    public function label(): string
    {
        return $this->days === 1 ? $this->from->format('d M Y') : $this->from->format('d M Y') . ' – ' . $this->to->format('d M Y');
    }

    /** Query string that reproduces this window (drill-downs, links). */
    public function query(bool $withInvoiceMonths = true): array
    {
        $q = $this->period === 'custom'
            ? ['period' => 'custom', 'from' => $this->from->toDateString(), 'to' => $this->to->toDateString()]
            : ['period' => $this->period, 'date' => $this->anchor->toDateString()];

        if ($withInvoiceMonths) {
            $q += array_filter(['inv_from' => $this->invFrom?->format('Y-m'), 'inv_to' => $this->invTo?->format('Y-m')]);
        }
        if ($this->clientType) {
            $q['type'] = $this->clientType;
        }

        return $q;
    }

    /* ------------------------------------------------------------------
     | Queries
     * ------------------------------------------------------------------ */

    /** Receipts in the window, joined to their client, limited to the user's field offices. */
    public function base(bool $approvedOnly = true)
    {
        $q = DB::table('receipts')
            ->leftJoin('clients', 'clients.id', '=', 'receipts.client_id')
            ->leftJoin('invoices', 'invoices.id', '=', 'receipts.invoice_id')
            ->whereRaw(self::DATE_SQL . ' BETWEEN ? AND ?', [$this->from->toDateString(), $this->to->toDateString()]);

        if ($this->invFrom) {
            $q->where('invoices.invoice_month', '>=', $this->invFrom->toDateString());
        }
        if ($this->invTo) {
            $q->where('invoices.invoice_month', '<=', $this->invTo->copy()->endOfMonth()->toDateString());
        }

        if ($approvedOnly) {
            $q->where('receipts.ho_status', 'approved');
        }
        if ($this->fieldIds !== null) {
            $q->whereIn('clients.field_id', $this->fieldIds ?: [0]);
        }
        ClientType::apply($q, $this->clientType);

        return $q;
    }

    /** Receipts and money received by client type, whatever the switch shows. */
    public function typeSplit(): array
    {
        $type = ClientType::sql();

        return ClientType::totalsByType($this->allClientTypes()->base()
            ->selectRaw("$type as client_type, COUNT(*) as cnt, SUM(" . self::RECEIVED_SQL . ') as received')
            ->groupBy(DB::raw($type))->get(), ['received']);
    }

    public function totals(): object
    {
        $r = self::RECEIVED_SQL;
        $row = $this->base()->selectRaw("
            COUNT(*) as cnt,
            COALESCE(SUM({$r}),0) as received,
            COALESCE(SUM(receipts.cash_amount),0) as cash,
            COALESCE(SUM(receipts.momo_amount),0) as momo,
            COALESCE(SUM(receipts.cheque_amount),0) as cheque,
            COALESCE(SUM(receipts.transfer_amount),0) as transfer,
            COALESCE(SUM(receipts.other_payment_amnt),0) as other,
            COALESCE(SUM(receipts.wht_amount),0) as wht,
            COALESCE(SUM(receipts.vat7_value),0) as vat,
            COALESCE(SUM(receipts.dAmount),0) as deductions,
            COUNT(DISTINCT receipts.client_id) as clients,
            SUM(CASE WHEN receipts.receipt_month IS NULL THEN 1 ELSE 0 END) as undated,
            COALESCE(SUM(CASE WHEN receipts.status = 'completed' THEN {$r} END),0) as full_amount,
            SUM(CASE WHEN receipts.status = 'completed' THEN 1 ELSE 0 END) as full_cnt,
            COALESCE(SUM(CASE WHEN receipts.status = 'uncompleted' THEN {$r} END),0) as part_amount,
            SUM(CASE WHEN receipts.status = 'uncompleted' THEN 1 ELSE 0 END) as part_cnt
        ")->first();

        foreach ($row as $k => $v) {
            $row->{$k} = (float) $v;
        }
        $row->avg = $row->cnt > 0 ? $row->received / $row->cnt : 0.0;
        // Amount cleared off invoices = money + tax withheld by the client + agreed deductions.
        $row->settled = $row->received + $row->wht + $row->vat + $row->deductions;

        return $row;
    }

    /** Receipts in the window that head office has not approved yet (not in the totals). */
    public function awaitingApproval(): object
    {
        $row = $this->base(false)
            ->where(fn ($q) => $q->whereNull('receipts.ho_status')->orWhere('receipts.ho_status', '!=', 'approved'))
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(' . self::RECEIVED_SQL . '),0) as received')->first();

        return (object) ['cnt' => (int) $row->cnt, 'received' => (float) $row->received];
    }

    public function byField()
    {
        return $this->base()->leftJoin('fields', 'fields.id', '=', 'clients.field_id')
            ->selectRaw("fields.id as field_id, COALESCE(fields.name, 'No field office') as field_name,
                COUNT(*) as cnt, SUM(" . self::RECEIVED_SQL . ') as total')
            ->groupBy('fields.id', 'fields.name')->orderByDesc('total')->get();
    }

    public function topClients(int $limit = 10)
    {
        return $this->base()->whereNotNull('receipts.client_id')
            ->selectRaw('clients.id, clients.business_name, clients.name, clients.state_institution, COUNT(*) as cnt, SUM(' . self::RECEIVED_SQL . ') as total')
            ->groupBy('clients.id', 'clients.business_name', 'clients.name', 'clients.state_institution')->orderByDesc('total')->limit($limit)->get();
    }

    public function topCollectors(int $limit = 10)
    {
        return $this->base()->leftJoin('users', 'users.id', '=', 'receipts.user_id')
            ->selectRaw("users.id, COALESCE(users.name, 'Unknown') as name, COUNT(*) as cnt, SUM(" . self::RECEIVED_SQL . ') as total')
            ->groupBy('users.id', 'users.name')->orderByDesc('total')->limit($limit)->get();
    }

    /** Bucket size for the trend: days up to ~2 months, weeks up to ~6 months, months beyond. */
    public function bucket(): string
    {
        return $this->days <= 62 ? 'day' : ($this->days <= 186 ? 'week' : 'month');
    }

    /** Trend with every bucket present (zero when nothing was received), labelled server-side. */
    public function trend(): array
    {
        $bucket = $this->bucket();
        $keySql = match ($bucket) {
            'day' => 'DATE(' . self::DATE_SQL . ')',
            'week' => 'DATE_SUB(DATE(' . self::DATE_SQL . '), INTERVAL WEEKDAY(' . self::DATE_SQL . ') DAY)', // Monday
            default => "DATE_FORMAT(" . self::DATE_SQL . ", '%Y-%m-01')",
        };
        $rows = $this->base()->selectRaw("{$keySql} as k, SUM(" . self::RECEIVED_SQL . ') as total, COUNT(*) as cnt')
            ->groupBy('k')->get()->keyBy(fn ($r) => substr((string) $r->k, 0, 10));

        $start = match ($bucket) {
            'day' => $this->from->copy()->startOfDay(),
            'week' => $this->from->copy()->startOfWeek(),
            default => $this->from->copy()->startOfMonth(),
        };
        $out = ['bucket' => $bucket, 'labels' => [], 'values' => [], 'counts' => []];
        foreach (CarbonPeriod::create($start, '1 ' . $bucket, $this->to) as $d) {
            $k = $d->toDateString();
            $out['labels'][] = match ($bucket) {
                'day' => $d->format('d M'),
                'week' => 'Wk of ' . $d->format('d M'),
                default => $d->format('M Y'),
            };
            $out['values'][] = round((float) ($rows[$k]->total ?? 0), 2);
            $out['counts'][] = (int) ($rows[$k]->cnt ?? 0);
        }

        return $out;
    }

    /** Average received over the previous 4 equivalent windows. */
    public function projection(): ?array
    {
        if ($this->hasInvoiceFilter()) {
            return null; // previous windows for the same invoices are mostly advances: not a forecast
        }
        $samples = [];
        for ($i = 1; $i <= 4; $i++) {
            $samples[] = (float) $this->shifted($i)->base()->selectRaw('COALESCE(SUM(' . self::RECEIVED_SQL . '),0) as t')->value('t');
        }

        return ['value' => round(array_sum($samples) / 4, 2), 'samples' => $samples];
    }

    /* ------------------------------------------------------------------
     | Which invoice months the receipts paid, and how late
     * ------------------------------------------------------------------ */

    /** SQL CASE giving the timing bucket key of a receipt. */
    private static function timingSql(): string
    {
        $lag = self::LAG_SQL;

        return "CASE WHEN invoices.invoice_month IS NULL THEN 'none'
            WHEN {$lag} < 0 THEN 'advance' WHEN {$lag} = 0 THEN 'same'
            WHEN {$lag} = 1 THEN 'm1' WHEN {$lag} = 2 THEN 'm2' ELSE 'm3' END";
    }

    /**
     * One row per invoice month paid in the window (newest first), plus a
     * "no invoice linked" row: receipts, clients, amount and timing split.
     */
    public function byInvoiceMonth(): array
    {
        $rows = $this->base()->selectRaw("DATE_FORMAT(invoices.invoice_month, '%Y-%m') as inv_month, " . self::timingSql() . ' as timing,
                COUNT(*) as cnt, SUM(' . self::RECEIVED_SQL . ') as total')
            ->groupBy('inv_month', 'timing')->get();

        $months = [];
        foreach ($rows as $r) {
            $key = $r->inv_month ?? 'none';
            $months[$key] ??= ['month' => $r->inv_month, 'cnt' => 0, 'total' => 0.0, 'timing' => array_fill_keys(array_keys(self::TIMING), 0.0)];
            $months[$key]['cnt'] += (int) $r->cnt;
            $months[$key]['total'] += (float) $r->total;
            $months[$key]['timing'][$r->timing] += (float) $r->total;
        }

        // Distinct clients and invoices per month, counted once: an invoice paid in two
        // instalments can sit in two timing buckets (e.g. same month and 1 month after).
        $distinct = $this->base()->selectRaw("COALESCE(DATE_FORMAT(invoices.invoice_month, '%Y-%m'), 'none') as k,
                COUNT(DISTINCT receipts.client_id) as clients, COUNT(DISTINCT receipts.invoice_id) as invoices")
            ->groupBy('k')->get()->keyBy('k');
        foreach ($months as $k => &$m) {
            $m['clients'] = (int) ($distinct[$k]->clients ?? 0);
            $m['invoices'] = (int) ($distinct[$k]->invoices ?? 0);
            $m['label'] = $m['month'] ? Carbon::parse($m['month'] . '-01')->format('M Y') : 'No invoice linked';
        }
        unset($m);

        uksort($months, fn ($a, $b) => $a === 'none' ? 1 : ($b === 'none' ? -1 : strcmp($b, $a)));

        return array_values($months);
    }

    /** Amount per timing bucket over the whole window. */
    public function timing(): array
    {
        $rows = $this->base()->selectRaw(self::timingSql() . ' as timing, COUNT(*) as cnt, SUM(' . self::RECEIVED_SQL . ') as total')
            ->groupBy('timing')->get()->keyBy('timing');

        $out = [];
        foreach (self::TIMING as $key => [$label, $color]) {
            $out[$key] = ['label' => $label, 'color' => $color, 'cnt' => (int) ($rows[$key]->cnt ?? 0), 'total' => (float) ($rows[$key]->total ?? 0)];
        }

        return $out;
    }

    /**
     * Receipt month x invoice month, when the window spans 2-24 calendar months.
     * Columns: the 8 most recent invoice months paid, older ones folded into "Earlier".
     */
    public function matrix(): ?array
    {
        $months = (int) $this->from->copy()->startOfMonth()->diffInMonths($this->to->copy()->startOfMonth()) + 1;
        if ($months < 2 || $months > 24) {
            return null;
        }

        $rows = $this->base()->whereNotNull('invoices.invoice_month')
            ->selectRaw("DATE_FORMAT(" . self::DATE_SQL . ", '%Y-%m') as r_month, DATE_FORMAT(invoices.invoice_month, '%Y-%m') as i_month, SUM(" . self::RECEIVED_SQL . ') as total')
            ->groupBy('r_month', 'i_month')->get();
        if ($rows->isEmpty()) {
            return null;
        }

        $invMonths = $rows->pluck('i_month')->unique()->sortDesc()->values();
        $shown = $invMonths->take(8)->all();
        $hasEarlier = $invMonths->count() > 8;
        $cols = array_merge($shown, $hasEarlier ? ['earlier'] : []);

        $grid = [];
        foreach ($rows as $r) {
            $col = in_array($r->i_month, $shown, true) ? $r->i_month : 'earlier';
            $grid[$r->r_month][$col] = ($grid[$r->r_month][$col] ?? 0) + (float) $r->total;
        }

        $out = ['cols' => [], 'rows' => []];
        foreach ($cols as $c) {
            $out['cols'][] = ['key' => $c, 'label' => $c === 'earlier' ? 'Earlier' : Carbon::parse($c . '-01')->format('M Y')];
        }
        for ($m = $this->from->copy()->startOfMonth(); $m <= $this->to; $m->addMonth()) {
            $k = $m->format('Y-m');
            $cells = [];
            foreach ($cols as $c) {
                $cells[$c] = round($grid[$k][$c] ?? 0, 2);
            }
            $out['rows'][] = ['month' => $k, 'label' => $m->format('M Y'), 'cells' => $cells, 'total' => round(array_sum($cells), 2)];
        }

        return $out;
    }

    /** Query string that opens the Outstanding invoices page on the same months and office. */
    public function outstandingQuery(): array
    {
        [$a, $b] = $this->invoiceSpan();

        return ['period' => 'custom', 'from' => $a->toDateString(), 'to' => $b->toDateString()]
            + ($this->fieldIds ? ['field' => min($this->fieldIds)] : [])
            + ($this->clientType ? ['type' => $this->clientType] : []);
    }

    /* ------------------------------------------------------------------
     | Invoices for the window (By field office and its drill-down)
     |
     | Invoices are monthly, so "invoices for the selected dates" are the invoices
     | of the months the receipt window touches (as the Outstanding card and the
     | Accounts dashboard count them), or the invoice-month filter when one is set.
     | Paid / outstanding come from receipt_allocations.settled, the same source as
     | OutstandingInvoices and aged receivables, so billed = paid + outstanding and
     | every figure agrees with the Outstanding card. Balances are as of today.
     * ------------------------------------------------------------------ */

    /** [first day of first month, last day of last month] of the invoices reported. */
    public function invoiceSpan(): array
    {
        $from = ($this->invFrom ?? $this->from)->copy()->startOfMonth()->startOfDay();
        $to = ($this->invTo ?? $this->to)->copy()->endOfMonth()->startOfDay();
        if ($from->gt($to)) {
            $from = $to->copy()->startOfMonth(); // "Sep and earlier" with a later window: just that month
        }

        return [$from, $to];
    }

    /** Number of invoice months reported. */
    public function invoiceMonthCount(): int
    {
        [$a, $b] = $this->invoiceSpan();

        return (int) $a->copy()->startOfMonth()->diffInMonths($b->copy()->startOfMonth()) + 1;
    }

    /** "Nov 2026" or "Jul – Sep 2026". */
    public function invoiceMonthsLabel(): string
    {
        [$a, $b] = $this->invoiceSpan();
        $b = $b->copy()->startOfMonth();
        if ($a->equalTo($b)) {
            return $a->format('M Y');
        }

        return $a->year === $b->year ? $a->format('M') . ' – ' . $b->format('M Y') : $a->format('M Y') . ' – ' . $b->format('M Y');
    }

    /** Invoices in the span and scope, with s.settled (to date) and g.men (headcount billed). */
    private function invoiceBase()
    {
        [$a, $b] = $this->invoiceSpan();
        $settled = DB::table('receipt_allocations')->selectRaw('invoice_id, SUM(settled) as settled')->groupBy('invoice_id');
        $men = DB::table('invoice_data')->where('counts_as_guards', true)->selectRaw('invoice_id, SUM(quantity) as men')->groupBy('invoice_id');

        return DB::table('invoices')
            ->join('clients', 'clients.id', '=', 'invoices.client_id')
            ->leftJoinSub($settled, 's', 's.invoice_id', '=', 'invoices.id')
            ->leftJoinSub($men, 'g', 'g.invoice_id', '=', 'invoices.id')
            ->whereBetween('invoices.invoice_month', [$a->toDateString(), $b->toDateString()])
            ->when($this->fieldIds !== null, fn ($q) => $q->whereIn('clients.field_id', $this->fieldIds ?: [0]))
            ->tap(fn ($q) => ClientType::apply($q, $this->clientType));
    }

    private const INVOICE_SUMS_SQL = '
        COUNT(*) as inv_cnt,
        COALESCE(SUM(invoices.total), 0) as billed,
        COALESCE(SUM(g.men), 0) as men,
        SUM(CASE WHEN COALESCE(invoices.total, 0) - COALESCE(s.settled, 0) <= 0.004 THEN 1 ELSE 0 END) as paid_cnt,
        COALESCE(SUM(LEAST(COALESCE(s.settled, 0), COALESCE(invoices.total, 0))), 0) as paid_amt,
        SUM(CASE WHEN COALESCE(invoices.total, 0) - COALESCE(s.settled, 0) > 0.004 THEN 1 ELSE 0 END) as os_cnt,
        SUM(CASE WHEN COALESCE(invoices.total, 0) - COALESCE(s.settled, 0) > 0.004 AND COALESCE(s.settled, 0) > 0.004 THEN 1 ELSE 0 END) as part_cnt,
        COALESCE(SUM(GREATEST(COALESCE(invoices.total, 0) - COALESCE(s.settled, 0), 0)), 0) as os_amt';

    /** Invoice figures as plain numbers. */
    private static function invoiceFigures(?object $r): array
    {
        return [
            'invoices' => (int) ($r->inv_cnt ?? 0),
            'billed' => round((float) ($r->billed ?? 0), 2),
            'men' => round((float) ($r->men ?? 0), 2),
            'paid_cnt' => (int) ($r->paid_cnt ?? 0),
            'paid_amt' => round((float) ($r->paid_amt ?? 0), 2),
            'os_cnt' => (int) ($r->os_cnt ?? 0),
            'part_cnt' => (int) ($r->part_cnt ?? 0),
            'os_amt' => round((float) ($r->os_amt ?? 0), 2),
        ];
    }

    /**
     * By field office: receipts (count, received) and invoices (count, billed, paid,
     * outstanding) per office, including offices with invoices but no receipts.
     * Largest received first, then largest billed.
     */
    public function byFieldWithInvoices(): \Illuminate\Support\Collection
    {
        $inv = $this->invoiceBase()->leftJoin('fields', 'fields.id', '=', 'clients.field_id')
            ->selectRaw("fields.id as field_id, COALESCE(fields.name, 'No field office') as field_name, " . self::INVOICE_SUMS_SQL)
            ->groupBy('fields.id', 'fields.name')->get()->keyBy(fn ($r) => $r->field_id ?? 'none');

        $rows = [];
        foreach ($this->byField() as $r) {
            $k = $r->field_id ?? 'none';
            $rows[$k] = (object) (['field_id' => $r->field_id, 'field_name' => $r->field_name, 'cnt' => (int) $r->cnt, 'total' => (float) $r->total]
                + self::invoiceFigures($inv[$k] ?? null));
        }
        foreach ($inv as $k => $r) {
            $rows[$k] ??= (object) (['field_id' => $r->field_id, 'field_name' => $r->field_name, 'cnt' => 0, 'total' => 0.0] + self::invoiceFigures($r));
        }

        return collect(array_values($rows))->sortBy([['total', 'desc'], ['billed', 'desc']])->values();
    }

    /**
     * Field-office drill-down: one row per client with receipts in the window or
     * invoices in the span: receipts, received, invoices, men, billed, paid, outstanding,
     * and paid_on: the receipt dates that settled those invoices (paidOnDates).
     */
    public function fieldClientsWithInvoices(?int $fieldId, bool $withDetails = false): \Illuminate\Support\Collection
    {
        $inv = $this->invoiceBase()->where('clients.field_id', $fieldId)
            ->selectRaw('clients.id, clients.business_name, clients.name, clients.state_institution, ' . self::INVOICE_SUMS_SQL)
            ->groupBy('clients.id', 'clients.business_name', 'clients.name', 'clients.state_institution')->get()->keyBy('id');

        $rows = [];
        foreach ($this->fieldClients($fieldId) as $c) {
            $rows[$c->id] = ['id' => $c->id, 'business_name' => $c->business_name, 'name' => $c->name, 'client_type' => ClientType::of($c), 'entries' => (int) $c->cnt, 'total' => round((float) $c->total, 2)]
                + self::invoiceFigures($inv[$c->id] ?? null);
        }
        foreach ($inv as $id => $c) {
            $rows[$id] ??= ['id' => $c->id, 'business_name' => $c->business_name, 'name' => $c->name, 'client_type' => ClientType::of($c), 'entries' => 0, 'total' => 0.0] + self::invoiceFigures($c);
        }

        $paidOn = $this->paidOnDates($fieldId);
        $extra = $withDetails ? $this->clientDetails($fieldId) : [];

        return collect(array_values($rows))
            ->map(fn ($r) => $r + ['client' => $r['business_name'] ?: ($r['name'] ?: 'Client #' . $r['id']), 'status' => self::clientStatus($r), 'paid_on' => $paidOn[$r['id']] ?? []]
                + ($withDetails ? ($extra[$r['id']] ?? array_map(fn ($v) => is_array($v) ? '' : $v, self::noClientDetails())) : []))
            ->sortBy([['total', 'desc'], ['os_amt', 'desc'], ['client', 'asc']])->values();
    }

    /**
     * For the office sheets in Excel, per client: money received by each payment mode, the
     * payment details of those receipts (MoMo IDs, cheque numbers, transfer references, with
     * banks), and the invoices for the span with their invoice month.
     *
     * @return array<int, array>
     */
    private function clientDetails(?int $fieldId): array
    {
        $out = [];
        foreach ($this->receiptRows($fieldId) as $r) {
            $c = &$out[$r['client_id']];
            $c ??= self::noClientDetails();
            foreach (array_keys(self::MODES) as $mode) {
                $c[$mode] = round($c[$mode] + $r[$mode], 2);
            }
            foreach (self::paymentDetails($r) as $line) {
                $c['details'][] = $line;
            }
            unset($c);
        }

        [$a, $b] = $this->invoiceSpan();
        $invoices = DB::table('invoices')->join('clients', 'clients.id', '=', 'invoices.client_id')
            ->where('clients.field_id', $fieldId)
            ->whereBetween('invoices.invoice_month', [$a->toDateString(), $b->toDateString()])
            ->orderBy('invoices.invoice_month')->orderBy('invoices.id')
            ->get(['invoices.id', 'invoices.client_id', 'invoices.invoice_month']);
        foreach ($invoices as $i) {
            $out[$i->client_id] ??= self::noClientDetails();
            $out[$i->client_id]['invoice_list'][] = self::invoiceLabel((int) $i->id, $i->invoice_month);
        }

        foreach ($out as &$c) {
            $c['details'] = implode('; ', array_values(array_unique($c['details'])));
            $c['invoice_list'] = implode(', ', $c['invoice_list']);
        }

        return $out;
    }

    private static function noClientDetails(): array
    {
        return array_fill_keys(array_keys(self::MODES), 0.0) + ['details' => [], 'invoice_list' => []];
    }

    /**
     * Filters of the field-office drill-down. Every client is in exactly one group, so
     * the groups add up to the whole office:
     *   paid  - has invoices for the months and owes nothing on them
     *   owing - still owes on at least one of them (status "part" or "unpaid")
     *   none  - receipts in the window, but no invoices for the months
     */
    public const FIELD_CLIENT_FILTERS = [
        'paid' => 'Fully paid',
        'owing' => 'Owing',
        'none' => 'No invoices for these months',
    ];

    /** "paid", "part" (owes, something settled), "unpaid" (owes, nothing settled) or "none". */
    private static function clientStatus(array $r): string
    {
        if ($r['invoices'] === 0) {
            return 'none';
        }
        if ($r['os_cnt'] === 0) {
            return 'paid';
        }

        return $r['paid_amt'] > 0.004 ? 'part' : 'unpaid';
    }

    /** One group of fieldClientsWithInvoices(); owing clients largest balance first. */
    public static function filterFieldClients(\Illuminate\Support\Collection $rows, ?string $filter): \Illuminate\Support\Collection
    {
        return match ($filter) {
            'paid' => $rows->where('status', 'paid')->values(),
            'owing' => $rows->whereIn('status', ['part', 'unpaid'])->sortBy([['os_amt', 'desc'], ['client', 'asc']])->values(),
            'none' => $rows->where('status', 'none')->values(),
            default => $rows,
        };
    }

    /* ------------------------------------------------------------------
     | Receipt by receipt (field-office "Receipts" tab, Excel "Receipts" sheet)
     * ------------------------------------------------------------------ */

    /**
     * What each payment mode records besides the amount: mode => [receiptRows key => heading].
     * Cash and other have none.
     */
    public const MODE_DETAILS = [
        'momo' => ['momo_ref' => 'MoMo transaction ID', 'momo_into' => 'Into wallet'],
        'cheque' => ['cheque_bank' => "Client's bank", 'cheque_ref' => 'Cheque no.', 'cheque_into' => 'Banked into'],
        'transfer' => ['transfer_bank' => 'From bank', 'transfer_ref' => 'Reference', 'transfer_into' => 'Into account'],
    ];

    /** Payment modes: key => [label, column]. Together they make money received. */
    public const MODES = [
        'cash' => ['Cash', 'cash_amount'],
        'momo' => ['MoMo', 'momo_amount'],
        'cheque' => ['Cheque', 'cheque_amount'],
        'transfer' => ['Transfer', 'transfer_amount'],
        'other' => ['Other', 'other_payment_amnt'],
    ];

    /**
     * Every approved receipt in the window (one office; false = every office in scope;
     * null = clients without an office), oldest first:
     * date, number, office, client, collector, the invoices it paid, each payment mode
     * with its bank / reference, tax withheld, deductions and money received.
     *
     * @return \Illuminate\Support\Collection<int, array>
     */
    public function receiptRows(int|false|null $fieldId = false): \Illuminate\Support\Collection
    {
        $rows = $this->base()
            ->leftJoin('fields', 'fields.id', '=', 'clients.field_id')
            ->leftJoin('users', 'users.id', '=', 'receipts.user_id')
            ->leftJoin('banks as cheque_into', 'cheque_into.id', '=', 'receipts.cheque_to_bank_id')
            ->leftJoin('banks as transfer_into', 'transfer_into.id', '=', 'receipts.transfer_to_bank_id')
            ->leftJoin('banks as momo_into', 'momo_into.id', '=', 'receipts.momo_to_bank_id')
            ->when($fieldId !== false, fn ($q) => $q->where('clients.field_id', $fieldId))
            ->selectRaw(self::DATE_SQL . ' as receipt_date')
            ->addSelect([
                'receipts.id', 'receipts.invoice_id', 'receipts.status',
                'receipts.cash_amount', 'receipts.momo_amount', 'receipts.cheque_amount', 'receipts.transfer_amount', 'receipts.other_payment_amnt',
                'receipts.cheque_bank', 'receipts.cheque_reference', 'receipts.transfer_bank', 'receipts.transfer_reference',
                'receipts.momo_transactin_id', 'receipts.from as payer',
                'cheque_into.name as cheque_into', 'transfer_into.name as transfer_into', 'momo_into.name as momo_into',
                'receipts.wht_amount', 'receipts.vat7_value', 'receipts.dAmount',
                'invoices.invoice_month', 'clients.id as client_id', 'clients.business_name', 'clients.name as client_name', 'clients.state_institution',
                'fields.id as field_id', 'fields.name as field_name', 'users.name as collector',
            ])
            ->orderByRaw(self::DATE_SQL)->orderBy('receipts.id')
            ->get();

        $invoices = $this->invoicesPaidBy($rows->pluck('id')->all());

        return $rows->map(function ($r) use ($invoices) {
            $paid = $invoices[$r->id] ?? ($r->invoice_id ? [['id' => (int) $r->invoice_id, 'month' => $r->invoice_month]] : []);
            $row = [
                'id' => (int) $r->id,
                'no' => receipt_no($r->id),
                'date' => substr((string) $r->receipt_date, 0, 10),
                'field_id' => $r->field_id !== null ? (int) $r->field_id : null,
                'office' => $r->field_name ?? 'No field office',
                'client_id' => $r->client_id !== null ? (int) $r->client_id : null,
                'client' => $r->business_name ?: ($r->client_name ?: ($r->client_id ? 'Client #' . $r->client_id : '—')),
                'collector' => $r->collector ?? '',
                'client_type' => ClientType::of($r),
                'invoices' => implode(', ', array_map(fn ($i) => self::invoiceLabel($i['id'], $i['month']), $paid)),
                'invoice_nos' => implode(', ', array_map(fn ($i) => invoice_no($i['id']), $paid)),
                'invoice_months' => implode(', ', array_unique(array_map(fn ($i) => $i['month'] ? Carbon::parse($i['month'])->format('M Y') : '', $paid))),
                'status' => $r->status === 'completed' ? 'Full' : ($r->status === 'uncompleted' ? 'Part' : (string) $r->status),
                'payer' => (string) $r->payer,
                'cheque_bank' => (string) $r->cheque_bank,           // the client's bank
                'cheque_ref' => (string) $r->cheque_reference,       // cheque number
                'cheque_into' => (string) $r->cheque_into,           // our account it was banked into
                'transfer_bank' => (string) $r->transfer_bank,       // bank it came from
                'transfer_ref' => (string) $r->transfer_reference,
                'transfer_into' => (string) $r->transfer_into,       // our account it went into
                'momo_ref' => (string) $r->momo_transactin_id,       // MoMo transaction ID
                'momo_into' => (string) $r->momo_into,               // our MoMo wallet
                'wht' => round((float) $r->wht_amount, 2),
                'vat' => round((float) $r->vat7_value, 2),
                'deductions' => round((float) $r->dAmount, 2),
            ];
            $received = 0.0;
            $modes = [];
            foreach (self::MODES as $key => [, $col]) {
                $row[$key] = round((float) $r->{$col}, 2);
                $received += $row[$key];
                if ($row[$key] > 0.004) {
                    $modes[] = $key;
                }
            }
            $row['received'] = round($received, 2);
            $row['modes'] = $modes;
            $row['details'] = implode('; ', self::paymentDetails($row));

            return $row;
        });
    }

    /**
     * Count and total per payment mode over receipt rows (a receipt split over two modes
     * counts once in each, with that part's amount).
     *
     * @param iterable<array> $rows receiptRows()
     * @return array<string, array{label: string, cnt: int, total: float}>
     */
    public static function modeSummary(iterable $rows): array
    {
        $out = [];
        foreach (self::MODES as $key => [$label]) {
            $out[$key] = ['label' => $label, 'cnt' => 0, 'total' => 0.0];
        }
        foreach ($rows as $r) {
            foreach (self::MODES as $key => $_) {
                if (($r[$key] ?? 0) > 0.004) {
                    $out[$key]['cnt']++;
                    $out[$key]['total'] += $r[$key];
                }
            }
        }
        foreach ($out as &$m) {
            $m['total'] = round($m['total'], 2);
        }

        return $out;
    }

    /** "FWSSi12 (Nov 2026)": invoice number and its invoice month (the invoice date). */
    public static function invoiceLabel(int $id, $month): string
    {
        return invoice_no($id) . ($month ? ' (' . Carbon::parse($month)->format('M Y') . ')' : '');
    }

    /** "Cheque CHQ-12 · GCB → Ecobank Main": one line per non-cash mode a receipt used. */
    public static function paymentDetails(array $r): array
    {
        $lines = [];
        foreach ([
            'momo' => ['MoMo', 'momo_ref', null, 'momo_into'],
            'cheque' => ['Cheque', 'cheque_ref', 'cheque_bank', 'cheque_into'],
            'transfer' => ['Transfer', 'transfer_ref', 'transfer_bank', 'transfer_into'],
        ] as $mode => [$label, $ref, $from, $into]) {
            if (($r[$mode] ?? 0) <= 0.004) {
                continue;
            }
            $path = implode(' → ', array_filter([$from ? ($r[$from] ?? '') : '', $r[$into] ?? '']));
            $lines[] = $label . (($r[$ref] ?? '') !== '' ? ' ' . $r[$ref] : '') . ($path !== '' ? ' · ' . $path : '');
        }

        return $lines;
    }

    /** receipt id => [[id, month], ...]: the invoices each receipt paid (receipt_allocations). */
    private function invoicesPaidBy(array $receiptIds): array
    {
        $out = [];
        foreach (array_chunk($receiptIds, 1000) as $chunk) {
            $rows = DB::table('receipt_allocations')
                ->leftJoin('invoices', 'invoices.id', '=', 'receipt_allocations.invoice_id')
                ->whereIn('receipt_allocations.receipt_id', $chunk)
                ->orderBy('invoices.invoice_month')->orderBy('receipt_allocations.invoice_id')
                ->get(['receipt_allocations.receipt_id', 'receipt_allocations.invoice_id', 'invoices.invoice_month']);
            foreach ($rows as $a) {
                $list = &$out[$a->receipt_id];
                $list ??= [];
                if (! in_array((int) $a->invoice_id, array_column($list, 'id'), true)) {
                    $list[] = ['id' => (int) $a->invoice_id, 'month' => $a->invoice_month];
                }
                unset($list);
            }
        }

        return $out;
    }

    /**
     * When each client's invoices for the span were paid: client id => receipt dates
     * (oldest first) of the approved receipts that settled them. A date can be before the
     * window: an invoice for these months may have been paid earlier.
     *
     * @return array<int, list<string>>
     */
    public function paidOnDates(?int $fieldId): array
    {
        [$a, $b] = $this->invoiceSpan();
        $rows = DB::table('receipt_allocations')
            ->join('receipts', 'receipts.id', '=', 'receipt_allocations.receipt_id')
            ->join('invoices', 'invoices.id', '=', 'receipt_allocations.invoice_id')
            ->join('clients', 'clients.id', '=', 'invoices.client_id')
            ->where('clients.field_id', $fieldId)
            ->where('receipts.ho_status', 'approved')
            ->where('receipt_allocations.settled', '>', 0)
            ->whereBetween('invoices.invoice_month', [$a->toDateString(), $b->toDateString()])
            ->selectRaw('clients.id as client_id, ' . self::DATE_SQL . ' as paid_on')
            ->distinct()->get();

        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->client_id][] = substr((string) $r->paid_on, 0, 10);
        }
        foreach ($out as &$dates) {
            $dates = array_values(array_unique($dates));
            sort($dates);
        }

        return $out;
    }

    /* ------------------------------------------------------------------
     | Drill-downs (same window, same scope, same money definition)
     * ------------------------------------------------------------------ */

    public function fieldClients(?int $fieldId)
    {
        return $this->base()->where('clients.field_id', $fieldId)
            ->selectRaw('clients.id, clients.business_name, clients.name, clients.state_institution, COUNT(*) as cnt, SUM(' . self::RECEIVED_SQL . ') as total')
            ->groupBy('clients.id', 'clients.business_name', 'clients.name', 'clients.state_institution')->orderByDesc('total')->get();
    }

    public function clientCollectors(int $clientId)
    {
        return $this->base()->where('receipts.client_id', $clientId)->leftJoin('users', 'users.id', '=', 'receipts.user_id')
            ->selectRaw("users.id, COALESCE(users.name, 'Unknown') as name, COUNT(*) as cnt, SUM(" . self::RECEIVED_SQL . ') as total')
            ->groupBy('users.id', 'users.name')->orderByDesc('total')->get();
    }

    public function collectorClients(int $userId)
    {
        return $this->base()->where('receipts.user_id', $userId)
            ->selectRaw('clients.id, clients.business_name, clients.name, clients.state_institution, COUNT(*) as cnt, SUM(' . self::RECEIVED_SQL . ') as total')
            ->groupBy('clients.id', 'clients.business_name', 'clients.name', 'clients.state_institution')->orderByDesc('total')->get();
    }
}

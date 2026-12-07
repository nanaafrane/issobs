<x-sales-dashboard>

    @section('side_nav')
        @include('partials.receipt_side_nav')
    @endsection

    @section('css')
    <style>
        .rep-kpi { display:block; height:100%; border-radius:10px; padding:.9rem 1.1rem; background:#fff; border:1px solid #e5e7eb; color:inherit; }
        .rep-kpi .label { font-size:.72rem; letter-spacing:.04em; text-transform:uppercase; color:#6b7280; }
        .rep-kpi .value { font-size:1.45rem; font-weight:700; line-height:1.3; font-variant-numeric:tabular-nums; }
        .rep-kpi .sub { font-size:.82rem; color:#6b7280; }
        a.rep-kpi:hover { border-color:#696cff; box-shadow:0 0 0 2px rgba(105,108,255,.15); }
        .rep-kpi .progress { height:4px; margin-top:.45rem; }
        .rep-card { border-radius:12px; border:1px solid #e5e7eb; box-shadow:none; }
        .rep-card .card-header { background:#fff; border-bottom:1px solid #eef0f3; font-weight:600; padding:.8rem 1.1rem; }
        .rep-card .card-header .meta { font-weight:400; font-size:.8rem; color:#6b7280; }
        .rep-card .table > :not(caption) > * > * { padding:.45rem .9rem; }
        .rep-card .table thead th { font-size:.72rem; color:#6b7280; letter-spacing:.03em; }
        .rep-facts { font-size:.82rem; color:#6b7280; }
        .rep-facts span + span::before { content:"·"; margin:0 .5rem; color:#cbd5e1; }
        .rep-facts strong { color:#374151; font-weight:600; }
        .rcpt-timing-bar { display:flex; height:.55rem; border-radius:4px; overflow:hidden; background:#f1f5f9; }
        .rcpt-timing-bar span { display:block; height:100%; }
        .rcpt-timing-bar span + span { border-left:1px solid #fff; }
        .rcpt-swatch { display:inline-block; width:.6rem; height:.6rem; border-radius:2px; margin-right:.3rem; vertical-align:0; }
        .rcpt-matrix td, .rcpt-matrix th, .rep-num { white-space:nowrap; font-variant-numeric:tabular-nums; }
        .rcpt-drill-row { cursor:pointer; }
        .rep-chip { display:inline-flex; align-items:center; gap:.35rem; padding:.15rem .6rem; border-radius:999px; background:#eef2ff; color:#4338ca; font-size:.8rem; }
        .rep-chip a { color:inherit; text-decoration:none; font-weight:700; }
        button.rep-kpi { width:100%; text-align:left; cursor:pointer; }
        button.rep-kpi:hover { border-color:#696cff; }
        button.rep-kpi.is-active { border-color:#696cff; box-shadow:0 0 0 2px rgba(105,108,255,.25); background:#f8f8ff; }
        button.rep-kpi:disabled { opacity:.55; cursor:default; }
        button.rep-kpi:disabled:hover { border-color:#e5e7eb; }
        button.rep-kpi .hint { font-size:.72rem; color:#696cff; }
        #rcpt-details-filters .btn .count { opacity:.7; margin-left:.25rem; }
        .rcpt-status { display:inline-block; padding:.05rem .45rem; border-radius:999px; font-size:.72rem; font-weight:600; }
        .rcpt-status.paid { background:#dcfce7; color:#166534; } .rcpt-status.part { background:#fef3c7; color:#92400e; }
        #rcpt-details-table > :not(caption) > * > * { padding:.45rem .6rem; }
        #rcpt-details-table thead th { font-size:.72rem; white-space:nowrap; }
        .rcpt-status.unpaid { background:#fee2e2; color:#991b1b; } .rcpt-status.none { background:#f1f5f9; color:#475569; }
        @media (max-width: 575.98px) { .rep-kpi { padding:.7rem .9rem; } .rep-kpi .value { font-size:1.25rem; } }
    </style>
    @endsection

    @section('content')
    @php
        $Str = \Illuminate\Support\Str::class;
        $ghs = fn ($v) => 'GH₵ ' . number_format((float) $v, 2);
        $n = fn ($v) => number_format((float) $v, 2); // table cells: the currency is in the column header
        $pct = fn ($part, $whole) => (float) $whole > 0 ? number_format($part / $whole * 100, 1) . '%' : '–';
        // Change vs the previous window; receipts going UP is good (green).
        $delta = function ($cur, $prev) {
            $cur = (float) $cur; $prev = (float) $prev;
            if ($prev == 0.0) {
                return $cur > 0 ? '<span class="text-muted">nothing in the previous period</span>' : '';
            }
            $c = ($cur - $prev) / $prev * 100;
            $cls = abs($c) < 0.05 ? 'text-muted' : ($c > 0 ? 'text-success' : 'text-danger');
            return '<span class="' . $cls . '">' . ($c > 0 ? '▲ +' : '▼ ') . number_format($c, 1) . '%</span> vs previous';
        };
        $t = $totals;
        $methods = ['Cash' => $t->cash, 'MoMo' => $t->momo, 'Cheque' => $t->cheque, 'Transfer' => $t->transfer, 'Other' => $t->other];
        $methodColors = ['#10b981', '#06b6d4', '#f59e0b', '#6366f1', '#94a3b8'];
        $periodWord = $period === 'custom' ? $report->days . '-day period' : strtolower(\App\Support\ReceiptReport::PERIODS[$period]) . ' period';
        $reportUrl = fn (array $over = []) => url('receipt-report') . '?' . http_build_query(array_merge($report->query(false), $over));
        $osUrl = fn (array $over = []) => route('invoices.outstanding', $report->outstandingQuery() + $over);
        $invMonths = $report->invoiceMonthsLabel();
        $menLabel = $report->invoiceMonthCount() > 1 ? 'Men (summed over ' . $report->invoiceMonthCount() . ' months)' : 'Men';
        // Office totals: the invoice side of the headline (invoiced / outstanding) comes from here.
        $fs = [
            'cnt' => $byField->sum('cnt'), 'total' => $byField->sum('total'),
            'invoices' => $byField->sum('invoices'), 'billed' => $byField->sum('billed'), 'men' => $byField->sum('men'),
            'paid_cnt' => $byField->sum('paid_cnt'), 'paid_amt' => $byField->sum('paid_amt'),
            'os_cnt' => $byField->sum('os_cnt'), 'part_cnt' => $byField->sum('part_cnt'), 'os_amt' => $byField->sum('os_amt'),
        ];
        $paidPct = $fs['billed'] > 0 ? min(100, $fs['paid_amt'] / $fs['billed'] * 100) : 0;
        $dates = '<span class="meta">' . e($report->label()) . '</span>';
    @endphp
    <div class="container-xxl flex-grow-1 container-p-y">

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h4 class="mb-0"><i class="bx bx-bar-chart-alt-2"></i> Receipts report</h4>
            <x-client-type-filter :counts="$typeCounts" class="ms-lg-auto" />
            <a href="{{ url('receipt-report') . '?' . http_build_query($report->query() + ['export' => 'xlsx']) }}" class="btn btn-sm btn-success"
               title="Field office details for every office (all together, then one sheet each), every receipt with its payment details, and a sheet per payment mode, for the dates shown">
                <i class="bx bx-spreadsheet me-1"></i> Download Excel
            </a>
        </div>

        {{-- Filters: period + quick ranges on one line; invoice months tucked behind a toggle --}}
        <form method="GET" action="{{ url('receipt-report') }}" id="rcpt-window" class="mb-2">
            <div class="row g-2 align-items-end">
                @include('partials.period_picker', ['id' => 'rcpt', 'period' => $period, 'anchor' => $anchor, 'from' => $from, 'to' => $to])
                <div class="col-auto" data-calendar-group="range" @if($period !== 'custom') hidden @endif>
                    <button type="submit" class="btn btn-sm btn-dark">Show</button>
                </div>
                @php $presets = ['last7' => 'Last 7 days', 'last30' => 'Last 30 days', 'month' => 'This month', 'lastmonth' => 'Last month', 'quarter' => 'This quarter', 'year' => 'This year']; @endphp
                <div class="col-auto d-none d-md-block">
                    <div class="btn-group btn-group-sm" role="group" aria-label="Quick ranges">
                        @foreach($presets as $key => $label)
                            <button type="button" class="btn btn-outline-secondary js-rcpt-preset" data-preset="{{ $key }}">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="col-auto d-md-none">
                    <label class="visually-hidden" for="rcpt-preset-select">Quick range</label>
                    <select id="rcpt-preset-select" class="form-select form-select-sm">
                        <option value="">Quick range…</option>
                        @foreach($presets as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div class="col-auto">
                    <button type="button" class="btn btn-sm {{ $report->hasInvoiceFilter() ? 'btn-primary' : 'btn-outline-primary' }}" data-bs-toggle="collapse" data-bs-target="#rcpt-inv-filter" aria-expanded="false" aria-controls="rcpt-inv-filter">
                        <i class="bx bx-filter-alt me-1"></i>Invoice months
                    </button>
                </div>
            </div>
            <div class="collapse" id="rcpt-inv-filter">
                <div class="row g-2 align-items-end mt-1">
                    <div class="col-auto">
                        <label class="form-label small mb-0" for="rcpt-inv-from">Only receipts that paid invoices from</label>
                        <input type="month" name="inv_from" id="rcpt-inv-from" value="{{ $report->invFrom?->format('Y-m') }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-auto">
                        <label class="form-label small mb-0" for="rcpt-inv-to">to</label>
                        <input type="month" name="inv_to" id="rcpt-inv-to" value="{{ $report->invTo?->format('Y-m') }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-auto"><button type="submit" class="btn btn-sm btn-dark">Apply</button></div>
                    <div class="col-auto small text-muted pb-1">Leave either end empty for "and earlier" / "onwards".</div>
                </div>
            </div>
        </form>
        <div class="d-flex flex-wrap align-items-center gap-2 small text-muted mb-3">
            <span>Receipts dated <strong class="text-body">{{ $report->label() }}</strong> ({{ $report->days }} {{ $Str::plural('day', $report->days) }}), compared with {{ $previous->label() }}</span>
            @if($report->hasInvoiceFilter())
                <span class="rep-chip">Invoice months: {{ $report->invoiceFilterLabel() }} <a href="{{ $reportUrl() }}" title="Remove the invoice-month filter" aria-label="Remove the invoice-month filter">×</a></span>
            @endif
            @if($period === 'custom' && $report->days >= \App\Support\ReceiptReport::MAX_RANGE_DAYS)
                <span class="text-warning">Ranges are limited to {{ \App\Support\ReceiptReport::MAX_RANGE_DAYS }} days.</span>
            @endif
        </div>

        {{-- Headline: money in, and where the invoices of the period stand --}}
        <div class="row g-3 mb-2">
            <div class="col-lg-3 col-sm-6"><div class="rep-kpi">
                <div class="label">Money received</div>
                <div class="value">{{ $ghs($t->received) }}</div>
                <div class="sub">{!! $delta($t->received, $prevTotals->received) !!}</div>
                @unless($report->clientType)<x-client-type-split :split="$typeSplit" key="received" money />@endunless
            </div></div>
            <div class="col-lg-3 col-sm-6"><div class="rep-kpi">
                <div class="label">Receipts</div>
                <div class="value">{{ number_format($t->cnt) }}</div>
                <div class="sub">{{ number_format($t->clients) }} {{ $Str::plural('client', (int) $t->clients) }} · {!! $delta($t->cnt, $prevTotals->cnt) !!}</div>
            </div></div>
            <div class="col-lg-3 col-sm-6"><div class="rep-kpi" title="Invoices for {{ $invMonths }}; paid = settled to date">
                <div class="label">Invoiced · {{ $invMonths }}</div>
                <div class="value">{{ $ghs($fs['billed']) }}</div>
                <div class="sub">{{ number_format($fs['invoices']) }} {{ $Str::plural('invoice', $fs['invoices']) }} · {{ number_format($fs['men']) }} men · <span class="text-success">{{ number_format($paidPct, 1) }}% paid</span></div>
                <div class="progress"><div class="progress-bar bg-success" style="width: {{ round($paidPct, 1) }}%"></div></div>
            </div></div>
            <div class="col-lg-3 col-sm-6"><a href="{{ $osUrl() }}" class="rep-kpi" title="Open the outstanding invoices list (with Excel download)">
                <div class="label">Outstanding · {{ $invMonths }}</div>
                <div class="value {{ $fs['os_amt'] > 0 ? 'text-danger' : '' }}">{{ $ghs($fs['os_amt']) }}</div>
                <div class="sub">{{ number_format($fs['os_cnt']) }} {{ $Str::plural('invoice', $fs['os_cnt']) }}, {{ number_format($fs['part_cnt']) }} part paid · <span class="text-primary">View list →</span></div>
            </a></div>
        </div>

        {{-- Secondary figures as one line instead of more tiles --}}
        <div class="rep-facts mb-3">
            <span>Avg per receipt <strong>{{ $ghs($t->avg) }}</strong></span>
            <span>Tax withheld <strong>{{ $ghs($t->wht + $t->vat) }}</strong>@if($t->vat > 0) (WHT {{ $ghs($t->wht) }}, VAT {{ $ghs($t->vat) }})@endif</span>
            @if($t->deductions > 0)<span>Deductions <strong>{{ $ghs($t->deductions) }}</strong></span>@endif
            <span title="received + tax withheld + deductions">Cleared off invoices <strong>{{ $ghs($t->settled) }}</strong></span>
            @if($projection)<span title="average of the previous 4 {{ $periodWord }}s">Projected next {{ $periodWord }} <strong>{{ $ghs($projection['value']) }}</strong></span>@endif
        </div>

        @if($pending->cnt)
        <div class="alert alert-warning py-2 small mb-4">
            <i class="bx bx-time-five"></i>
            <strong>{{ $pending->cnt }} {{ $Str::plural('receipt', $pending->cnt) }} ({{ $ghs($pending->received) }})</strong> {{ $pending->cnt === 1 ? 'is' : 'are' }} awaiting head-office approval and not counted in this report.
        </div>
        @else
        <div class="mb-4"></div>
        @endif

        {{-- By field office: receipts in the window next to the period's invoices --}}
        <div class="card rep-card mb-4">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>By field office {!! $dates !!}</span>
                <span class="meta">Invoices for {{ $invMonths }}, balances as of today · <a href="{{ $osUrl() }}">Outstanding list &amp; Excel →</a></span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0 rcpt-matrix">
                    <thead>
                        <tr>
                            <th rowspan="2" class="align-bottom">Office</th>
                            <th colspan="3" class="text-center border-start">Receipts</th>
                            <th colspan="7" class="text-center border-start">Invoices · {{ $invMonths }}</th>
                        </tr>
                        <tr>
                            <th class="text-end border-start">Count</th><th class="text-end">GH₵</th><th class="text-end">Share</th>
                            <th class="text-end border-start">Count</th><th class="text-end" title="{{ $menLabel }}">Men</th><th class="text-end">Billed GH₵</th>
                            <th class="text-end" title="Invoices fully paid">Paid</th><th class="text-end">Paid GH₵</th><th class="text-end" title="Invoices not fully paid">Owing</th><th class="text-end">Outstanding GH₵</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($byField as $row)
                        <tr @if($row->field_id) class="rcpt-drill-row" data-type="field" data-field-id="{{ $row->field_id }}" title="Show {{ $row->field_name }}'s clients" @endif>
                            <td>{{ $row->field_name }}</td>
                            <td class="text-end border-start">{{ number_format($row->cnt) }}</td>
                            <td class="text-end">{{ $n($row->total) }}</td>
                            <td class="text-end text-muted">{{ $pct($row->total, $t->received) }}</td>
                            <td class="text-end border-start">{{ number_format($row->invoices) }}</td>
                            <td class="text-end">{{ number_format($row->men) }}</td>
                            <td class="text-end">{{ $n($row->billed) }}</td>
                            <td class="text-end">{{ number_format($row->paid_cnt) }}</td>
                            <td class="text-end text-success">{{ $n($row->paid_amt) }}</td>
                            <td class="text-end" title="{{ $row->part_cnt }} part paid, {{ $row->os_cnt - $row->part_cnt }} unpaid">{{ number_format($row->os_cnt) }}</td>
                            <td class="text-end {{ $row->os_amt > 0 ? 'text-danger' : '' }}">{{ $n($row->os_amt) }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="11" class="text-muted text-center py-3">No receipts or invoices in this period.</td></tr>
                        @endforelse
                    </tbody>
                    @if($byField->count() > 1)
                    <tfoot><tr class="fw-semibold">
                        <td>Total</td>
                        <td class="text-end border-start">{{ number_format($fs['cnt']) }}</td><td class="text-end">{{ $n($fs['total']) }}</td><td></td>
                        <td class="text-end border-start">{{ number_format($fs['invoices']) }}</td><td class="text-end">{{ number_format($fs['men']) }}</td><td class="text-end">{{ $n($fs['billed']) }}</td>
                        <td class="text-end">{{ number_format($fs['paid_cnt']) }}</td><td class="text-end">{{ $n($fs['paid_amt']) }}</td>
                        <td class="text-end">{{ number_format($fs['os_cnt']) }}</td><td class="text-end">{{ $n($fs['os_amt']) }}</td>
                    </tr></tfoot>
                    @endif
                </table>
            </div>
            <div class="card-body py-2 small text-muted">
                Click an office for its clients. Paid = settled to date (cash + tax withheld + deductions), so Billed = Paid + Outstanding.
            </div>
        </div>

        {{-- Which invoice months were paid in this period, and how late --}}
        @php
            $timingTotal = array_sum(array_column($timing, 'total'));
            $bar = function (array $parts, float $total) {
                if ($total <= 0) return '';
                $html = '<div class="rcpt-timing-bar" role="img" aria-label="Payment timing">';
                foreach (\App\Support\ReceiptReport::TIMING as $key => [$label, $color]) {
                    $v = $parts[$key] ?? 0;
                    if ($v > 0) {
                        $p = $v / $total * 100;
                        $html .= '<span style="width:' . round($p, 2) . '%;background:' . $color . '" title="' . e($label) . ': GH₵ ' . number_format($v, 2) . ' (' . number_format($p, 1) . '%)"></span>';
                    }
                }
                return $html . '</div>';
            };
        @endphp
        <div class="card rep-card mb-4">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>Paid for which invoice month {!! $dates !!}</span>
                @if($timingTotal > 0)
                <span class="meta d-flex flex-wrap gap-3" title="Receipt month compared with invoice month">
                    @foreach($timing as $tm)
                        @if($tm['total'] > 0)
                            <span><span class="rcpt-swatch" style="background:{{ $tm['color'] }}"></span>{{ $tm['label'] }} <strong class="text-body">{{ $pct($tm['total'], $timingTotal) }}</strong></span>
                        @endif
                    @endforeach
                </span>
                @endif
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0 align-middle rcpt-matrix">
                    <thead><tr>
                        <th>Invoice month</th><th class="text-end">Invoices</th><th class="text-end">Clients</th><th class="text-end">Receipts</th>
                        <th class="text-end">Received GH₵</th><th class="text-end">Share</th><th style="min-width:9rem">Timing</th>
                    </tr></thead>
                    <tbody>
                    @forelse($byInvoiceMonth as $row)
                        <tr>
                            <td>
                                @if($row['month'])
                                    <a href="{{ $reportUrl(['inv_from' => $row['month'], 'inv_to' => $row['month']]) }}" title="Only receipts for {{ $row['label'] }} invoices">{{ $row['label'] }}</a>
                                @else
                                    <span class="text-muted">{{ $row['label'] }}</span>
                                @endif
                            </td>
                            <td class="text-end">{{ $row['invoices'] }}</td>
                            <td class="text-end">{{ $row['clients'] }}</td>
                            <td class="text-end">{{ $row['cnt'] }}</td>
                            <td class="text-end">{{ $n($row['total']) }}</td>
                            <td class="text-end text-muted">{{ $pct($row['total'], $t->received) }}</td>
                            <td>{!! $bar($row['timing'], $row['total']) !!}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-muted text-center py-3">No receipts in this period.</td></tr>
                    @endforelse
                    </tbody>
                    @if(count($byInvoiceMonth) > 1)
                    <tfoot><tr class="fw-semibold">
                        <td>Total</td><td class="text-end">{{ array_sum(array_column($byInvoiceMonth, 'invoices')) }}</td><td></td>
                        <td class="text-end">{{ array_sum(array_column($byInvoiceMonth, 'cnt')) }}</td>
                        <td class="text-end">{{ $n(array_sum(array_column($byInvoiceMonth, 'total'))) }}</td><td></td><td></td>
                    </tr></tfoot>
                    @endif
                </table>
            </div>
            <div class="card-body py-2 small text-muted">Click a month to see only the receipts that paid its invoices.</div>
        </div>

        @if($matrix)
        {{-- Receipt month x invoice month --}}
        <div class="card rep-card mb-4">
            <div class="card-header">Each month's receipts, by the invoice month they paid <span class="meta">GH₵, rounded</span></div>
            <div class="table-responsive">
                <table class="table table-sm mb-0 rcpt-matrix">
                    <thead><tr>
                        <th>Received in</th>
                        @foreach($matrix['cols'] as $c)<th class="text-end">{{ $c['label'] }}</th>@endforeach
                        <th class="text-end">Total</th>
                    </tr></thead>
                    <tbody>
                    @php $matrixMax = max(1, collect($matrix['rows'])->flatMap(fn ($r) => array_values($r['cells']))->max()); @endphp
                    @foreach($matrix['rows'] as $r)
                        <tr>
                            <th class="fw-normal">{{ $r['label'] }}</th>
                            @foreach($matrix['cols'] as $c)
                                @php $v = $r['cells'][$c['key']]; @endphp
                                <td class="text-end" @if($v > 0) style="background:rgba(14,165,164,{{ round(0.08 + 0.5 * $v / $matrixMax, 3) }})" @endif>{{ $v > 0 ? number_format($v, 0) : '' }}</td>
                            @endforeach
                            <td class="text-end fw-semibold">{{ $r['total'] > 0 ? number_format($r['total'], 0) : '' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-body py-2 small text-muted">Across a row: which invoices a month's money paid. Down a column: when an invoice month was collected.</div>
        </div>
        @endif

        <div class="row g-3 mb-4">
            <div class="col-lg-8">
                <div class="card rep-card h-100">
                    <div class="card-header">Receipts trend <span class="meta">by {{ $trend['bucket'] }}</span></div>
                    <div class="card-body pt-2 pb-0"><div id="rcpt-trend-chart"></div></div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card rep-card h-100">
                    <div class="card-header">By payment method</div>
                    <div class="card-body pt-2">
                        <div id="rcpt-method-chart"></div>
                        <table class="table table-sm table-borderless mb-2">
                            @foreach($methods as $label => $amount)
                                @if($amount > 0)
                                <tr>
                                    <td class="ps-0"><span class="rcpt-swatch rounded-circle" style="background:{{ $methodColors[$loop->index] }}"></span>{{ $label }}</td>
                                    <td class="text-end rep-num">{{ $ghs($amount) }}</td>
                                    <td class="text-end text-muted pe-0 rep-num">{{ $pct($amount, $t->received) }}</td>
                                </tr>
                                @endif
                            @endforeach
                        </table>
                        <div class="small text-muted border-top pt-2">
                            <strong class="text-body">{{ number_format($t->full_cnt) }}</strong> full payments ({{ $ghs($t->full_amount) }}) ·
                            <strong class="text-body">{{ number_format($t->part_cnt) }}</strong> part ({{ $ghs($t->part_amount) }})
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-3">
            @foreach([
                ['Top 10 clients', 'Client', $topClients, 'client'],
                ['Top 10 collectors', 'Collector', $topCollectors, 'collector'],
            ] as [$title, $col, $rows, $type])
            <div class="col-lg-6">
                <div class="card rep-card h-100">
                    <div class="card-header">{{ $title }} <span class="meta">by money received · {{ $report->label() }}</span></div>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0 rcpt-matrix">
                            <thead><tr><th>{{ $col }}</th><th class="text-end">Receipts</th><th class="text-end">Received GH₵</th><th class="text-end">Share</th></tr></thead>
                            <tbody>
                                @forelse($rows as $row)
                                @php $name = $type === 'client' ? ($row->business_name ?: $row->name) : $row->name; @endphp
                                <tr @if($row->id) class="rcpt-drill-row" data-type="{{ $type }}" data-{{ $type }}-id="{{ $row->id }}" title="Show the breakdown" @endif>
                                    <td>{{ $name }}@if($type === 'client')<x-client-type-badge :client="$row" />@endif</td><td class="text-end">{{ $row->cnt }}</td><td class="text-end">{{ $n($row->total) }}</td><td class="text-end text-muted">{{ $pct($row->total, $t->received) }}</td>
                                </tr>
                                @empty
                                <tr><td colspan="4" class="text-muted text-center py-3">No receipts in this period.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            @endforeach
        </div>

        <p class="small text-muted mb-0">
            Only receipts approved by head office are counted. Money received is cash + MoMo + cheque + transfer + other, dated by the receipt date{{ $t->undated ? ' (' . (int) $t->undated . ' without one ' . ((int) $t->undated === 1 ? 'is' : 'are') . ' dated by when ' . ((int) $t->undated === 1 ? 'it was' : 'they were') . ' entered)' : '' }}.
            Click any row for its breakdown.
        </p>

    </div>
    @endsection

    @section('scripts')
    <script src="{{asset('vendor/libs/apex-charts/apexcharts.js')}}"></script>
    <script>
        const trend = @json($trend);
        const reportPeriod = @json($period);
        const reportQuery = @json($report->query());
        const methodLabels = ['Cash', 'MoMo', 'Cheque', 'Transfer', 'Other'];
        const methodValues = @json(array_map('floatval', array_values($methods)));
        const fmtMoney = v => Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        function renderReceiptCharts() {
            new ApexCharts(document.querySelector('#rcpt-trend-chart'), {
                chart: { type: trend.labels.length > 1 ? 'area' : 'bar', height: 330, toolbar: { show: false }, parentHeightOffset: 0 },
                grid: { borderColor: '#eef0f3', strokeDashArray: 3 },
                series: [{ name: 'Received (GH₵)', data: trend.values }],
                xaxis: { categories: trend.labels, labels: { rotate: -45, hideOverlappingLabels: true } },
                yaxis: { labels: { formatter: v => Intl.NumberFormat(undefined, { notation: 'compact' }).format(v) } },
                dataLabels: { enabled: false },
                colors: ['#0ea5a4'],
                stroke: { curve: 'smooth', width: 2 },
                tooltip: { y: { formatter: (v, o) => 'GH₵ ' + fmtMoney(v) + ' · ' + trend.counts[o.dataPointIndex] + ' receipt(s)' } },
            }).render();

            if (methodValues.some(v => v > 0)) {
                new ApexCharts(document.querySelector('#rcpt-method-chart'), {
                    chart: { type: 'donut', height: 190 },
                    series: methodValues,
                    labels: methodLabels,
                    colors: @json($methodColors),
                    legend: { show: false },   // the list under the chart is the legend
                    dataLabels: { enabled: false },
                    plotOptions: { pie: { donut: { size: '68%', labels: { show: true, name: { fontSize: '12px', offsetY: -2 }, value: { fontSize: '15px', fontWeight: 600, offsetY: 4 }, total: { show: true, label: 'Received', fontSize: '12px', formatter: () => 'GH₵ ' + Intl.NumberFormat(undefined, { notation: 'compact', maximumFractionDigits: 1 }).format(methodValues.reduce((a, b) => a + b, 0)) } } } } },
                    tooltip: { y: { formatter: v => 'GH₵ ' + fmtMoney(v) } },
                }).render();
            } else {
                document.querySelector('#rcpt-method-chart').innerHTML = '<div class="text-muted p-4">No receipts in this period.</div>';
            }
        }
        if (window.ApexCharts) { renderReceiptCharts(); }
        else { // vendor asset missing: fall back to the CDN
            const s = document.createElement('script');
            s.src = 'https://cdnjs.cloudflare.com/ajax/libs/apexcharts/3.54.1/apexcharts.min.js';
            s.onload = renderReceiptCharts;
            document.head.appendChild(s);
        }

        // Date-range presets and the optional invoice-month filter.
        (function () {
            const form = document.getElementById('rcpt-window');
            const fromEl = document.getElementById('rcpt-from'), toEl = document.getElementById('rcpt-to');
            const pad = n => String(n).padStart(2, '0');
            const ymd = d => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); // local date, never UTC

            // Leave empty invoice-month fields out of the URL (they are optional).
            const dropEmpty = () => ['rcpt-inv-from', 'rcpt-inv-to'].forEach(id => {
                const el = document.getElementById(id);
                if (el) el.disabled = !el.value;
            });
            form.addEventListener('submit', dropEmpty);        // the Show / Apply buttons
            window.addEventListener('pageshow', () => ['rcpt-inv-from', 'rcpt-inv-to'].forEach(id => { // back button restores the page
                const el = document.getElementById(id); if (el) el.disabled = false;
            }));
            const go = () => { dropEmpty(); form.submit(); };   // automatic submits below

            // Period list, month / date / range calendars: partials.period_picker.

            const PRESETS = {
                last7:     n => [new Date(n.getFullYear(), n.getMonth(), n.getDate() - 6), n],
                last30:    n => [new Date(n.getFullYear(), n.getMonth(), n.getDate() - 29), n],
                month:     n => [new Date(n.getFullYear(), n.getMonth(), 1), new Date(n.getFullYear(), n.getMonth() + 1, 0)],
                lastmonth: n => [new Date(n.getFullYear(), n.getMonth() - 1, 1), new Date(n.getFullYear(), n.getMonth(), 0)],
                quarter:   n => { const q = Math.floor(n.getMonth() / 3) * 3; return [new Date(n.getFullYear(), q, 1), new Date(n.getFullYear(), q + 3, 0)]; },
                year:      n => [new Date(n.getFullYear(), 0, 1), new Date(n.getFullYear(), 11, 31)],
            };
            // A quick range always becomes a date range, whatever period is selected.
            const applyPreset = key => {
                if (!PRESETS[key]) return;
                const [a, b] = PRESETS[key](new Date());
                const sel = document.getElementById('rcpt-period');
                sel.value = 'custom';
                form.querySelectorAll('[data-calendar-group]').forEach(g => {
                    const on = g.dataset.calendarGroup === 'range';
                    g.hidden = !on;
                    g.querySelectorAll('input').forEach(i => { i.disabled = !on; });
                });
                fromEl.value = ymd(a); toEl.value = ymd(b);
                go();
            };
            form.querySelectorAll('.js-rcpt-preset').forEach(btn => btn.addEventListener('click', () => applyPreset(btn.dataset.preset)));
            const presetSelect = document.getElementById('rcpt-preset-select'); // small screens
            if (presetSelect) presetSelect.addEventListener('change', e => { e.stopPropagation(); applyPreset(presetSelect.value); });
        })();

        // (status donut removed) status summary is shown as KPI cards above

        // Drilldown modal: click a row in "By Field Office", "Top 10 Clients"
        // or "Top 10 Collectors" to fetch a grouped breakdown for that
        // entity, scoped to the same period/anchor as the report above.
        const reportDates = @json($report->label());
        const reportInvoiceMonths = @json($report->invoiceMonthsLabel());
        const reportInvoiceFilter = @json($report->hasInvoiceFilter() ? $report->invoiceFilterLabel() : null);
        const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const fmtInt = v => Number(v || 0).toLocaleString();
        const plural = (n, word) => `${fmtInt(n)} ${word}${Number(n) === 1 ? '' : 's'}`;

        const rcptModalEl = document.createElement('div');
        rcptModalEl.innerHTML = `
        <div class="modal fade" id="rcpt-details-modal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header flex-column align-items-start gap-1">
                        <div class="d-flex w-100 justify-content-between align-items-start">
                            <h5 class="modal-title" id="rcpt-details-title">Details</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="small text-muted" id="rcpt-details-dates"></div>
                    </div>
                    <div class="modal-body">
                        <div id="rcpt-details-loading" class="text-center py-3">Loading…</div>
                        <div id="rcpt-details-body" class="d-none">
                            <ul class="nav nav-tabs mb-3 d-none" id="rcpt-details-tabs" role="tablist">
                                <li class="nav-item" role="presentation"><button type="button" class="nav-link active" data-tab="clients" role="tab" aria-selected="true"><i class="bx bx-group me-1"></i>Clients</button></li>
                                <li class="nav-item" role="presentation"><button type="button" class="nav-link" data-tab="receipts" role="tab" aria-selected="false"><i class="bx bx-receipt me-1"></i>Receipts by payment mode</button></li>
                            </ul>
                            <div class="row g-2 mb-3" id="rcpt-details-kpis"></div>
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <div class="btn-group btn-group-sm d-none" role="group" aria-label="Filter clients" id="rcpt-details-filters"></div>
                                    <div class="d-none" id="rcpt-details-day-wrap">
                                        <label class="visually-hidden" for="rcpt-details-day">Receipt date</label>
                                        <select class="form-select form-select-sm" id="rcpt-details-day" style="min-width:11rem"></select>
                                    </div>
                                    <div class="small text-muted" id="rcpt-details-summary"></div>
                                </div>
                                <button type="button" class="btn btn-success btn-sm" id="rcpt-details-export" disabled>
                                    <i class="bx bx-spreadsheet me-1"></i> Export Excel
                                </button>
                            </div>
                            <div class="table-responsive border rounded">
                                <table class="table table-sm table-hover mb-0 rcpt-matrix" id="rcpt-details-table">
                                    <thead class="table-light"><tr id="rcpt-details-table-head"></tr></thead>
                                    <tbody id="rcpt-details-rows"></tbody>
                                    <tfoot id="rcpt-details-foot" class="fw-semibold"></tfoot>
                                </table>
                            </div>
                            <div class="small text-muted mt-2 d-none" id="rcpt-details-note"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>`;
        document.body.appendChild(rcptModalEl);
        let rcptExportName = 'Details';
        let rcptExportUrl = null; // set for the field-office drill-down: a real .xlsx from the server

        document.getElementById('rcpt-details-export').addEventListener('click', function () {
            if (rcptExportUrl) {
                window.location.href = rcptExportUrl;
                return;
            }
            const table = document.getElementById('rcpt-details-table');
            const dates = document.getElementById('rcpt-details-dates').textContent;
            const workbook = '<html><head><meta charset="utf-8"></head><body><h3>'
                + esc(rcptExportName) + '</h3><p>' + esc(dates) + '</p>'
                + table.outerHTML + '</body></html>';
            const file = new Blob(['﻿', workbook], { type: 'application/vnd.ms-excel' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(file);
            link.download = rcptExportName.replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '') + '-receipts.xls';
            link.click();
            URL.revokeObjectURL(link.href);
        });

        function renderRcptModalTable(headers, rows, footer) {
            const head = document.getElementById('rcpt-details-table-head');
            const body = document.getElementById('rcpt-details-rows');
            const foot = document.getElementById('rcpt-details-foot');
            head.innerHTML = '';
            headers.forEach((header, index) => {
                const cell = document.createElement('th');
                const h = typeof header === 'object' ? header : { text: header, cls: index > 0 ? 'text-end' : '' };
                cell.textContent = h.text;
                cell.className = h.cls || '';
                head.appendChild(cell);
            });
            body.innerHTML = '';
            foot.innerHTML = '';
            if (!rows.length) {
                body.innerHTML = `<tr><td colspan="${headers.length}" class="text-center text-muted py-3">Nothing in this period.</td></tr>`;
                return false;
            }
            const addRow = (parent, values) => {
                const row = document.createElement('tr');
                values.forEach((value, index) => {
                    const cell = document.createElement('td');
                    if (value !== null && typeof value === 'object') { // { html } for a badge, { text, cls }
                        if (value.html !== undefined) cell.innerHTML = value.html; else cell.textContent = value.text;
                        cell.className = value.cls || '';
                    } else {
                        cell.textContent = value;
                        if (index > 0) cell.className = 'text-end';
                    }
                    row.appendChild(cell);
                });
                parent.appendChild(row);
            };
            rows.forEach(values => addRow(body, values));
            if (footer) addRow(foot, footer);
            return true;
        }

        function renderRcptKpis(cards) {
            document.getElementById('rcpt-details-kpis').innerHTML = cards.map(c => {
                const body = `<div class="label">${esc(c.label)}</div>
                    <div class="fw-bold fs-5 ${c.cls || ''}">${esc(c.value)}</div>
                    <div class="sub">${esc(c.sub)}</div>${c.filter ? `<div class="hint">${esc(c.hint)}</div>` : ''}`;
                return c.filter
                    ? `<div class="col-lg col-6"><button type="button" class="rep-kpi py-2 js-rcpt-kpi-filter" data-filter="${c.filter}" aria-pressed="false" title="${esc(c.hint)}">${body}</button></div>`
                    : `<div class="col-lg col-6"><div class="rep-kpi py-2">${body}</div></div>`;
            }).join('');
        }

        // Field-office drill-down: one status per client, so the filters never overlap
        // and add up to the whole office (ReceiptReport::FIELD_CLIENT_FILTERS).
        const FIELD_FILTERS = { paid: 'Fully paid', owing: 'Owing', none: 'No invoices' };
        const STATUS_BADGE = { paid: 'Fully paid', part: 'Part paid', unpaid: 'Unpaid', none: 'No invoices' };
        const inFilter = (c, f) => !f || (f === 'owing' ? (c.status === 'part' || c.status === 'unpaid') : c.status === f);
        let fieldState = null; // { clients, months, filter, baseExportUrl }

        function setFieldFilter(filter) {
            if (!fieldState) return;
            fieldState.filter = fieldState.filter === filter ? null : filter; // clicking the active filter again shows all
            renderFieldTable();
        }

        function renderFieldTable() {
            const { clients, months, filter } = fieldState;
            let rows = clients.filter(c => inFilter(c, filter));
            if (filter === 'owing') rows = rows.slice().sort((a, b) => b.os_amt - a.os_amt || String(a.client).localeCompare(String(b.client)));
            const sum = k => rows.reduce((a, c) => a + (Number(c[k]) || 0), 0);
            const t = {
                entries: sum('entries'), total: sum('total'), invoices: sum('invoices'), men: sum('men'), billed: sum('billed'),
                paid_cnt: sum('paid_cnt'), paid_amt: sum('paid_amt'), os_cnt: sum('os_cnt'), os_amt: sum('os_amt'),
            };

            // Filter buttons: All + each group that has clients.
            const counts = { '': clients.length };
            Object.keys(FIELD_FILTERS).forEach(f => { counts[f] = clients.filter(c => inFilter(c, f)).length; });
            const bar = document.getElementById('rcpt-details-filters');
            bar.innerHTML = [['', 'All'], ...Object.entries(FIELD_FILTERS)]
                .filter(([f]) => f === '' || counts[f] > 0)
                .map(([f, label]) => `<button type="button" class="btn ${((filter || '') === f) ? 'btn-primary' : 'btn-outline-primary'}" data-filter="${f}" aria-pressed="${(filter || '') === f}">${esc(label)}<span class="count">${counts[f]}</span></button>`)
                .join('');
            bar.classList.remove('d-none');
            bar.querySelectorAll('button').forEach(btn => btn.addEventListener('click', () => {
                fieldState.filter = btn.dataset.filter || null;
                renderFieldTable();
            }));
            document.querySelectorAll('.js-rcpt-kpi-filter').forEach(card => {
                const on = card.dataset.filter === filter;
                card.classList.toggle('is-active', on);
                card.setAttribute('aria-pressed', on ? 'true' : 'false');
            });

            document.getElementById('rcpt-details-summary').textContent = (filter
                ? `${rows.length} of ${plural(clients.length, 'client')}` + (filter === 'owing' ? ' · largest balance first' : '')
                : plural(clients.length, 'client')) + ' · amounts in GH₵';

            // Excel follows the filter.
            rcptExportUrl = fieldState.baseExportUrl + (filter ? '&filter=' + encodeURIComponent(filter) : '');
            const exportNode = document.getElementById('rcpt-details-export');
            exportNode.innerHTML = '<i class="bx bx-spreadsheet me-1"></i> Export Excel' + (filter ? ' (' + esc(FIELD_FILTERS[filter]) + ')' : '');

            const menLabel = months > 1 ? `Men (Σ ${months} mo)` : 'Men';
            const num = v => ({ text: v, cls: 'text-end' });
            exportNode.disabled = !renderRcptModalTable(
                ['Client', { text: 'Status', cls: '' }, 'Receipts', 'Received', 'Invoices', menLabel, 'Billed', 'Paid #', 'Paid', 'Owing #', 'Outstanding', { text: 'Paid on', cls: '' }],
                rows.map(c => [withType(c.client || c.business_name || c.name || '–', c.client_type),
                    { html: `<span class="rcpt-status ${esc(c.status)}">${esc(STATUS_BADGE[c.status] || '')}</span>` },
                    num(fmtInt(c.entries)), num(fmtMoney(c.total)), num(fmtInt(c.invoices)), num(fmtInt(c.men)), num(fmtMoney(c.billed)),
                    num(fmtInt(c.paid_cnt)), { text: fmtMoney(c.paid_amt), cls: 'text-end text-success' },
                    num(fmtInt(c.os_cnt)), { text: fmtMoney(c.os_amt), cls: 'text-end' + (c.os_amt > 0 ? ' text-danger' : '') },
                    paidOnCell(c.paid_on)]),
                [`Total (${plural(rows.length, 'client')})`, '', num(fmtInt(t.entries)), num(fmtMoney(t.total)), num(fmtInt(t.invoices)), num(fmtInt(t.men)),
                    num(fmtMoney(t.billed)), num(fmtInt(t.paid_cnt)), num(fmtMoney(t.paid_amt)), num(fmtInt(t.os_cnt)), num(fmtMoney(t.os_amt)), '']
            );
            if (!rows.length) exportNode.disabled = true;
        }

        // "Paid on": receipt dates that settled the client's invoices; the first three, then "+N".
        // Client name with a "State" badge for state institutions.
        const withType = (name, type) => ({ html: esc(name) + (type === 'state' ? ' <span class="badge bg-label-danger" title="State institution">State</span>' : ''), cls: '' });
        const fmtDay = d => new Date(d + 'T00:00:00').toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
        function paidOnCell(dates) {
            const list = Array.isArray(dates) ? dates : [];
            if (!list.length) return { text: '–', cls: 'text-muted' };
            const shown = list.slice(0, 3).map(fmtDay).join(', ') + (list.length > 3 ? ` +${list.length - 3} more` : '');
            return { html: `<span class="small text-nowrap" title="${esc(list.map(fmtDay).join(', '))}">${esc(shown)}</span>`, cls: '' };
        }

        // Field-office "Receipts by payment mode" tab: every receipt, a card per payment mode
        // (count and total) to switch between them, and a day picker. Loaded on first open.
        const MODE_LABELS = { cash: 'Cash', momo: 'MoMo', cheque: 'Cheque', transfer: 'Transfer', other: 'Other' };
        const MODE_DETAILS = @json(\App\Support\ReceiptReport::MODE_DETAILS); // mode => { key: heading }
        // One line per non-cash mode used: "Cheque CHQ-12 · GCB → Ecobank Main".
        function paymentDetails(r) {
            const parts = [];
            if (r.momo > 0.004) parts.push(['MoMo', r.momo_ref, '', r.momo_into]);
            if (r.cheque > 0.004) parts.push(['Cheque', r.cheque_ref, r.cheque_bank, r.cheque_into]);
            if (r.transfer > 0.004) parts.push(['Transfer', r.transfer_ref, r.transfer_bank, r.transfer_into]);
            return parts.map(([m, ref, from, into]) => m + (ref ? ' ' + ref : '') + ((from || into) ? ' · ' + [from, into].filter(Boolean).join(' → ') : '')).join('\n');
        }
        function setDetailsTab(tab) {
            if (!fieldState) return;
            fieldState.tab = tab;
            document.querySelectorAll('#rcpt-details-tabs [data-tab]').forEach(b => {
                const on = b.dataset.tab === tab;
                b.classList.toggle('active', on);
                b.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            document.getElementById('rcpt-details-day-wrap').classList.toggle('d-none', tab !== 'receipts');
            if (tab === 'clients') {
                document.getElementById('rcpt-details-day-wrap').classList.add('d-none');
                renderFieldKpis();
                renderFieldTable();
                document.getElementById('rcpt-details-note').classList.remove('d-none');
                return;
            }
            document.getElementById('rcpt-details-filters').classList.add('d-none');
            document.getElementById('rcpt-details-note').classList.add('d-none');
            if (fieldState.receipts) { renderReceiptsTab(); return; }
            document.getElementById('rcpt-details-kpis').innerHTML = '';
            document.getElementById('rcpt-details-summary').textContent = 'Loading receipts…';
            renderRcptModalTable(['Receipts'], []);
            document.getElementById('rcpt-details-export').disabled = true;
            fetch(fieldState.receiptsUrl, { headers: { 'Accept': 'application/json' } })
                .then(r => { if (!r.ok) throw new Error(r.status); return r.json(); })
                .then(data => {
                    if (!fieldState) return;
                    fieldState.receipts = Array.isArray(data.receipts) ? data.receipts : [];
                    fieldState.days = Array.isArray(data.days) ? data.days : [];
                    const day = document.getElementById('rcpt-details-day');
                    day.innerHTML = '<option value="">All dates</option>'
                        + fieldState.days.map(d => `<option value="${esc(d)}">${esc(fmtDay(d))}</option>`).join('');
                    if (fieldState.tab === 'receipts') renderReceiptsTab();
                })
                .catch(() => { document.getElementById('rcpt-details-summary').textContent = 'Unable to load the receipts.'; });
        }

        function renderReceiptsTab() {
            const { day } = fieldState;
            const all = fieldState.receipts.filter(r => !day || r.date === day);      // the day decides the cards' figures
            // A mode with nothing on the chosen day falls back to all modes.
            if (fieldState.mode && !all.some(r => (Number(r[fieldState.mode]) || 0) > 0.004)) fieldState.mode = null;
            const mode = fieldState.mode;
            const rows = mode ? all.filter(r => (Number(r[mode]) || 0) > 0.004) : all;

            // Cards: All + each payment mode used (count, total), click to switch.
            const cards = [{ key: '', label: 'All modes', cnt: all.length, total: all.reduce((a, r) => a + (Number(r.received) || 0), 0) }];
            Object.entries(MODE_LABELS).forEach(([k, label]) => {
                const these = all.filter(r => (Number(r[k]) || 0) > 0.004);
                if (these.length || k !== 'other') cards.push({ key: k, label, cnt: these.length, total: these.reduce((a, r) => a + (Number(r[k]) || 0), 0) });
            });
            document.getElementById('rcpt-details-kpis').innerHTML = cards.map(c => {
                const on = (mode || '') === c.key;
                return `<div class="col-lg col-4"><button type="button" class="rep-kpi py-2 js-rcpt-mode${on ? ' is-active' : ''}" data-mode="${c.key}" aria-pressed="${on}" ${c.cnt ? '' : 'disabled'}>
                    <div class="label">${esc(c.label)}</div>
                    <div class="fw-bold fs-5">GH₵ ${esc(fmtMoney(c.total))}</div>
                    <div class="sub">${esc(plural(c.cnt, 'receipt'))}</div></button></div>`;
            }).join('');
            document.querySelectorAll('.js-rcpt-mode').forEach(b => b.addEventListener('click', () => {
                fieldState.mode = b.dataset.mode || null;
                renderReceiptsTab();
            }));

            const total = rows.reduce((a, r) => a + (Number(mode ? r[mode] : r.received) || 0), 0);
            document.getElementById('rcpt-details-summary').textContent = `${plural(rows.length, 'receipt')}`
                + (mode ? ` paid by ${MODE_LABELS[mode]}` : '') + (day ? ` on ${fmtDay(day)}` : '') + ` · GH₵ ${fmtMoney(total)}`;

            const q = new URLSearchParams({ export: 'xlsx' });
            if (mode) q.set('mode', mode);
            if (day) q.set('day', day);
            rcptExportUrl = fieldState.receiptsUrl + '&' + q.toString();
            const exportNode = document.getElementById('rcpt-details-export');
            exportNode.innerHTML = '<i class="bx bx-spreadsheet me-1"></i> Export Excel' + (mode ? ' (' + esc(MODE_LABELS[mode]) + ')' : '');

            const num = v => ({ text: v, cls: 'text-end' });
            const base = r => [{ text: fmtDay(r.date), cls: 'text-nowrap' }, { text: r.no, cls: 'text-nowrap' }, withType(r.client, r.client_type), { text: r.invoices || '–', cls: 'small' }];
            const baseHead = [{ text: 'Date', cls: '' }, { text: 'Receipt', cls: '' }, { text: 'Client', cls: '' }, { text: 'Invoices paid', cls: '' }];
            let head, body, foot;
            if (!mode) {
                const used = Object.keys(MODE_LABELS).filter(k => all.some(r => (Number(r[k]) || 0) > 0.004));
                const anyDetails = rows.some(r => paymentDetails(r));
                head = [...baseHead, ...used.map(k => MODE_LABELS[k]), 'Received', ...(anyDetails ? [{ text: 'Payment details', cls: '' }] : [])];
                body = rows.map(r => [...base(r), ...used.map(k => num((Number(r[k]) || 0) > 0.004 ? fmtMoney(r[k]) : '')), num(fmtMoney(r.received)),
                    ...(anyDetails ? [{ html: esc(paymentDetails(r) || '–').replace(/\n/g, '<br>'), cls: 'small text-nowrap' }] : [])]);
                foot = [`Total (${plural(rows.length, 'receipt')})`, '', '', '', ...used.map(k => num(fmtMoney(rows.reduce((a, r) => a + (Number(r[k]) || 0), 0)))), num(fmtMoney(total)),
                    ...(anyDetails ? [''] : [])];
            } else {
                const details = Object.entries(MODE_DETAILS[mode] || {}); // [key, heading]
                head = [...baseHead, MODE_LABELS[mode], ...details.map(([, h]) => ({ text: h, cls: '' })), { text: 'Payer', cls: '' }, 'Whole receipt', { text: 'Collector', cls: '' }];
                body = rows.map(r => [...base(r), num(fmtMoney(r[mode])),
                    ...details.map(([k]) => ({ text: r[k] || '–', cls: 'text-nowrap' })),
                    { text: r.payer || '–', cls: '' },
                    { text: fmtMoney(r.received), cls: 'text-end text-muted' }, { text: r.collector || '–', cls: '' }]);
                foot = [`Total (${plural(rows.length, 'receipt')})`, '', '', '', num(fmtMoney(total)), ...details.map(() => ''), '',
                    { text: fmtMoney(rows.reduce((a, r) => a + (Number(r.received) || 0), 0)), cls: 'text-end text-muted' }, ''];
            }
            exportNode.disabled = !renderRcptModalTable(head, body, foot);
        }

        document.getElementById('rcpt-details-tabs').addEventListener('click', e => {
            const b = e.target.closest('[data-tab]');
            if (b) setDetailsTab(b.dataset.tab);
        });
        document.getElementById('rcpt-details-day').addEventListener('change', e => {
            if (!fieldState) return;
            fieldState.day = e.target.value || null;
            renderReceiptsTab();
        });

        function renderFieldDetails(data, exportUrl) {
            const clients = Array.isArray(data.clients) ? data.clients : [];
            const sum = k => clients.reduce((a, c) => a + (Number(c[k]) || 0), 0);
            const t = {
                entries: sum('entries'), total: sum('total'), invoices: sum('invoices'), men: sum('men'), billed: sum('billed'),
                paid_cnt: sum('paid_cnt'), paid_amt: sum('paid_amt'), os_cnt: sum('os_cnt'), part_cnt: sum('part_cnt'), os_amt: sum('os_amt'),
            };
            const months = Number(data.invoice_month_count) || 1;
            const paidClients = clients.filter(c => inFilter(c, 'paid')).length;
            const owingClients = clients.filter(c => inFilter(c, 'owing')).length;

            const kpis = [
                { label: 'Receipts', value: 'GH₵ ' + fmtMoney(t.total), sub: plural(t.entries, 'receipt') },
                { label: 'Invoices', value: 'GH₵ ' + fmtMoney(t.billed), sub: plural(t.invoices, 'invoice') },
                { label: 'Men', value: fmtInt(t.men), sub: months > 1 ? `≈ ${fmtInt(Math.round(t.men / months))} a month over ${months} months` : 'on these invoices' },
                { label: 'Paid', value: 'GH₵ ' + fmtMoney(t.paid_amt), sub: `${fmtInt(t.paid_cnt)} invoices fully paid`, cls: 'text-success',
                  filter: paidClients ? 'paid' : null, hint: `Show the ${plural(paidClients, 'client')} fully paid` },
                { label: 'Outstanding', value: 'GH₵ ' + fmtMoney(t.os_amt), sub: `${plural(t.os_cnt, 'invoice')} (${fmtInt(t.part_cnt)} part paid)`, cls: t.os_amt > 0 ? 'text-danger' : '',
                  filter: owingClients ? 'owing' : null, hint: `Show the ${plural(owingClients, 'client')} owing` },
            ];

            const note = document.getElementById('rcpt-details-note');
            note.textContent = 'Paid # = invoices fully settled; Paid = settled to date on these invoices (cash + tax withheld + deductions), so Billed = Paid + Outstanding.'
                + ' A client is Fully paid when it owes nothing on these invoices, Owing when it still owes on any of them.'
                + (months > 1 ? ` Men are summed over the ${months} invoice months.` : '')
                + ' Paid on = the dates of the receipts that paid these invoices (they can be before the dates above).';
            note.classList.remove('d-none');

            fieldState = { clients, months, filter: null, baseExportUrl: exportUrl, kpis,
                tab: 'clients', receiptsUrl: exportUrl.replace('/details?', '/receipt-details?').replace(/&export=xlsx$/, ''),
                receipts: null, days: [], mode: null, day: null };
            document.getElementById('rcpt-details-tabs').classList.remove('d-none');
            renderFieldKpis();
            renderFieldTable();
            return clients.length > 0;
        }

        function renderFieldKpis() {
            renderRcptKpis(fieldState.kpis);
            document.querySelectorAll('.js-rcpt-kpi-filter').forEach(card => card.addEventListener('click', () => setFieldFilter(card.dataset.filter)));
        }

        function showRcptDetails(type, key, displayName) {
            const title = type === 'field' ? 'Field Office Details'
                : type === 'client' ? 'Client Details'
                : type === 'collector' ? 'Collector Details'
                : 'Details';
            const titleNode = document.getElementById('rcpt-details-title');
            const datesNode = document.getElementById('rcpt-details-dates');
            const loadingNode = document.getElementById('rcpt-details-loading');
            const bodyNode = document.getElementById('rcpt-details-body');
            const summaryNode = document.getElementById('rcpt-details-summary');
            const exportNode = document.getElementById('rcpt-details-export');

            titleNode.textContent = title + (displayName ? ' — ' + displayName : '');
            datesNode.textContent = 'Receipts dated ' + reportDates
                + (reportInvoiceFilter ? ' that paid ' + reportInvoiceFilter : '')
                + (type === 'field' ? ' · Invoices for ' + reportInvoiceMonths + ' (balances as of today)' : '');
            loadingNode.style.display = '';
            bodyNode.classList.add('d-none');
            summaryNode.textContent = '';
            document.getElementById('rcpt-details-kpis').innerHTML = '';
            document.getElementById('rcpt-details-note').classList.add('d-none');
            exportNode.disabled = true;
            exportNode.innerHTML = '<i class="bx bx-spreadsheet me-1"></i> Export Excel';
            document.getElementById('rcpt-details-filters').classList.add('d-none');
            document.getElementById('rcpt-details-day-wrap').classList.add('d-none');
            document.getElementById('rcpt-details-day').innerHTML = '';
            const tabs = document.getElementById('rcpt-details-tabs');
            tabs.classList.add('d-none');
            tabs.querySelectorAll('[data-tab]').forEach(b => { const on = b.dataset.tab === 'clients'; b.classList.toggle('active', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
            fieldState = null;
            rcptExportName = (displayName || title) + ' ' + reportDates;
            rcptExportUrl = null;

            let url;
            if (type === 'field') url = `/receipt/field/${encodeURIComponent(key)}/details`;
            else if (type === 'client') url = `/receipt/client/${encodeURIComponent(key)}/details`;
            else if (type === 'collector') url = `/receipt/collector/${encodeURIComponent(key)}/details`;
            else return;

            url += '?' + new URLSearchParams(reportQuery).toString(); // same window as the report (period+date, or from+to)

            fetch(url, { headers: { 'Accept': 'application/json' } })
                .then(r => r.json())
                .then(data => {
                    loadingNode.style.display = 'none';
                    bodyNode.classList.remove('d-none');

                    if (type === 'field') {
                        exportNode.disabled = !renderFieldDetails(data, url + '&export=xlsx');
                    } else if (type === 'client') {
                        const collectors = Array.isArray(data.collectors) ? data.collectors : [];
                        const total = collectors.reduce((sum, c) => sum + (Number(c.total) || 0), 0);
                        const entries = collectors.reduce((sum, c) => sum + (Number(c.entries) || 0), 0);
                        summaryNode.textContent = `${plural(collectors.length, 'collector')} · ${plural(entries, 'receipt')} · GH₵ ${fmtMoney(total)} total`;
                        exportNode.disabled = !renderRcptModalTable(['Collector', 'Receipts', 'Total (GH₵)'],
                            collectors.map(c => [c.name || '–', Number(c.entries) || 0, fmtMoney(c.total)]),
                            ['Total', entries, fmtMoney(total)]);
                    } else if (type === 'collector') {
                        const clients = Array.isArray(data.clients) ? data.clients : [];
                        const total = clients.reduce((sum, c) => sum + (Number(c.total) || 0), 0);
                        const entries = clients.reduce((sum, c) => sum + (Number(c.entries) || 0), 0);
                        summaryNode.textContent = `${plural(clients.length, 'client')} · ${plural(entries, 'receipt')} · GH₵ ${fmtMoney(total)} total`;
                        exportNode.disabled = !renderRcptModalTable(['Client', 'Receipts', 'Total (GH₵)'],
                            clients.map(c => [c.business_name || c.name || '–', Number(c.entries) || 0, fmtMoney(c.total)]),
                            ['Total', entries, fmtMoney(total)]);
                    }
                })
                .catch(() => {
                    loadingNode.style.display = 'none';
                    bodyNode.classList.remove('d-none');
                    summaryNode.textContent = 'Unable to load drill-down data.';
                    renderRcptModalTable(['Details'], []);
                });

            if (window.bootstrap && typeof bootstrap.Modal === 'function') {
                const el = document.getElementById('rcpt-details-modal');
                const m = bootstrap.Modal.getOrCreateInstance ? bootstrap.Modal.getOrCreateInstance(el) : new bootstrap.Modal(el);
                m.show();
            } else {
                const el = document.getElementById('rcpt-details-modal');
                el.classList.add('show');
                el.style.display = 'block';
            }
        }

        document.addEventListener('click', function (ev) {
            const row = ev.target.closest('.rcpt-drill-row');
            if (!row) return;
            const type = row.dataset.type;
            let key;
            if (type === 'field') key = row.dataset.fieldId;
            else if (type === 'client') key = row.dataset.clientId;
            else if (type === 'collector') key = row.dataset.collectorId;
            else return;
            const displayName = row.querySelector('td') ? row.querySelector('td').textContent.trim() : null;
            showRcptDetails(type, key, displayName);
        });
    </script>
    @endsection

</x-sales-dashboard>
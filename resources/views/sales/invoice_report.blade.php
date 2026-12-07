<x-sales-dashboard>

    @section('side_nav')
        @include('partials.receipt_side_nav')
    @endsection

    @section('css')
    <style>
        .rep-kpi { border-radius: 10px; padding: 1rem 1.2rem; background:#fff; border:1px solid #e5e7eb; display:flex; flex-direction:column; align-items:center; justify-content:center; text-align:center; gap:.25rem; }
        .rep-kpi .value { font-size: 1.5rem; font-weight: 700; }
        .rep-kpi .pct { font-size: 1.25rem; font-weight: 800; color: #111827; }
        .rep-kpi .sub { font-size: .85rem; color: #6b7280; }
        a.rep-kpi:hover { border-color: #696cff; box-shadow: 0 0 0 2px rgba(105,108,255,.15); }
        .rep-card { border-radius: 12px; border: 1px solid #e5e7eb; }
        .rep-card .card-header { background: #f9fafb; border-bottom: 1px solid #e5e7eb; font-weight: 600; }
    </style>
    @endsection
    
    @section('content')
    <div class="container-xxl flex-grow-1 container-p-y">

        <div class="row mb-4">
            <div class="col-12 d-flex flex-wrap gap-2 justify-content-between align-items-center">
                <h3 class="mb-0"><i class="bx bx-bar-chart-alt-2"></i> Invoices Reports</h3>
                <x-client-type-filter :counts="$typeCounts" />
            </div>
        </div>

        @php
            $officeOpts = $ctx->officeOptions();
            $osUrl = fn (array $over = []) => route('invoices.outstanding', $ctx->query() + $over);
            $ghs = fn ($v) => 'GH₵ ' . number_format((float) $v, 2);
        @endphp
        <form method="GET" action="{{ url('invoice-report') }}" class="row g-2 align-items-end mb-2" id="inv-window">
            @include('partials.period_picker', ['id' => 'inv', 'period' => $period, 'anchor' => $anchor, 'from' => $from, 'to' => $to])
            <div class="col-auto" data-calendar-group="range" @if($period !== 'custom') hidden @endif>
                <button type="submit" class="btn btn-sm btn-dark">Show</button>
            </div>
            @if($officeOpts->count() > 1)
            <div class="col-auto">
                <label class="form-label small mb-0" for="inv-field">Office</label>
                <select name="field" id="inv-field" class="form-select form-select-sm" onchange="this.form.requestSubmit ? this.form.requestSubmit() : this.form.submit()">
                    <option value="">{{ $ctx->allowedIds === null ? 'All offices' : 'All my offices' }}</option>
                    @foreach($officeOpts as $o)
                        <option value="{{ $o->id }}" @selected($ctx->fieldId === (int) $o->id)>{{ $o->parent_field_id ? '— ' : '' }}{{ $o->name }}</option>
                    @endforeach
                </select>
            </div>
            @endif
        </form>
        <div class="text-muted small mb-4">
            {{ $ctx->label() }} · invoices for <strong>{{ $months }}</strong> (invoices are monthly: a period shows the months it touches) · {{ $ctx->scopeLabel() }}
        </div>

        <div class="row g-3 mb-4">
            <div class="col-lg-3 col-6"><div class="rep-kpi"><small class="text-muted">TOTAL INVOICED</small><div class="value">GH&#x20B5; {{ number_format($total,2) }}</div>@unless($ctx->clientType)<x-client-type-split :split="$typeSplit" key="total" money />@endunless</div></div>
            <div class="col-lg-3 col-6"><div class="rep-kpi"><small class="text-muted">INVOICES</small><div class="value">{{ $count }}</div>@unless($ctx->clientType)<x-client-type-split :split="$typeSplit" />@endunless</div></div>
            <div class="col-lg-3 col-6"><div class="rep-kpi"><small class="text-muted">AVG PER INVOICE</small><div class="value">GH&#x20B5; {{ $count ? number_format($total / $count, 2) : '0.00' }}</div></div></div>
            @php $nextWord = ['monthly' => 'month', 'quarterly' => 'quarter', 'semiannual' => 'half-year', 'yearly' => 'year'][$period] ?? 'period'; @endphp
            <div class="col-lg-3 col-6"><div class="rep-kpi"><small class="text-muted">PROJECTED NEXT {{ strtoupper($nextWord) }}</small>
                @if($projection !== null)
                    <div class="value text-primary">GH&#x20B5; {{ number_format($projection,2) }}</div>
                    <small class="text-muted">avg of the previous 4 periods</small>
                @else
                    <div class="value text-muted">–</div><small class="text-muted">forecast for monthly, quarterly, half-year and yearly views</small>
                @endif
            </div></div>
        </div>

        {{-- Outstanding invoices for these months: click a figure for the list + Excel --}}
        <div class="card rep-card mb-4">
            <div class="card-header d-flex flex-wrap justify-content-between gap-2">
                <span>Outstanding invoices · {{ $outstanding['months'] }} <span class="text-muted fw-normal small">not yet fully paid, balances as of today</span></span>
                <a href="{{ $osUrl() }}" class="small fw-normal">View the list and download Excel →</a>
            </div>
            <div class="card-body row g-3">
                <div class="col-lg-3 col-6"><a href="{{ $osUrl() }}" class="rep-kpi h-100 text-body"><small class="text-muted">OUTSTANDING</small><div class="value text-danger">{{ $ghs($outstanding['owed']) }}</div><div class="sub">{{ number_format($outstanding['count']) }} {{ \Illuminate\Support\Str::plural('invoice', $outstanding['count']) }} · {{ number_format($outstanding['clients']) }} {{ \Illuminate\Support\Str::plural('client', $outstanding['clients']) }}</div>@unless($ctx->clientType)<x-client-type-split :split="$owedSplit" key="owed" money />@endunless</a></div>
                <div class="col-lg-3 col-6"><a href="{{ $osUrl(['status' => 'unpaid']) }}" class="rep-kpi h-100 text-body"><small class="text-muted">UNPAID</small><div class="value">{{ $ghs($outstanding['unpaid']['owed']) }}</div><div class="sub">{{ number_format($outstanding['unpaid']['count']) }} with nothing paid yet</div></a></div>
                <div class="col-lg-3 col-6"><a href="{{ $osUrl(['status' => 'part']) }}" class="rep-kpi h-100 text-body"><small class="text-muted">PART PAID (UNCOMPLETED)</small><div class="value">{{ $ghs($outstanding['part']['owed']) }}</div><div class="sub">{{ number_format($outstanding['part']['count']) }} with a balance left</div></a></div>
                <div class="col-lg-3 col-6"><div class="rep-kpi h-100"><small class="text-muted">PAID OF WHAT WAS BILLED</small><div class="value">{{ $outstanding['billed'] > 0 ? number_format(($outstanding['billed'] - $outstanding['owed']) / $outstanding['billed'] * 100, 1) . '%' : '—' }}</div><div class="sub">on these invoices ({{ $ghs($outstanding['billed']) }})</div></div></div>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-lg-8">
                <div class="card rep-card h-100">
                    <div class="card-header">Invoice Trend</div>
                    <div class="card-body"><div id="inv-trend-chart"></div></div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card rep-card h-100">
                    <div class="card-header">By Status</div>
                    <div class="card-body">
                                @php
                                    $statusTotals = $byStatus->sum('total') ?: 0;
                                    $statusMap = $byStatus->keyBy('status');
                                    $ordered = ['completed','uncompleted','unpaid'];
                                @endphp

                                <div class="row text-center mb-3">
                                    @foreach($ordered as $st)
                                        @php
                                            $r = $statusMap[$st] ?? (object)['cnt'=>0,'total'=>0];
                                            $pct = $statusTotals ? round(($r->total / $statusTotals) * 100, 1) : 0;
                                        @endphp
                                        <div class="col-12 col-md-4 mb-2">
                                            @php $osStatus = ['unpaid' => 'unpaid', 'uncompleted' => 'part'][$st] ?? null; @endphp
                                            <{{ $osStatus ? 'a' : 'div' }} @if($osStatus) href="{{ $osUrl(['status' => $osStatus]) }}" title="List them (with Excel)" @endif class="rep-kpi text-body">
                                                <div class="small text-muted">{{ ucfirst($st) }}</div>
                                                <div class="pct">{{ $pct }}%</div>
                                                <div class="sub">{{ $r->cnt }} · GH&#x20B5; {{ number_format($r->total,2) }}</div>
                                            </{{ $osStatus ? 'a' : 'div' }}>
                                        </div>
                                    @endforeach
                                </div>

                                <div id="inv-status-chart" style="height:240px"></div>
                                <hr />
                                <ul class="list-unstyled mb-0">
                                    @foreach($byStatus as $s)
                                        <li>{{ ucfirst($s->status) }}: {{ $s->cnt }} &middot; GH&#x20B5; {{ number_format($s->total,2) }}</li>
                                    @endforeach
                                </ul>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-lg-6">
                <div class="card rep-card h-100">
                    <div class="card-header">By Field Office</div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Office</th><th>Invoices</th><th>Total</th></tr></thead>
                            <tbody>
                                @forelse($byField as $row)
                                <tr class="inv-drill-row" data-type="field" data-field-id="{{ $row->field_id }}"><td>{{ $row->field_name }}</td><td>{{ $row->cnt }}</td><td>GH&#x20B5; {{ number_format($row->total,2) }}</td></tr>
                                @empty
                                <tr><td colspan="3" class="text-muted text-center py-3">No data for this period.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card rep-card h-100">
                    <div class="card-header">Top 10 Clients (by invoiced)</div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Client</th><th>Invoices</th><th>Total</th></tr></thead>
                            <tbody>
                                @forelse($topClients as $row)
                                <tr class="inv-drill-row" data-type="client" data-client-id="{{ $row->id }}"><td>{{ $row->business_name ?: $row->name }}<x-client-type-badge :client="$row" /></td><td>{{ $row->cnt }}</td><td>GH&#x20B5; {{ number_format($row->total,2) }}</td></tr>
                                @empty
                                <tr><td colspan="3" class="text-muted text-center py-3">No data for this period.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-lg-6">
                <div class="card rep-card h-100">
                    <div class="card-header">Top 10 Issuers (by amount)</div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>User</th><th>Invoices</th><th>Total</th></tr></thead>
                            <tbody>
                                @forelse($topIssuers as $row)
                                <tr class="inv-drill-row" data-type="issuer" data-issuer-id="{{ $row->id }}"><td>{{ $row->name }}</td><td>{{ $row->cnt }}</td><td>GH&#x20B5; {{ number_format($row->total,2) }}</td></tr>
                                @empty
                                <tr><td colspan="3" class="text-muted text-center py-3">No data for this period.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="alert alert-info">
                    <i class="bx bx-info-circle"></i> Invoices are counted by their invoice month: a week or a date range shows the invoices of the months it touches.
                </div>
            </div>
        </div>

    </div>
    @endsection

    @section('scripts')
    <script src="{{asset('vendor/libs/apex-charts/apexcharts.js')}}"></script>
    <script>
        const rawTrendLabels = @json($trend->pluck('invoice_month')) || [];
        const rawTrendValues = @json($trend->pluck('total')) || [];
        const reportPeriod = @json($period);

        const trendLabels = rawTrendLabels.map(l => {
            if (!l) return '-';
            const d = new Date(l);
            if (reportPeriod === 'daily') return d.toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
            if (reportPeriod === 'weekly') return d.toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
            if (reportPeriod === 'yearly') return d.getFullYear().toString();
            return d.toLocaleDateString(undefined, { year: 'numeric', month: 'short' });
        });

        const trendValues = rawTrendValues.map(v => (typeof v === 'number' ? v : Number(v) || 0));

        new ApexCharts(document.querySelector('#inv-trend-chart'), {
            chart: { type: 'area', height: 300, toolbar: { show: false } },
            series: [{ name: 'Invoiced (GHS)', data: trendValues }],
            xaxis: { categories: trendLabels, labels: { rotate: -45 } },
            dataLabels: { enabled: false },
            colors: ['#6366f1'],
            stroke: { curve: 'smooth', width: 2 },
            tooltip: { y: { formatter: val => val ? Number(val).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '0.00' } }
        }).render();

        // By-status donut chart
        const statusLabels = @json($byStatus->pluck('status')) || [];
        const statusValues = @json($byStatus->pluck('total')) || [];
        const statusSeries = statusValues.map(v => (typeof v === 'number' ? v : Number(v) || 0));

        if (statusSeries.some(v => v > 0)) {
            new ApexCharts(document.querySelector('#inv-status-chart'), {
                chart: { type: 'donut', height: 240 },
                series: statusSeries,
                labels: statusLabels.map(s => s ? (s.charAt(0).toUpperCase() + s.slice(1)) : '-'),
                colors: ['#6366f1', '#f59e0b', '#10b981', '#ef4444'],
                legend: { position: 'bottom' }
            }).render();
        } else {
            document.querySelector('#inv-status-chart').innerHTML = '<div class="text-muted p-4">No invoice status data for this period.</div>';
        }

        // Drilldown modal: click a row in "By Field Office", "Top 10 Clients"
        // or "Top 10 Issuers" to fetch a grouped breakdown for that entity,
        // scoped to the same period/anchor as the report above.
        document.querySelectorAll('.inv-drill-row').forEach(r => r.style.cursor = 'pointer');
        const invModalEl = document.createElement('div');
        invModalEl.innerHTML = `
        <div class="modal fade" id="inv-details-modal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="inv-details-title">Details</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div id="inv-details-loading" class="text-center py-3">Loading…</div>
                        <div id="inv-details-body" class="d-none">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                <div class="small text-muted" id="inv-details-summary"></div>
                                <button type="button" class="btn btn-success btn-sm" id="inv-details-export" disabled>
                                    <i class="bx bx-spreadsheet me-1"></i> Export Excel
                                </button>
                            </div>
                            <div class="table-responsive border rounded">
                                <table class="table table-sm table-hover mb-0" id="inv-details-table">
                                    <thead class="table-light"><tr id="inv-details-table-head"></tr></thead>
                                    <tbody id="inv-details-rows"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>`;
        document.body.appendChild(invModalEl);
        let invExportName = 'Details';

        document.getElementById('inv-details-export').addEventListener('click', function () {
            const table = document.getElementById('inv-details-table');
            const workbook = '<html><head><meta charset="utf-8"></head><body><h3>'
                + invExportName.replace(/[&<>"']/g, '') + '</h3>'
                + table.outerHTML + '</body></html>';
            const file = new Blob(['\ufeff', workbook], { type: 'application/vnd.ms-excel' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(file);
            link.download = invExportName.replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '') + '-invoices.xls';
            link.click();
            URL.revokeObjectURL(link.href);
        });

        function renderInvModalTable(headers, rows) {
            const head = document.getElementById('inv-details-table-head');
            const body = document.getElementById('inv-details-rows');
            head.innerHTML = '';
            headers.forEach((header, index) => {
                const cell = document.createElement('th');
                cell.textContent = header;
                if (index > 0) cell.className = 'text-end';
                head.appendChild(cell);
            });
            body.innerHTML = '';
            if (!rows.length) {
                body.innerHTML = `<tr><td colspan="${headers.length}" class="text-center text-muted py-3">No invoices for this period.</td></tr>`;
                return false;
            }
            rows.forEach(values => {
                const row = document.createElement('tr');
                values.forEach((value, index) => {
                    const cell = document.createElement('td');
                    cell.textContent = value;
                    if (index > 0) cell.className = 'text-end';
                    row.appendChild(cell);
                });
                body.appendChild(row);
            });
            return true;
        }

        function showInvDetails(type, key, displayName) {
            const title = type === 'field' ? 'Field Office Details'
                : type === 'client' ? 'Client Details'
                : type === 'issuer' ? 'Issuer Details'
                : 'Details';
            const titleNode = document.getElementById('inv-details-title');
            const loadingNode = document.getElementById('inv-details-loading');
            const bodyNode = document.getElementById('inv-details-body');
            const summaryNode = document.getElementById('inv-details-summary');
            const exportNode = document.getElementById('inv-details-export');

            titleNode.textContent = title + (displayName ? ' — ' + displayName : '');
            loadingNode.style.display = '';
            bodyNode.classList.add('d-none');
            summaryNode.textContent = '';
            exportNode.disabled = true;
            invExportName = displayName || title;

            let url;
            if (type === 'field') url = `/invoice/field/${encodeURIComponent(key)}/details`;
            else if (type === 'client') url = `/invoice/client/${encodeURIComponent(key)}/details`;
            else if (type === 'issuer') url = `/invoice/issuer/${encodeURIComponent(key)}/details`;
            else return;

            url += '?' + new URLSearchParams(@json($ctx->query())).toString();   // same window and office as the report

            fetch(url, { headers: { 'Accept': 'application/json' } })
                .then(r => r.json())
                .then(data => {
                    loadingNode.style.display = 'none';
                    bodyNode.classList.remove('d-none');

                    if (type === 'field') {
                        const clients = Array.isArray(data.clients) ? data.clients : [];
                        const total = clients.reduce((sum, c) => sum + (Number(c.total) || 0), 0);
                        summaryNode.textContent = `${clients.length} client${clients.length === 1 ? '' : 's'} · GH₵ ${total.toFixed(2)} total`;
                        exportNode.disabled = !renderInvModalTable(['Client', 'Invoices', 'Total (GH₵)'], clients.map(c => [c.business_name || c.name || '–', Number(c.entries) || 0, (Number(c.total) || 0).toFixed(2)]));
                    } else if (type === 'client') {
                        const issuers = Array.isArray(data.issuers) ? data.issuers : [];
                        const total = issuers.reduce((sum, i) => sum + (Number(i.total) || 0), 0);
                        summaryNode.textContent = `${issuers.length} issuer${issuers.length === 1 ? '' : 's'} · GH₵ ${total.toFixed(2)} total`;
                        exportNode.disabled = !renderInvModalTable(['Issuer', 'Invoices', 'Total (GH₵)'], issuers.map(i => [i.name || '–', Number(i.entries) || 0, (Number(i.total) || 0).toFixed(2)]));
                    } else if (type === 'issuer') {
                        const clients = Array.isArray(data.clients) ? data.clients : [];
                        const total = clients.reduce((sum, c) => sum + (Number(c.total) || 0), 0);
                        summaryNode.textContent = `${clients.length} client${clients.length === 1 ? '' : 's'} · GH₵ ${total.toFixed(2)} total`;
                        exportNode.disabled = !renderInvModalTable(['Client', 'Invoices', 'Total (GH₵)'], clients.map(c => [c.business_name || c.name || '–', Number(c.entries) || 0, (Number(c.total) || 0).toFixed(2)]));
                    }
                })
                .catch(() => {
                    loadingNode.style.display = 'none';
                    bodyNode.classList.remove('d-none');
                    summaryNode.textContent = 'Unable to load drill-down data.';
                    renderInvModalTable(['Details'], []);
                });

            if (window.bootstrap && typeof bootstrap.Modal === 'function') {
                const m = new bootstrap.Modal(document.getElementById('inv-details-modal'));
                m.show();
            } else {
                const el = document.getElementById('inv-details-modal');
                el.classList.add('show');
                el.style.display = 'block';
            }
        }

        document.addEventListener('click', function (ev) {
            const row = ev.target.closest('.inv-drill-row');
            if (!row) return;
            const type = row.dataset.type;
            let key;
            if (type === 'field') key = row.dataset.fieldId;
            else if (type === 'client') key = row.dataset.clientId;
            else if (type === 'issuer') key = row.dataset.issuerId;
            else return;
            const displayName = row.querySelector('td') ? row.querySelector('td').textContent.trim() : null;
            showInvDetails(type, key, displayName);
        });
    </script>
    @endsection

</x-sales-dashboard>
<x-sales-dashboard>
    @section('side_nav')
        @include('partials.receipt_side_nav')
    @endsection

    @section('css')
    <link rel="stylesheet" href="{{ asset('libs/datatables/2.3.3/css/dataTables.dataTables.css') }}" />
    <link rel="stylesheet" href="{{ asset('libs/datatables/buttons/3.2.4/css/buttons.dataTables.css') }}">

    <link href="{{ asset('libs/datatables/columncontrol/1.1.1/css/columnControl.dataTables.min.css') }}" rel="stylesheet">

    @include('partials.rep_kpi_styles')
    <style>
        .invoice-list-card {
            border: 1px solid rgba(17, 24, 39, 0.08);
            border-radius: 1rem;
            box-shadow: 0 0.35rem 1rem rgba(15, 23, 42, 0.05);
            overflow: hidden;
        }

        .invoice-list-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 1.25rem;
        }

        .invoice-list-header {
            margin: 0;
            font-weight: 700;
            letter-spacing: 0.02em;
        }

        .invoice-list-button {
            border-radius: 0.75rem;
            padding: 0.7rem 1.1rem;
            font-weight: 600;
        }

        .invoice-table thead th {
            background: rgba(220, 38, 38, 0.04);
            font-size: 0.82rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #374151;
        }

        .invoice-table tbody tr {
            transition: background-color 0.2s ease;
        }

        .invoice-table tbody tr:hover {
            background: rgba(220, 38, 38, 0.02);
        }

        #myTable { font-size: .8rem; }
        #myTable > thead > tr > th { font-size: .72rem; letter-spacing: 0; }
        #myTable > thead .dtcc-search { min-width: 0; }
        #myTable > thead input { width: 100%; min-width: 3.5rem; }
        #myTable > thead > tr > th, #myTable > tbody > tr > td { padding-left: .35rem; padding-right: .35rem; vertical-align: top; }
        #myTable .inv-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        /* One line per payment, level across the date, mode, reference and paid-into cells. */
        .inv-line { white-space: nowrap; height: 1.6rem; line-height: 1.6rem; }

        .invoice-action-toggle {
            border: 1px solid rgba(220, 38, 38, 0.12);
            border-radius: 0.6rem;
            padding: 0.35rem 0.55rem;
            background: #fff;
        }

        .invoice-action-toggle:hover {
            background: rgba(220, 38, 38, 0.04);
        }
    </style>
    @endsection

    @section('content')
    <div class="content-wrapper">
        <div class="container-xxl flex-grow-1 container-p-y">
            <div class="row">
                <div class="col-6">
                    <h3 class="card-header text-primary"> <i class="icon-base bx bx-receipt text-primary me-2"></i> Invoice <i class="icon-base bx bx-right-arrow-alt mx-1 text-muted"></i> List </h3>
                </div>
                <div style="padding-left: 350px;" class="col-6">
                    <a class="btn btn-danger" href="{{url('invoice/create')}}"> <i class="icon-base bx bx-user-plus me-2 text-primary"></i> Create </a>
                </div>
            </div>
            <br>

            <div class="card-header  ml-2  d-none d-lg-block">
                @include('flash-messages')
            </div>

            {{-- Where the invoices stand: each card filters the table --}}
            <div class="row g-3 mb-2" id="invStatus">
                @foreach(['' => 'All invoices'] + \App\Support\InvoiceList::STATUSES as $key => $label)
                    <div class="col-xl-2 col-md-4 col-6">
                        <button type="button" class="rep-kpi py-2" data-status="{{ $key }}" aria-pressed="false">
                            <div class="label">{{ $label }}</div>
                            <div class="fw-bold fs-5 js-value">–</div>
                            <div class="sub js-sub">&nbsp;</div>
                        </button>
                    </div>
                @endforeach
            </div>
            <div class="small text-muted mb-3" id="invFacts" aria-live="polite">&nbsp;</div>

            <div class="row ">
                <div class="col-12">
                    <div class="invoice-list-card card">
                        <div class="card-header border-0 pb-1 d-flex flex-wrap gap-2 justify-content-between align-items-center">
                            <h4 class="mb-0 text-dark fw-bold">INVOICES <small class="text-muted fw-normal fs-6">amounts in GH₵</small></h4>
                            <x-client-type-filter :counts="$typeCounts" />
                        </div>
                        <div class="card-body pt-0">
                            <div class="row g-2 align-items-end mb-2" id="invPaid">
                                <div class="col-auto">
                                    <label class="form-label small mb-0" for="paidFrom">Receipt date from</label>
                                    <input type="date" id="paidFrom" data-filter="paid_from" class="form-control form-control-sm">
                                </div>
                                <div class="col-auto">
                                    <label class="form-label small mb-0" for="paidTo">to</label>
                                    <input type="date" id="paidTo" data-filter="paid_to" class="form-control form-control-sm">
                                </div>
                                <div class="col-auto">
                                    <label class="form-label small mb-0" for="paidMode">Mode of payment</label>
                                    <select id="paidMode" data-filter="mode" class="form-select form-select-sm">
                                        <option value="">Any</option>
                                        @foreach(\App\Support\InvoicePayments::MODES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col-auto">
                                    <label class="form-label small mb-0" for="paidBank">Paid into</label>
                                    <select id="paidBank" data-filter="bank" class="form-select form-select-sm">
                                        <option value="">Any account</option>
                                        @foreach($banks as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
                                        <option value="{{ \App\Support\InvoicePayments::NOT_BANKED }}">Not banked yet (cash, cheques)</option>
                                    </select>
                                </div>
                                <div class="col-auto"><button type="button" class="btn btn-sm btn-outline-danger" id="paidClear">Clear</button></div>
                            </div>
                            <div class="table-responsive text-normal-dark">
                                <table id="myTable" class="invoice-table display" data-source="{{ route('invoice.data') }}">
                                    <thead>
                                        <tr>
                                            <th>Action</th>
                                            <th>Invoice No.</th>
                                            <th>Invoice Month</th>
                                            <th>Client Name</th>
                                            <th>Field Office</th>
                                            <th class="inv-num">Amount</th>
                                            <th class="inv-num">Received</th>
                                            <th class="inv-num" title="WHT, 7% VAT and other deductions">Withheld</th>
                                            <th class="inv-num">Outstanding</th>
                                            <th>Status</th>
                                            <th>Receipt Date</th>
                                            <th>Mode of Payment</th>
                                            <th>Reference</th>
                                            <th>Paid Into</th>
                                            <th>Due Date</th>
                                            <th>Phone No.</th>
                                            <th>Staff</th>
                                            <th>Date Created</th>
                                        </tr>
                                    </thead>
                                    <tbody class="table-border-bottom-0"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endsection


  {{-- =============== resources/views/sales/invoice_list.blade.php =============== --}}
@section('scripts')
 
<script src="{{ asset('libs/jquery/3.7.1/jquery.js') }}"></script>
<script src="{{ asset('libs/datatables/2.3.3/js/dataTables.js') }}"></script>
<script src="{{ asset('libs/datatables/buttons/3.2.4/js/dataTables.buttons.js') }}"></script>
<script src="{{ asset('libs/datatables/buttons/3.2.4/js/buttons.dataTables.js') }}"></script>
<script src="{{ asset('libs/jszip/3.10.1/jszip.min.js') }}"></script>
<script src="{{ asset('libs/pdfmake/0.2.7/pdfmake.min.js') }}"></script>
<script src="{{ asset('libs/pdfmake/0.2.7/vfs_fonts.js') }}"></script>
<script src="{{ asset('libs/datatables/buttons/3.2.4/js/buttons.html5.min.js') }}"></script>
<script src="{{ asset('libs/datatables/columncontrol/1.1.1/js/dataTables.columnControl.min.js') }}"></script>
 
@include('partials.dt_range')
    @include('partials.dt_compact')
 
<script>
    const CLIENT_TYPE = @json($clientType);   // All / Standard / State switch
    $(function () {
        const filters = @json($filters);   // as the address asked: from, to (invoice months), paid_from, paid_to, status, mode, bank
        const cards = document.querySelectorAll('#invStatus [data-status]');
        const paid = document.querySelectorAll('#invPaid [data-filter]');
        const money = v => Number(v).toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const count = (n, one, many) => Number(n).toLocaleString('en-GB') + ' ' + (n === 1 ? one : many);
        const chosen = () => {
            const out = { status: filters.status };
            paid.forEach(el => { out[el.dataset.filter] = el.value; });
            if (CLIENT_TYPE) out.client_type = CLIENT_TYPE;
            return out;
        };
        paid.forEach(el => { el.value = filters[el.dataset.filter]; });

        // invoice_month is always the 1st of a month, so MONTH pickers are the honest control:
        // a mid-month day picker could never match anything.
        const range = DtRange.mount('#myTable', {
            label: 'Invoice month',
            type: 'month',
            presets: ['month', 'lastmonth', 'year'],
            exportUrl: @json(\App\Support\Access\Reach::route('invoice.export') ? route('invoice.export') : null),
            extraParams: chosen,
        });
        const bar = document.getElementById('myTable_range');
        bar.querySelector('[data-role="from"]').value = filters.from;
        bar.querySelector('[data-role="to"]').value = filters.to;

        // Show what is chosen and keep it in the address, so reload and Back return to the same view.
        function sync() {
            cards.forEach(c => {
                const on = c.dataset.status === filters.status;
                c.classList.toggle('is-active', on);
                c.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            const months = range.values(), q = new URLSearchParams();
            const all = { from: months.from, to: months.to, ...chosen() };
            delete all.client_type;
            Object.entries(all).forEach(([k, v]) => { if (v) q.set(k, v); });
            document.querySelectorAll('.client-type-filter a').forEach(a => {   // the switch keeps the filters
                const type = new URL(a.href).searchParams.get('type'), to = new URLSearchParams(q);
                if (type) to.set('type', type);
                a.href = location.pathname + (to.toString() ? '?' + to : '');
            });
            if (CLIENT_TYPE) q.set('type', CLIENT_TYPE);
            history.replaceState(null, '', location.pathname + (q.toString() ? '?' + q : ''));
        }

        function renderSummary(s) {
            if (!s) return;
            cards.forEach(c => {
                const key = c.dataset.status, f = s.status[key || 'all'];
                const owes = ['part', 'unpaid', 'overdue'].includes(key);
                c.querySelector('.js-value').textContent = 'GH₵ ' + money(owes ? f.owed : f.billed);
                c.querySelector('.js-sub').textContent = count(f.cnt, 'invoice', 'invoices') + (owes ? ' owed' : '');
            });
            const f = s.status[filters.status || 'all'], p = s.payments;
            const parts = ['Invoiced ' + money(f.billed), 'received ' + money(f.received), 'withheld or deducted ' + money(f.withheld), 'outstanding ' + money(f.owed)];
            const facts = document.getElementById('invFacts');
            facts.textContent = parts.join(' · ');
            if (p.modes.length) {
                const line = document.createElement('div');
                const narrowed = [...paid].some(el => el.value);
                line.textContent = (narrowed ? 'Payments matching the dates, mode and account' : 'Payments behind this list') + ', each counted once and in full: ' + money(p.total) + ' (' + p.modes.map(m => m.label + ' ' + money(m.total)).join(', ') + ')';
                facts.appendChild(line);
            }
        }

        const none = [{ target: 1, content: [] }];   // no search box under this heading
        const table = $('#myTable').DataTable({
            processing: true,
            serverSide: true,
            pageLength: 25,
            searchDelay: 500,
            // DtCompact.ajax: sends only searched columns, after ColumnControl adds them (partials/dt_compact).
            ajax: DtCompact.ajax({
                url: $('#myTable').data('source'),
                data: function (d) { range.append(d); Object.assign(d, chosen()); },
                dataSrc: function (json) { renderSummary(json.summary); return json.data; },
            }),
            order: [[17, 'desc']],
            columnControl: [{ target: 1, content: ['search'] }],
            // The order here is the order in App\Support\InvoiceList (sorting and column searches).
            columns: [
                { data: 'action', orderable: false, searchable: false, columnControl: none },
                { data: 'invoice_id' },
                { data: 'invoice_month' },
                { data: 'client_name' },
                { data: 'field_name' },
                { data: 'amount', className: 'inv-num' },
                { data: 'received', className: 'inv-num' },
                { data: 'withheld', className: 'inv-num' },
                { data: 'outstanding', className: 'inv-num' },
                { data: 'status', columnControl: none },            // the cards filter by status
                { data: 'receipt_date' },
                { data: 'mode', orderable: false, columnControl: none },
                { data: 'reference', orderable: false },
                { data: 'paid_into', orderable: false, columnControl: none },
                { data: 'due_date' },
                { data: 'phone_number' },
                { data: 'staff_name' },
                { data: 'created_at' },
            ],
            language: { emptyTable: 'No invoices for these filters.', zeroRecords: 'No invoices for these filters.', searchPlaceholder: 'Client, reference or amount paid' },
            lengthMenu: [10, 25, 50, 100, 250, 500, 1000, 2000],
            layout: { topStart: { buttons: [{ extend: 'pageLength', className: 'btn btn-secondary' }] } },
        });
        table.on('preDraw', sync);
        range.bind(table);
        sync();

        cards.forEach(c => c.addEventListener('click', () => { filters.status = filters.status === c.dataset.status ? '' : c.dataset.status; table.draw(); }));
        paid.forEach(el => el.addEventListener('change', () => table.draw()));
        document.getElementById('paidClear').addEventListener('click', () => { paid.forEach(el => { el.value = ''; }); table.draw(); });
    });
</script>
 
@endsection

</x-sales-dashboard>

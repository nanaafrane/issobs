<x-sales-dashboard>

    @section('css')
    <link rel="stylesheet" href="{{ asset('libs/datatables/2.3.3/css/dataTables.dataTables.css') }}" />
    <link rel="stylesheet" href="{{ asset('libs/datatables/buttons/3.2.4/css/buttons.dataTables.css') }}">
    <link href="{{ asset('libs/datatables/columncontrol/1.1.1/css/columnControl.dataTables.min.css') }}" rel="stylesheet">
    @include('partials.rep_kpi_styles')
    <style>
        #expTable td { vertical-align: top; }
        #expTable td.exp-num, #expTable th.exp-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        #expTable { font-size: .85rem; }
        #expTable td.exp-text { min-width: 12rem; }
        #expTable > thead > tr > th, #expTable > tbody > tr > td { padding-left: .5rem; padding-right: .5rem; }
    </style>
    @endsection

    @section('side_nav')
        @include('partials.bank_side_nav')
    @endsection

    @section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        <x-back-link :href="route('expense.index')" label="Expenses" />

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-1 mb-3">
            <h4 class="mb-0">Expense entries <span class="text-muted fw-normal" id="expWhere"></span></h4>
            @if(\App\Support\Access\Reach::route('expense.create'))
                <a href="{{ route('expense.create') }}" class="btn btn-sm btn-primary"><i class="bx bx-plus me-1"></i> New expense</a>
            @endif
        </div>

        @include('flash-messages')

        {{-- One button per office --}}
        @if($offices->count() > 1)
            <div class="btn-group btn-group-sm flex-wrap mb-3" role="group" aria-label="Field office" id="expOfficeBar">
                <button type="button" class="btn btn-outline-primary" data-field="" data-name="">All offices</button>
                @foreach($offices as $office)
                    <button type="button" class="btn btn-outline-primary" data-field="{{ $office->id }}" data-name="{{ $office->name }}">{{ $office->name }}
                        <span class="badge rounded-pill bg-label-secondary ms-1 js-cnt"></span></button>
                @endforeach
            </div>
        @endif

        {{-- Where the entries stand: each card filters the table --}}
        <div class="row g-3 mb-3" id="expStatus">
            @foreach(['' => 'Total'] + \App\Models\Expense::STATUSES as $key => $label)
                <div class="col-lg col-sm-4 col-6">
                    <button type="button" class="rep-kpi py-2" data-status="{{ $key }}" aria-pressed="false">
                        <div class="label">{{ $label }}</div>
                        <div class="fw-bold fs-5 js-total">–</div>
                        <div class="sub js-count">&nbsp;</div>
                    </button>
                </div>
            @endforeach
        </div>

        <div class="card">
            <div class="card-body">
                <div class="mb-3" style="max-width: 20rem">
                    <label class="form-label small mb-0" for="expType">Expense type</label>
                    <select id="expType" class="form-select form-select-sm">
                        <option value="">All types</option>
                        @foreach($types as $category => $list)
                            <optgroup label="{{ $category }}">
                                @if($list->first()->category_id)<option value="c{{ $list->first()->category_id }}">All {{ $category }}</option>@endif
                                @foreach($list as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach
                            </optgroup>
                        @endforeach
                        <option value="none">No type</option>
                    </select>
                </div>
                <div class="table-responsive text-normal-dark">
                    <table id="expTable" class="display w-100" data-source="{{ route('expense.data') }}">
                        <thead><tr>
                            <th>No.</th><th>Date</th><th>Office</th><th>Type</th><th>Description</th><th class="exp-num">Amount (GH₵)</th><th>Status</th><th>Recorded by</th><th></th>
                        </tr></thead>
                    </table>
                </div>
            </div>
        </div>
    </div>
    @endsection

@section('scripts')
<script src="{{ asset('libs/jquery/3.7.1/jquery.js') }}"></script>
<script src="{{ asset('libs/datatables/2.3.3/js/dataTables.js') }}"></script>
<script src="{{ asset('libs/datatables/buttons/3.2.4/js/dataTables.buttons.js') }}"></script>
<script src="{{ asset('libs/datatables/buttons/3.2.4/js/buttons.dataTables.js') }}"></script>
<script src="{{ asset('libs/datatables/columncontrol/1.1.1/js/dataTables.columnControl.min.js') }}"></script>
@include('partials.dt_range')
@include('partials.dt_compact')
<script>
(function () {
    const filters = @json($filters);   // field, type, status, from, to: as the address asked
    const money = v => 'GH₵ ' + Number(v).toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const entries = n => Number(n).toLocaleString('en-GB') + (n === 1 ? ' entry' : ' entries');
    const typeEl = document.getElementById('expType');
    const offices = document.querySelectorAll('#expOfficeBar [data-field]');
    const cards = document.querySelectorAll('#expStatus [data-status]');
    const chosen = () => ({ field: filters.field, type: filters.type, status: filters.status });

    const range = DtRange.mount('#expTable', {
        label: 'Expense date', presets: ['today', 'week', 'month', 'lastmonth', 'year'],
        exportUrl: @json(\App\Support\Access\Reach::route('expense.export') ? route('expense.export') : null),
        extraParams: chosen,
    });
    const bar = document.getElementById('expTable_range');
    bar.querySelector('[data-role="from"]').value = filters.from;
    bar.querySelector('[data-role="to"]').value = filters.to;
    typeEl.value = filters.type;

    // Show what is chosen, and keep it in the address: reload, Back and approve / delete return to the same view.
    function sync() {
        offices.forEach(b => {
            const on = b.dataset.field === filters.field;
            b.classList.toggle('btn-primary', on);
            b.classList.toggle('btn-outline-primary', !on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
            if (on) document.getElementById('expWhere').textContent = b.dataset.name ? '· ' + b.dataset.name : '';
        });
        cards.forEach(c => {
            const on = c.dataset.status === filters.status;
            c.classList.toggle('is-active', on);
            c.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        const dates = range.values(), q = new URLSearchParams();
        Object.entries({ ...chosen(), from: dates.from, to: dates.to }).forEach(([k, v]) => { if (v) q.set(k, v); });
        history.replaceState(null, '', location.pathname + (q.toString() ? '?' + q : ''));
    }

    function renderSummary(s) {
        if (!s) return;
        const spend = ['waiting', 'unpaid', 'paid'].reduce((a, k) => ({ cnt: a.cnt + s.status[k].cnt, total: a.total + s.status[k].total }), { cnt: 0, total: 0 });
        cards.forEach(c => {
            const f = c.dataset.status ? s.status[c.dataset.status] : spend;
            c.querySelector('.js-total').textContent = money(f.total);
            c.querySelector('.js-count').textContent = entries(f.cnt) + (!c.dataset.status && s.status.rejected.cnt ? ', plus ' + s.status.rejected.cnt + ' rejected' : '');
        });
        offices.forEach(b => {
            const n = b.querySelector('.js-cnt');
            if (n) n.textContent = (s.offices[b.dataset.field] || { cnt: 0 }).cnt.toLocaleString('en-GB');
        });
    }

    const table = new DataTable('#expTable', {
        processing: true,
        serverSide: true,
        pageLength: 25,
        searchDelay: 500,
        ajax: DtCompact.ajax({
            url: document.getElementById('expTable').dataset.source,
            data: function (d) { range.append(d); Object.assign(d, chosen()); },
            dataSrc: function (json) { renderSummary(json.summary); return json.data; },
        }),
        order: [[1, 'desc']],
        columnControl: [{ target: 1, content: ['search'] }],
        columns: [
            { data: 'id' }, { data: 'expense_date', className: 'text-nowrap' }, { data: 'office' }, { data: 'type' },
            { data: 'description', className: 'exp-text' }, { data: 'amount', className: 'exp-num' },
            { data: 'status', columnControl: [{ target: 1, content: [] }] },   // the cards filter by status
            { data: 'staff' },
            { data: 'action', orderable: false, searchable: false, columnControl: [{ target: 1, content: [] }] },
        ],
        language: { emptyTable: 'No expenses for these filters.', zeroRecords: 'No expenses for these filters.' },
        layout: { topStart: { buttons: [{ extend: 'pageLength', className: 'btn btn-secondary' }] } },
        lengthMenu: [10, 25, 50, 100, 250, 500],
    });
    table.on('preDraw', sync);
    range.bind(table);
    sync();

    offices.forEach(b => b.addEventListener('click', () => { filters.field = b.dataset.field; table.draw(); }));
    cards.forEach(c => c.addEventListener('click', () => { filters.status = filters.status === c.dataset.status ? '' : c.dataset.status; table.draw(); }));
    typeEl.addEventListener('change', () => { filters.type = typeEl.value; table.draw(); });
})();
</script>
@endsection

</x-sales-dashboard>

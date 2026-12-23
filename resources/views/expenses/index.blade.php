<x-sales-dashboard>

    @section('side_nav')
        @include('partials.bank_side_nav')
    @endsection

    @section('css')
        @include('partials.rep_kpi_styles')
    @endsection

    @section('content')
    @php
        $Str = \Illuminate\Support\Str::class;
        $ghs = fn ($v) => 'GH₵ ' . number_format((float) $v, 2);
        $entries = fn ($n) => number_format($n) . ' ' . $Str::plural('entry', $n);
        $pct = fn ($part) => $data['all']['total'] > 0 ? round($part / $data['all']['total'] * 100, 1) : 0;
        $period = $from->format('Y-m') === $to->format('Y-m') ? $from->format('F Y') : $from->format('M Y') . ' – ' . $to->format('M Y');
        $dates = ['from' => $from->toDateString(), 'to' => $to->toDateString()];
        $listUrl = fn (array $over = []) => route('expense.list', $over + $dates);
        $monthUrl = fn ($a, $b) => route('expense.index', ['from_month' => $a->format('Y-m'), 'to_month' => $b->format('Y-m')]);
        $names = $offices->pluck('name', 'id');
        $shown = 8;   // type cards before "Show all"
    @endphp
    <div class="container-xxl flex-grow-1 container-p-y">

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h4 class="mb-0"><i class="bx bx-credit-card"></i> Expenses</h4>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ $listUrl() }}" class="btn btn-sm btn-outline-primary"><i class="bx bx-list-ul me-1"></i> View entries</a>
                @can('manage-expense-types')
                    <a href="{{ route('expense-types.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bx bx-cog me-1"></i> Types</a>
                @endcan
                @if(\App\Support\Access\Reach::route('expense.create'))
                    <a href="{{ route('expense.create') }}" class="btn btn-sm btn-primary"><i class="bx bx-plus me-1"></i> New expense</a>
                @endif
            </div>
        </div>

        @include('flash-messages')

        <form method="GET" action="{{ route('expense.index') }}" class="row g-2 align-items-end mb-3">
            <div class="col-auto">
                <label class="form-label small mb-0" for="from_month">From</label>
                <input type="month" name="from_month" id="from_month" class="form-control form-control-sm" value="{{ $from->format('Y-m') }}">
            </div>
            <div class="col-auto">
                <label class="form-label small mb-0" for="to_month">to</label>
                <input type="month" name="to_month" id="to_month" class="form-control form-control-sm" value="{{ $to->format('Y-m') }}">
            </div>
            <div class="col-auto"><button type="submit" class="btn btn-sm btn-dark">Show</button></div>
            <div class="col-auto">
                <div class="btn-group btn-group-sm" role="group" aria-label="Quick periods">
                    <a class="btn btn-outline-secondary" href="{{ $monthUrl(now(), now()) }}">This month</a>
                    <a class="btn btn-outline-secondary" href="{{ $monthUrl(now()->subMonthNoOverflow(), now()->subMonthNoOverflow()) }}">Last month</a>
                    <a class="btn btn-outline-secondary" href="{{ $monthUrl(now()->startOfYear(), now()) }}">This year</a>
                </div>
            </div>
        </form>

        {{-- Headline: each card opens its entries --}}
        <div class="row g-3 mb-2">
            <div class="col-lg-3 col-sm-6"><a href="{{ $listUrl() }}" class="rep-kpi">
                <div class="label">Total · {{ $period }}</div>
                <div class="value">{{ $ghs($data['all']['total']) }}</div>
                <div class="sub">{{ $entries($data['all']['cnt']) }}@if($data['status']['rejected']['cnt']), plus {{ $data['status']['rejected']['cnt'] }} rejected @endif</div>
            </a></div>
            @foreach(['waiting', 'unpaid', 'paid'] as $key)
                <div class="col-lg-3 col-sm-6"><a href="{{ $listUrl(['status' => $key]) }}" class="rep-kpi">
                    <div class="label">{{ \App\Models\Expense::STATUSES[$key] }}</div>
                    <div class="value">{{ $ghs($data['status'][$key]['total']) }}</div>
                    <div class="sub">{{ $entries($data['status'][$key]['cnt']) }}</div>
                </a></div>
            @endforeach
        </div>

        <div class="small text-muted mb-4">
            @if($data['all']['total'] - $data['cost']['total'] > 0.004)
                <strong>{{ $ghs($data['cost']['total']) }}</strong> of the total is cost. The other {{ $ghs($data['all']['total'] - $data['cost']['total']) }} is salaries, tax, loans or advances, which the dashboards do not count as expenses.
            @endif
        </div>

        {{-- Categories, then the types inside: click one to see it office by office --}}
        @if($data['types'])
            <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-2">
                <h5 class="mb-0">Categories</h5>
                <span class="small text-muted">Click a category or a type to see what each office spent on it</span>
            </div>
            <div class="row g-3 mb-4">
                @foreach($data['categories'] as $c)
                    <div class="col-lg-3 col-sm-6">
                        <button type="button" class="rep-kpi js-category" data-type="{{ $c['id'] }}" data-name="{{ $c['name'] }}" aria-pressed="false">
                            <div class="label">{{ $c['name'] }}</div>
                            <div class="value">{{ $ghs($c['total']) }}</div>
                            <div class="sub">{{ $entries($c['cnt']) }} · {{ $pct($c['total']) }}%</div>
                            <div class="progress"><div class="progress-bar" style="width: {{ $pct($c['total']) }}%"></div></div>
                        </button>
                    </div>
                @endforeach
            </div>

            <h5 class="mb-2">Expense types <span class="small text-muted fw-normal" id="expTypeWhat"></span></h5>
            <div class="row g-3 mb-2" id="expTypes">
                @foreach($data['types'] as $i => $type)
                    <div class="col-lg-3 col-sm-6 js-type-col {{ $i >= $shown ? 'd-none' : '' }}" data-category="{{ $type['category'] }}">
                        <button type="button" class="rep-kpi js-type" data-type="{{ $type['id'] }}" data-name="{{ $type['name'] }}" aria-pressed="false">
                            <div class="label text-truncate" title="{{ $type['name'] }}">{{ $type['name'] }}</div>
                            <div class="fw-bold fs-5">{{ $ghs($type['total']) }}</div>
                            <div class="sub">{{ $entries($type['cnt']) }} · {{ $type['treatment'] === 'cost' ? $pct($type['total']) . '%' : 'not a cost' }}</div>
                        </button>
                    </div>
                @endforeach
            </div>
            <div class="mb-4">
                <button type="button" class="btn btn-sm btn-link px-0 {{ count($data['types']) > $shown ? '' : 'd-none' }}" id="expMoreTypes">Show all {{ count($data['types']) }} types</button>
            </div>
        @else
            <div class="rep-kpi text-muted mb-4" style="height:auto">No expenses recorded for {{ $period }}.</div>
        @endif

        {{-- Every office, head office included --}}
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <h5 class="mb-0">Field offices <span class="small text-muted fw-normal" id="expOfficeWhat">· all types</span></h5>
            <button type="button" class="btn btn-sm btn-link px-0 d-none" id="expAllTypes">Show all types</button>
        </div>
        <div class="row g-3" id="expOffices">
            @foreach($offices as $office)
                @php $o = $data['offices'][$office->id] ?? ['cnt' => 0, 'total' => 0]; @endphp
                <div class="col-lg-3 col-sm-6">
                    <div class="rep-kpi d-flex flex-column js-office" data-office="{{ $office->id }}">
                        <div class="label">{{ $office->name }}@if($office->parent_field_id && $names->has($office->parent_field_id)) <span class="text-lowercase">(under</span> {{ $names[$office->parent_field_id] }})@endif</div>
                        <div class="value js-total {{ $o['cnt'] ? '' : 'text-muted' }}">{{ $ghs($o['total']) }}</div>
                        <div class="sub js-count">{{ $entries($o['cnt']) }}</div>
                        <div class="mt-auto pt-2">
                            <a href="{{ $listUrl(['field' => $office->id]) }}" class="btn btn-sm btn-outline-primary w-100 js-open"><span class="js-open-text">See all expenses</span></a>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    @endsection

    @section('scripts')
    <script>
        (function () {
            const byType = @json((object) $data['matrix']);     // type id or "c" + category id => office id => { cnt, total }
            const byOffice = @json((object) $data['offices']);  // office id => { cnt, total }
            const money = v => 'GH₵ ' + Number(v).toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            const $ = id => document.getElementById(id);
            const categories = document.querySelectorAll('.js-category'), types = document.querySelectorAll('.js-type'), cols = document.querySelectorAll('.js-type-col');
            const shown = {{ $shown }};
            let category = null, type = null, every = false;   // the chosen cards; every = "Show all types" pressed

            function show() {
                const card = type || category;
                [...categories, ...types].forEach(c => {
                    const on = c === category || c === type;
                    c.classList.toggle('is-active', on);
                    c.setAttribute('aria-pressed', on ? 'true' : 'false');
                });
                cols.forEach((c, i) => c.classList.toggle('d-none', category ? c.dataset.category !== category.dataset.type : !every && i >= shown));
                if ($('expTypeWhat')) {
                    $('expTypeWhat').textContent = category ? '· ' + category.dataset.name : '';
                    $('expMoreTypes').classList.toggle('d-none', !!category || every || cols.length <= shown);
                }
                $('expOfficeWhat').textContent = '· ' + (card ? card.dataset.name : 'all types');
                $('expAllTypes').classList.toggle('d-none', !card);

                const figures = card ? (byType[card.dataset.type] || {}) : byOffice;
                document.querySelectorAll('.js-office').forEach(o => {
                    const f = figures[o.dataset.office] || { cnt: 0, total: 0 };
                    const total = o.querySelector('.js-total'), open = o.querySelector('.js-open');
                    total.textContent = money(f.total);
                    total.classList.toggle('text-muted', !f.cnt);
                    o.querySelector('.js-count').textContent = f.cnt + (f.cnt === 1 ? ' entry' : ' entries');
                    const url = new URL(open.href);
                    if (card) url.searchParams.set('type', card.dataset.type); else url.searchParams.delete('type');
                    open.href = url.toString();
                    o.querySelector('.js-open-text').textContent = card ? 'See these expenses' : 'See all expenses';
                });
            }
            categories.forEach(c => c.addEventListener('click', () => { category = category === c ? null : c; type = null; show(); }));   // again = all
            types.forEach(c => c.addEventListener('click', () => { type = type === c ? null : c; show(); }));
            $('expAllTypes').addEventListener('click', () => { category = type = null; show(); });
            if ($('expMoreTypes')) $('expMoreTypes').addEventListener('click', () => { every = true; show(); });
        })();
    </script>
    @endsection

</x-sales-dashboard>

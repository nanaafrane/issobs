<x-sales-dashboard>

    @section('css')
    <style>
        .ds-table td, .ds-table th { vertical-align: middle; white-space: nowrap; font-size: .85rem; }
        .ds-table tbody tr { cursor: pointer; }
        .ds-table tbody tr.off td { color: #a1acb8; }
    </style>
    @endsection

    @section('side_nav')
        @include('partials.bank_side_nav')
    @endsection

    @section('content')
    @php($m = $month->format('Y-m'))
    <div class="container-xxl flex-grow-1 container-p-y">
        <x-back-link :href="route('overtime.index')" label="Overtime" />
        <a href="{{ url('overtime') }}" class="small"><i class="bx bx-chevron-left"></i> Overtime</a>
        <div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mt-1 mb-3">
            <div>
                <h4 class="mb-1">Double duties with no overtime entry</h4>
                <div class="text-muted small" style="max-width:46rem">
                    These guards worked a shift back to back with their own one: it's on the attendance sheet, but nobody entered the overtime that pays it.
                    Entering them here adds "Shortage (double duty)" entries paid with the salary. They still go through the usual approvals.
                </div>
            </div>
            <form method="get" class="d-flex gap-2 align-items-end">
                @if($client)<input type="hidden" name="client" value="{{ $client->id }}">@endif
                <div><label class="form-label small mb-1" for="month">Month</label>
                    <input type="month" id="month" name="month" class="form-control form-control-sm" value="{{ $m }}" max="{{ now()->format('Y-m') }}" onchange="this.form.submit()"></div>
            </form>
        </div>

        @include('flash-messages')
        @if($errors->any())<div class="alert alert-danger py-2 small">{{ $errors->first() }}</div>@endif

        @if($client)
            <div class="mb-3 small">Showing <strong>{{ $client->business_name ?: $client->name }}</strong> only ·
                <a href="{{ route('overtime.shortages', ['month' => $m]) }}">show all clients</a></div>
        @endif

        @if($missing->isEmpty())
            <div class="card"><div class="card-body text-center py-5">
                <i class="bx bx-check-circle text-success" style="font-size:2.5rem"></i>
                <h6 class="mt-2 mb-1">Every double duty in {{ $month->format('F Y') }} has an overtime entry</h6>
                <div class="text-muted small">New ones show up here as the attendance is marked.</div>
            </div></div>
        @else
            <form method="post" action="{{ route('overtime.shortages.store') }}" class="card" id="ds-form">
                @csrf
                <input type="hidden" name="month" value="{{ $m }}">
                @if($client)<input type="hidden" name="client" value="{{ $client->id }}">@endif
                <div class="card-header d-flex flex-wrap align-items-end justify-content-between gap-3 pb-3">
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" id="ds-all" checked>
                        <label class="form-check-label" for="ds-all">Select all {{ $missing->count() }}</label>
                    </div>
                    <div class="d-flex gap-2 align-items-end">
                        <div><label class="form-label small mb-0" for="ds-amount">Amount per shift (GH₵)</label>
                            <input type="number" step="0.01" min="0" name="amount" id="ds-amount" class="form-control form-control-sm" style="width:8rem" value="{{ old('amount', number_format($amount, 2, '.', '')) }}" required></div>
                        <button class="btn btn-sm btn-primary" id="ds-submit">Enter <span data-n>{{ $missing->count() }}</span> as overtime</button>
                    </div>
                    <div class="w-100 text-danger small d-none" id="ds-err">Tick at least one double duty to enter.</div>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0 ds-table">
                        <thead class="table-light"><tr><th style="width:2rem"></th><th>Date</th><th>Extra shift</th><th>Guard</th><th>Client</th><th></th></tr></thead>
                        <tbody>
                        @foreach($missing as $d)
                            @php($key = $d['client_id'] . '|' . $d['employee_id'] . '|' . $d['date'] . '|' . $d['shift'])
                            <tr>
                                <td><input class="form-check-input ds-pick" type="checkbox" name="pick[]" value="{{ $key }}" checked aria-label="Enter this double duty"></td>
                                <td>{{ \Carbon\Carbon::parse($d['date'])->format('D j M') }}</td>
                                <td><span class="badge {{ $d['shift'] === 'night' ? 'badge-shift-night bg-dark' : 'bg-label-warning' }}">{{ ucfirst($d['shift']) }}</span></td>
                                <td>{{ $d['name'] }} <span class="text-muted small">{{ employee_no($d['employee_id']) }}</span></td>
                                <td>{{ $d['client']->business_name ?: $d['client']->name }}</td>
                                <td><a class="small" href="{{ route('attendance.show', ['client' => $d['client_id'], 'month' => $m]) }}" onclick="event.stopPropagation()">Sheet</a></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </form>
        @endif
    </div>

    <script>
    (function () {
        var form = document.getElementById('ds-form');
        if (!form) { return; }
        var all = document.getElementById('ds-all'), picks = form.querySelectorAll('.ds-pick'), btn = document.getElementById('ds-submit');
        function count() {
            var n = 0;
            picks.forEach(function (p) { if (p.checked) { n++; } p.closest('tr').classList.toggle('off', !p.checked); });
            btn.querySelector('[data-n]').textContent = n;
            if (n) { document.getElementById('ds-err').classList.add('d-none'); }
            all.checked = n === picks.length; all.indeterminate = n > 0 && n < picks.length;
            return n;
        }
        all.addEventListener('change', function () { picks.forEach(function (p) { p.checked = all.checked; }); count(); });
        picks.forEach(function (p) { p.addEventListener('change', count); });
        form.querySelectorAll('tbody tr').forEach(function (tr) {
            tr.addEventListener('click', function (e) {
                if (e.target.closest('input, a')) { return; }
                var p = tr.querySelector('.ds-pick'); p.checked = !p.checked; count();
            });
        });
        form.addEventListener('submit', function (e) {
            if (!count()) { e.preventDefault(); document.getElementById('ds-err').classList.remove('d-none'); return; }
            btn.disabled = true; btn.textContent = 'Entering…';
        });
    })();
    </script>
    @endsection
</x-sales-dashboard>

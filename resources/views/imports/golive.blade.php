<x-sales-dashboard>

    @section('css')
    <style>
        .gl-table td, .gl-table th { vertical-align: middle; font-size: .9rem; }
        .gl-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .gl-chip { font-size: .78rem; font-weight: 600; border-radius: .3rem; padding: .2rem .5rem; white-space: nowrap; }
        .gl-match { background: #e8fadf; color: #3a8a12; }
        .gl-off { background: #ffe7e3; color: #c4321d; }
        .gl-missing { background: #fff2d6; color: #9a5b00; }
        .gl-sign { border: 1px solid #d9dee3; border-radius: .5rem; padding: 1rem 1.25rem; height: 100%; }
        .gl-sign.done { border-color: #b9eca0; background: #f6fdf2; }
        .gl-old { max-width: 170px; margin-left: auto; text-align: right; }
    </style>
    @endsection

    @section('content')
    @php $gh = fn ($v) => number_format((float) $v, 2); @endphp
    <div class="container-xxl flex-grow-1 container-p-y">
        <x-back-link :href="route('setup.import')" label="Company setup" />
        <h4 class="fw-bold py-3 mb-1"><span class="text-muted fw-light"><i class="bx bx-buildings"></i> Company setup /</span> Reconcile and go live</h4>
        <p class="text-muted mb-3">
            Every figure must match the old system{{ $cutover ? ' at ' . \Carbon\Carbon::parse($cutover)->format('j M Y') : '' }} before ISSOBS becomes the company's books.
        </p>

        @include('flash-messages')
        @if($errors->any())
            <div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
        @endif
        @if($live)
            <div class="alert alert-success">
                <strong><i class="bx bx-check-circle"></i> Live since {{ $live->format('j M Y, H:i') }}</strong>@if($liveBy) (by {{ $liveBy }})@endif.
                The opening balances below are locked: correct them with the normal screens.
            </div>
        @elseif(! $cutover)
            <div class="alert alert-warning">Set the cut-over date in <a href="{{ route('company.settings') }}" class="alert-link">Company settings</a> first: every figure here is as at that date.</div>
        @endif

        {{-- The controls --}}
        <form method="POST" action="{{ route('setup.golive.figures') }}">
            @csrf @method('PUT')
            <div class="card mb-4">
                <div class="table-responsive">
                    <table class="table gl-table mb-0">
                        <thead><tr>
                            <th>Control</th>
                            <th class="text-end" style="min-width:190px">Old system (GH₵)</th>
                            <th class="text-end">In ISSOBS (GH₵)</th>
                            <th class="text-end">Difference</th>
                            <th>Status</th>
                        </tr></thead>
                        <tbody>
                        @foreach($controls as $c)
                            <tr>
                                <td><strong class="text-body">{{ $c['label'] }}</strong><div class="small text-muted">{{ $c['hint'] }}</div></td>
                                <td class="gl-num">
                                    @if($canEdit && ! $live)
                                        <label class="visually-hidden" for="ctl_{{ $c['key'] }}">Old system figure: {{ $c['label'] }}</label>
                                        <input type="text" inputmode="decimal" id="ctl_{{ $c['key'] }}" name="control[{{ $c['key'] }}]"
                                               value="{{ old('control.' . $c['key'], $c['old'] !== null ? $gh($c['old']) : '') }}" placeholder="Type it"
                                               class="form-control form-control-sm gl-old @error('control.' . $c['key']) is-invalid @enderror">
                                    @else
                                        {{ $c['old'] !== null ? $gh($c['old']) : '—' }}
                                    @endif
                                </td>
                                <td class="gl-num">{{ $gh($c['issobs']) }}</td>
                                <td class="gl-num {{ $c['status'] === 'off' ? 'text-danger fw-semibold' : '' }}">{{ $c['difference'] === null ? '—' : ($c['difference'] > 0 ? '+' : '') . $gh($c['difference']) }}</td>
                                <td>
                                    @if($c['empty'])<span class="gl-chip gl-match">Nothing to bring over</span>
                                    @elseif($c['status'] === 'match')<span class="gl-chip gl-match">Matches</span>
                                    @elseif($c['status'] === 'off')<span class="gl-chip gl-off">{{ $c['difference'] < 0 ? 'Short' : 'Over' }}</span>
                                    @else<span class="gl-chip gl-missing">Old figure needed</span>@endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @if($canEdit && ! $live)
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 p-3 border-top">
                        <span class="text-muted small">Type each total from the old system's reports. A control with nothing in either system needs no figure.</span>
                        <button type="submit" class="btn btn-outline-primary">Save figures</button>
                    </div>
                @endif
            </div>
        </form>

        {{-- Receivables by office and age --}}
        <div class="card mb-4">
            <div class="d-flex justify-content-between flex-wrap gap-2 p-3 border-bottom">
                <span class="fw-semibold text-body">Receivables by office and age</span>
                <span class="text-muted small">As at {{ $aging['as_of']->format('j M Y') }}, laid out like the old aged-debtors report</span>
            </div>
            @if(! $aging['rows'])
                <div class="p-4 text-muted">No open invoices yet.</div>
            @else
            <div class="table-responsive">
                <table class="table gl-table mb-0">
                    <thead><tr>
                        <th>Office</th>
                        @foreach($aging['bands'] as $label)<th class="text-end">{{ $label }}</th>@endforeach
                        <th class="text-end">Total</th>
                    </tr></thead>
                    <tbody>
                    @foreach($aging['rows'] as $r)
                        <tr>
                            <td>{{ $r['office'] }}</td>
                            @foreach(array_keys($aging['bands']) as $k)<td class="gl-num">{{ $r[$k] ? $gh($r[$k]) : '—' }}</td>@endforeach
                            <td class="gl-num fw-semibold">{{ $gh($r['owed']) }}</td>
                        </tr>
                    @endforeach
                    <tr class="table-light">
                        <td class="fw-semibold">All offices</td>
                        @foreach(array_keys($aging['bands']) as $k)<td class="gl-num fw-semibold">{{ $gh($aging['totals'][$k]) }}</td>@endforeach
                        <td class="gl-num fw-bold">{{ $gh($aging['totals']['owed']) }}</td>
                    </tr>
                    </tbody>
                </table>
            </div>
            <div class="p-3 small"><a href="{{ url('receivables/aged') }}">Open Aged receivables</a> to see each client.</div>
            @endif
        </div>

        {{-- Sign-off and go live --}}
        <div class="card mb-4">
            <div class="card-body">
                <p class="fw-semibold text-body mb-3">Sign-off</p>
                <div class="row g-3">
                    @foreach(\App\Support\GoLive::SIGNERS as $slot => $label)
                        @php $s = $signatures[$slot]; @endphp
                        <div class="col-md-6">
                            <div class="gl-sign {{ $s && $s['valid'] ? 'done' : '' }}">
                                <div class="fw-semibold text-body">{{ $label }}</div>
                                @if($s && $s['valid'])
                                    <div class="small"><i class="bx bx-check-circle text-success"></i> Checked these figures against the old system — {{ $s['name'] }}, {{ \Carbon\Carbon::parse($s['at'])->format('j M Y, H:i') }}</div>
                                @elseif($s)
                                    <div class="small text-warning">Signed by {{ $s['name'] }} on {{ \Carbon\Carbon::parse($s['at'])->format('j M, H:i') }}, but the figures have changed since. Sign again.</div>
                                @else
                                    <div class="small text-muted">Not signed yet.</div>
                                @endif
                                @if(! $live && $mySlot === $slot && ! ($s && $s['valid']))
                                    <form method="POST" action="{{ route('setup.golive.sign') }}" class="mt-2"
                                          onsubmit="var b=this.querySelector('button'); b.disabled=true; b.textContent='Signing…';">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-primary" @disabled(collect($controls)->contains(fn ($c) => $c['status'] !== 'match'))>I have checked these figures against the old system</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                @unless($live)
                    <div class="d-flex flex-wrap gap-3 align-items-center justify-content-between border-top pt-3 mt-4">
                        <div class="text-muted small" style="max-width:680px">
                            Going live locks the opening balances (accounts, open invoices, client credit, creditors, cash waiting to be banked).
                            After this, corrections go through the normal screens: receipts, credit notes, adjustments and creditor entries.
                            @if($waiting)<div class="text-danger mt-1">Waiting for: {{ implode('; ', $waiting) }}.</div>@endif
                        </div>
                        @if($canEdit)
                            <form method="POST" action="{{ route('setup.golive.go') }}" onsubmit="if(!confirm('Go live now? The opening balances will be locked.')) return false; var b=this.querySelector('button'); b.disabled=true; b.textContent='Going live…';">
                                @csrf
                                <button type="submit" class="btn btn-success" @disabled(! $ready)><i class="bx bx-rocket me-1"></i> Go live</button>
                            </form>
                        @endif
                    </div>
                @endunless
            </div>
        </div>
    </div>
    @endsection

</x-sales-dashboard>

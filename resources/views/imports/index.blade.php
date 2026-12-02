<x-sales-dashboard>

    @section('css')
    <style>
        .hub-card { background:#fff; border-radius:.5rem; box-shadow:0 2px 6px rgba(67,89,113,.12); }
        .hub-progress { height:10px; border-radius:5px; background:#eceef1; overflow:hidden; }
        .hub-progress > div { height:10px; background:#696cff; border-radius:5px; }
        .hub-row { display:flex; align-items:center; gap:1rem; padding:.9rem 1.5rem; border-bottom:1px solid #eceef1; }
        .hub-row:last-child { border-bottom:0; }
        .hub-row.next { background:rgba(105,108,255,.06); }
        .hub-num { width:1.9rem; height:1.9rem; border-radius:50%; flex:none; display:inline-flex; align-items:center; justify-content:center; font-weight:700; font-size:.85rem; background:#eceef1; color:#566a7f; }
        .hub-num.done { background:#e8fadf; color:#3a8a12; }
        .hub-num.next { background:#696cff; color:#fff; }
        .hub-row .t { font-weight:600; color:#384551; }
        .hub-row .d { font-size:.83rem; }
        .hub-ctl { padding:.8rem 0; border-bottom:1px solid #eceef1; }
        .hub-ctl:last-child { border-bottom:0; }
        .hub-ctl .v { font-size:1.15rem; font-weight:600; color:#384551; font-variant-numeric:tabular-nums; }
    </style>
    @endsection

    @section('content')
    @php
        $total = count($steps);
        $pct = $total ? round($doneCount / $total * 100) : 0;
        $nextKey = $next['key'] ?? null;
    @endphp
    <div class="container-xxl flex-grow-1 container-p-y">
        <x-back-link :href="route('company.settings')" label="Company settings" />
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 py-3 mb-1">
            <div>
                <h4 class="fw-bold mb-1"><span class="text-muted fw-light"><i class="bx bx-buildings"></i> Company setup /</span> Bring {{ company('legal_name') ?: 'the company' }} into ISSOBS</h4>
                <p class="text-muted mb-0">Each step shows a preview first; nothing is saved until you confirm.</p>
            </div>
            <div class="text-end">
                <span class="text-muted small d-block">Cut-over date</span>
                @if($cutover)<strong class="text-body">{{ \Carbon\Carbon::parse($cutover)->format('j M Y') }}</strong>
                @else<a href="{{ route('company.settings') }}">Set it in Company settings</a>@endif
            </div>
        </div>

        @include('flash-messages')
        @if($refusal)
            <div class="alert alert-secondary">{{ $refusal }}</div>
        @endif

        <div class="hub-card p-3 px-4 mb-4 d-flex flex-wrap align-items-center gap-4">
            <div class="flex-grow-1" style="min-width:260px">
                <div class="d-flex justify-content-between mb-2">
                    <strong class="text-body">{{ $doneCount }} of {{ $total }} steps done</strong>
                    @if($live)<span class="text-success fw-semibold"><i class="bx bx-check-circle"></i> Live since {{ $live->format('j M Y') }}</span>
                    @elseif($next)<span class="text-muted">Next: {{ $next['label'] }}</span>@endif
                </div>
                <div class="hub-progress" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Setup progress"><div style="width: {{ $pct }}%"></div></div>
            </div>
            @if($next && ! $live && ! $refusal)
                <a href="{{ $next['url'] }}" class="btn btn-primary">Continue: {{ $next['label'] }}</a>
            @endif
        </div>

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="hub-card">
                    <div class="px-4 py-3 border-bottom fw-semibold text-body">Steps, in order</div>
                    @foreach($steps as $i => $step)
                        @php $isNext = ! $live && $step['key'] === $nextKey; @endphp
                        <div class="hub-row {{ $isNext ? 'next' : '' }}">
                            <span class="hub-num {{ $step['done'] ? 'done' : ($isNext ? 'next' : '') }}">@if($step['done'])<i class="bx bx-check"></i>@else{{ $i + 1 }}@endif</span>
                            <div class="flex-grow-1" style="min-width:0">
                                <div class="t">{{ $step['label'] }}</div>
                                <div class="d text-muted">{{ $step['detail'] }}</div>
                                @if(! empty($step['locked']))
                                    <div class="d text-muted"><i class="bx bx-lock-alt"></i> Locked: the company is live.</div>
                                @elseif(! $step['done'] && ! empty($step['waits_for']))
                                    <div class="d text-muted">Usually after {{ implode(' and ', $step['waits_for']) }}.</div>
                                @endif
                            </div>
                            @if($step['url'] && ! ($refusal && ! in_array($step['key'], ['settings', 'employees', 'golive'], true)))
                                <a href="{{ $step['url'] }}" class="btn btn-sm text-nowrap {{ $isNext ? 'btn-primary' : 'btn-outline-primary' }}">{{ $step['action'] }}</a>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="col-lg-4">
                <div class="hub-card p-4">
                    <div class="fw-semibold text-body">Control totals</div>
                    <div class="text-muted small mb-2">ISSOBS against the old system{{ $cutover ? ', at ' . \Carbon\Carbon::parse($cutover)->format('j M Y') : '' }}</div>
                    @foreach($controls as $c)
                        <div class="hub-ctl">
                            <div class="d-flex justify-content-between small">
                                <span>{{ $c['label'] }}</span>
                                @if($c['empty'])<span class="text-muted">Nothing to bring over</span>
                                @elseif($c['status'] === 'match')<span class="text-success fw-semibold">Matches</span>
                                @elseif($c['status'] === 'off')<span class="text-danger fw-semibold">{{ $c['difference'] < 0 ? 'Short' : 'Over' }} {{ number_format(abs($c['difference']), 2) }}</span>
                                @else<span class="text-muted">Old figure needed</span>@endif
                            </div>
                            <div class="v">GH₵ {{ number_format($c['issobs'], 2) }}</div>
                            @if($c['old'] !== null && $c['status'] !== 'match')<div class="small text-muted">Old system says GH₵ {{ number_format($c['old'], 2) }}</div>@endif
                        </div>
                    @endforeach
                    <a href="{{ route('setup.golive') }}" class="btn btn-sm btn-outline-primary mt-3 w-100">Reconcile and go live</a>
                </div>
                @if(\App\Models\Invoice::where('origin', 'opening')->where('wht_before_golive', '>', 0)->exists())
                    <p class="mt-3 mb-0"><a href="{{ route('opening.wht') }}"><i class="bx bx-receipt"></i> WHT before go-live: certificates to collect</a></p>
                @endif
            </div>
        </div>
    </div>
    @endsection

</x-sales-dashboard>

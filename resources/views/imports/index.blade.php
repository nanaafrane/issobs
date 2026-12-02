<x-sales-dashboard>

    @section('css')
    <style>
        .imp-list .imp-row { display:flex; align-items:center; gap:1rem; padding:1rem 1.5rem; border-bottom:1px solid #eceef1; }
        .imp-list .imp-row:last-child { border-bottom:0; }
        .imp-num { width:2rem; height:2rem; border-radius:50%; flex:none; display:inline-flex; align-items:center; justify-content:center; font-weight:700; font-size:.9rem; background:#eceef1; color:#566a7f; }
        .imp-num.done { background:#e8fadf; color:#3a8a12; }
        .imp-row .t { font-weight:600; color:#384551; }
        .imp-row .d { font-size:.85rem; }
    </style>
    @endsection

    @section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        <x-back-link :href="route('company.settings')" label="Company settings" />
        <h4 class="fw-bold py-3 mb-1"><span class="text-muted fw-light"><i class="bx bx-buildings"></i> Company setup /</span> Import data</h4>
        <p class="text-muted mb-3">Bring a company's existing records into ISSOBS from Excel, in this order. Each import shows a preview first; nothing is saved until you confirm.</p>

        @include('flash-messages')
        @if($refusal)
            <div class="alert alert-secondary">{{ $refusal }}</div>
        @endif
        @unless(\App\Support\Company::prefixesSaved())
            <div class="alert alert-primary">Before importing, set the company's name and document prefixes in <a href="{{ route('company.settings') }}" class="alert-link">Company settings</a>.</div>
        @endunless

        <div class="card imp-list">
            @php $n = 0; @endphp
            @foreach($importers as $type => $importer)
                @php $n++; $d = $done->get($type); @endphp
                <div class="imp-row">
                    <span class="imp-num {{ $d ? 'done' : '' }}">@if($d)<i class="bx bx-check"></i>@else{{ $n }}@endif</span>
                    <div class="flex-grow-1" style="min-width:0">
                        <div class="t">{{ $importer->label() }}</div>
                        <div class="d text-muted">
                            @if($d)
                                {{ number_format($d->created) }} imported in {{ $d->uploads }} {{ \Illuminate\Support\Str::plural('upload', $d->uploads) }} · last {{ \Carbon\Carbon::parse($d->last_at)->format('j M Y, H:i') }}
                            @else
                                {{ $importer->description() }}
                                @if($existing[$type]) <span class="text-nowrap">· {{ number_format($existing[$type]) }} already in ISSOBS</span>@endif
                            @endif
                        </div>
                    </div>
                    @unless($refusal)
                        <a href="{{ route('setup.import.type', $type) }}" class="btn btn-sm {{ $d ? 'btn-outline-primary' : 'btn-primary' }}">{{ $d ? 'Import more' : 'Start' }}</a>
                    @endunless
                </div>
            @endforeach
            <div class="imp-row">
                <span class="imp-num">{{ $n + 1 }}</span>
                <div class="flex-grow-1">
                    <div class="t">Employees</div>
                    <div class="d text-muted">Staff, pay details and the clients they are posted to: Employees › Bulk upload.</div>
                </div>
                <a href="{{ route('employees.import') }}" class="btn btn-sm btn-outline-primary">Open</a>
            </div>
        </div>
        @if(\App\Models\Invoice::where('origin', 'opening')->where('wht_before_golive', '>', 0)->exists())
            <p class="mt-3 mb-0"><a href="{{ route('opening.wht') }}"><i class="bx bx-receipt"></i> WHT before go-live: certificates to collect</a></p>
        @endif
        <p class="text-muted small mt-3">Still to come: creditors and undeposited cash, then reconcile and go live.</p>
    </div>
    @endsection

</x-sales-dashboard>

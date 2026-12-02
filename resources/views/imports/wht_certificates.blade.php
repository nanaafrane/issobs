<x-sales-dashboard>

    @section('css')
    <style>
        .wc-metric { background:#fff; border-radius:.5rem; box-shadow:0 2px 6px rgba(67,89,113,.12); padding:.9rem 1.1rem; height:100%; }
        .wc-metric .v { font-size:1.4rem; font-weight:600; color:#384551; font-variant-numeric:tabular-nums; }
        #wcRows td { vertical-align:middle; font-size:.875rem; }
        #wcRows .num { text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap; }
    </style>
    @endsection

    @section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        <x-back-link :href="route('setup.import')" label="Import data" />
        <h4 class="fw-bold py-3 mb-1"><span class="text-muted fw-light"><i class="bx bx-buildings"></i> Company setup /</span> WHT before go-live</h4>
        <p class="text-muted mb-3">Tax clients withheld in the old system on invoices still open at the cut-over date. Record each WHT certificate as it comes in; a blank one is still to collect from the client.</p>

        @include('flash-messages')
        @if($errors->any())
            <div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
        @endif

        <div class="row g-3 mb-3">
            <div class="col-6 col-lg-3"><div class="wc-metric"><div class="text-muted small">WHT withheld before go-live</div><div class="v">GH₵ {{ number_format($totals['wht'], 2) }}</div></div></div>
            <div class="col-6 col-lg-3"><div class="wc-metric"><div class="text-muted small">7% VAT withheld before go-live</div><div class="v">GH₵ {{ number_format($totals['vat7'], 2) }}</div></div></div>
            <div class="col-6 col-lg-3"><div class="wc-metric"><div class="text-muted small">Certificates still to collect</div><div class="v {{ $totals['to_collect_count'] ? 'text-warning' : 'text-success' }}">{{ $totals['to_collect_count'] }}</div></div></div>
            <div class="col-6 col-lg-3"><div class="wc-metric"><div class="text-muted small">WHT on those</div><div class="v">GH₵ {{ number_format($totals['to_collect'], 2) }}</div></div></div>
        </div>

        <div class="card">
            <div class="d-flex flex-wrap gap-2 align-items-center p-3 border-bottom">
                <a href="{{ route('opening.wht', ['show' => 'to_collect']) }}" class="btn btn-sm {{ $show === 'to_collect' ? 'btn-primary' : 'btn-outline-secondary' }}">Still to collect {{ $totals['to_collect_count'] }}</a>
                <a href="{{ route('opening.wht', ['show' => 'all']) }}" class="btn btn-sm {{ $show === 'all' ? 'btn-primary' : 'btn-outline-secondary' }}">All {{ $totals['count'] }}</a>
            </div>
            @if($rows->isEmpty())
                <div class="p-4 text-muted">{{ $show === 'all' ? 'No tax withheld before go-live was imported.' : 'Every certificate has been collected.' }}</div>
            @else
            <div class="table-responsive">
                <table class="table mb-0" id="wcRows">
                    <thead><tr>
                        <th>Client</th><th>Invoice</th><th>Month</th>
                        <th class="text-end">WHT (GH₵)</th><th class="text-end">7% VAT (GH₵)</th><th style="min-width:260px">WHT certificate no.</th>
                    </tr></thead>
                    <tbody>
                    @foreach($rows as $inv)
                        <tr>
                            <td>{{ $inv->client ? \App\Support\Imports\Importers\OpeningInvoicesImporter::clientLabel($inv->client) : '—' }}@if($inv->client?->code)<div class="small text-muted">{{ $inv->client->code }}</div>@endif</td>
                            <td><a href="{{ route('invoice.show', ['invoice' => $inv->id]) }}">{{ invoice_no($inv->id) }}</a><div class="small text-muted">old {{ $inv->legacy_number }}</div></td>
                            <td>{{ $inv->invoice_month?->format('M Y') }}</td>
                            <td class="num">{{ (float) $inv->wht_before_golive > 0 ? number_format($inv->wht_before_golive, 2) : '—' }}</td>
                            <td class="num">{{ (float) $inv->vat7_before_golive > 0 ? number_format($inv->vat7_before_golive, 2) : '—' }}</td>
                            <td>
                                @if((float) $inv->wht_before_golive > 0)
                                    @if($canEdit)
                                        <form method="POST" action="{{ route('opening.wht.update', $inv) }}" class="d-flex gap-2">
                                            @csrf @method('PUT')
                                            <label class="visually-hidden" for="cert{{ $inv->id }}">WHT certificate for {{ invoice_no($inv->id) }}</label>
                                            <input type="text" name="wht_certificate_ref" id="cert{{ $inv->id }}" value="{{ $inv->wht_certificate_ref }}" maxlength="60"
                                                   placeholder="Still to collect" class="form-control form-control-sm">
                                            <button type="submit" class="btn btn-sm btn-outline-primary">Save</button>
                                        </form>
                                    @else
                                        {{ $inv->wht_certificate_ref ?: 'Still to collect' }}
                                    @endif
                                @else
                                    <span class="text-muted small">No WHT</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </div>
    </div>
    @endsection

</x-sales-dashboard>

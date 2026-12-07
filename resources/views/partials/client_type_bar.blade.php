{{--
    Switch + split totals for list pages: All / Standard / State with counts, and (when showing
    all) how the amount divides.
        @include('partials.client_type_bar', ['typeCounts' => $typeCounts, 'typeSplit' => $typeSplit, 'key' => 'total', 'label' => 'Outstanding'])
--}}
@php $key = $key ?? null; @endphp
<div class="d-flex flex-wrap align-items-center gap-3 mb-3 client-type-bar">
    <x-client-type-filter :counts="$typeCounts" />
    @if($key && ! \App\Support\ClientType::fromRequest())
        <div class="small">
            <span class="text-muted">{{ $label ?? 'Total' }} by client type:</span>
            <x-client-type-split :split="$typeSplit" :key="$key" money class="d-inline" />
        </div>
    @endif
</div>

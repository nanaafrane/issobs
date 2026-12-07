{{-- "State" badge beside a client name (nothing for standard clients, to keep lists calm). :client = model/row/value. --}}
@props(['client' => null, 'showStandard' => false])
@if(\App\Support\ClientType::isState($client))
    <span {{ $attributes->merge(['class' => 'badge bg-label-danger ms-1 align-middle']) }} title="State institution (withholds 7% VAT)">State</span>
@elseif($showStandard)
    <span {{ $attributes->merge(['class' => 'badge bg-label-secondary ms-1 align-middle']) }}>Standard</span>
@endif

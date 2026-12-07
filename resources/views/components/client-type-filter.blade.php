{{--
    All / Standard / State institutions switch for lists and reports (App\Support\ClientType).
    Links keep the page's other filters. Usage:
        <x-client-type-filter :counts="['all' => 248, 'standard' => 201, 'state' => 47]" />
    counts are optional; label-free when omitted.
--}}
@props(['counts' => null, 'current' => \App\Support\ClientType::fromRequest(), 'size' => 'sm'])
@php
    $opts = [
        null => ['All clients', 'all', 'bx-group'],
        \App\Support\ClientType::STANDARD => ['Standard', 'standard', 'bx-briefcase'],
        \App\Support\ClientType::STATE => ['State institutions', 'state', 'bx-buildings'],
    ];
@endphp
<div {{ $attributes->merge(['class' => 'client-type-filter btn-group btn-group-' . $size . ' flex-wrap']) }} role="group" aria-label="Client type">
    @foreach($opts as $type => [$label, $key, $icon])
        @php $on = ($current ?? null) === ($type ?: null); @endphp
        <a href="{{ \App\Support\ClientType::url($type ?: null) }}"
           class="btn {{ $on ? ($key === 'state' ? 'btn-danger' : 'btn-primary') : 'btn-outline-secondary' }}"
           @if($on) aria-current="true" @endif>
            <i class="bx {{ $icon }} me-1"></i>{{ $label }}
            @if(is_array($counts) && array_key_exists($key, $counts))
                <span class="badge rounded-pill ms-1 {{ $on ? 'bg-white text-dark' : 'bg-label-secondary' }}">{{ number_format((int) $counts[$key]) }}</span>
            @endif
        </a>
    @endforeach
</div>

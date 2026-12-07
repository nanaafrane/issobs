{{--
    "Standard … · State …" line under a KPI (App\Support\ClientType::split()).
        <x-client-type-split :split="$split" key="received" money />   amounts (GH₵, with share)
        <x-client-type-split :split="$split" />                         counts
--}}
@props(['split' => [], 'key' => 'cnt', 'money' => false])
@php
    $std = (float) ($split['standard'][$key] ?? 0);
    $state = (float) ($split['state'][$key] ?? 0);
    $all = $std + $state;
    $fmt = fn ($v) => $money ? 'GH₵ ' . number_format($v, 2) : number_format($v);
    $pct = fn ($v) => $all > 0 ? ' (' . round($v / $all * 100) . '%)' : '';
@endphp
<div {{ $attributes->merge(['class' => 'client-type-split small text-muted mt-1']) }}>
    <span class="text-nowrap"><span class="d-inline-block rounded-circle bg-primary me-1" style="width:.5rem;height:.5rem"></span>Standard {{ $fmt($std) }}{{ $pct($std) }}</span>
    <span class="mx-1">·</span>
    <span class="text-nowrap"><span class="d-inline-block rounded-circle bg-danger me-1" style="width:.5rem;height:.5rem"></span>State {{ $fmt($state) }}{{ $pct($state) }}</span>
</div>

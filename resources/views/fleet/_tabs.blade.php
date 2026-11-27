{{-- Tabs across the fleet pages. @include('fleet._tabs', ['active' => 'fuel']) --}}
@php
    $tabs = [
        'vehicles' => ['Vehicles', 'fleet.vehicles', 'bx-car'],
        'fuel' => ['Fuel', 'fleet.fuel', 'bx-gas-pump'],
        'payouts' => ['Fuel pay-outs', 'fleet.fuel.payouts', 'bx-money-withdraw'],
        'maintenance' => ['Maintenance', 'fleet.maintenance', 'bx-wrench'],
        'types' => ['Maintenance types', 'fleet.maintenance.types', 'bx-list-ul'],
        'report' => ['Monthly cost', 'fleet.report', 'bx-bar-chart-alt-2'],
    ];
    // Only the tabs the user can open (a Director sees the report alone).
    $tabs = collect($tabs)->filter(fn ($t) => \App\Support\Access\Reach::route($t[1]))->map(fn ($t) => [$t[0], route($t[1]), $t[2]])->all();
@endphp
<ul class="nav nav-pills flex-wrap gap-1 mb-3 no-print">
    @foreach($tabs as $key => [$label, $href, $icon])
        <li class="nav-item"><a href="{{ $href }}" @class(['nav-link py-1 px-3', 'active' => ($active ?? '') === $key])><i class="bx {{ $icon }} me-1"></i>{{ $label }}</a></li>
    @endforeach
</ul>

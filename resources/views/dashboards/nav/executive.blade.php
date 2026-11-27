{{-- Side menu of the Executive dashboard: the dashboards and every report the user may open. --}}
@php
    $menuAccess = \App\Support\Access\Access::for(Auth::user());
    $menuTiles = \App\Support\Dashboards\ExecutiveDashboard::reportTiles(
        \App\Support\Dashboards\DashboardContext::fromRequest(request(), Auth::user(), \App\Support\Dashboards\DashboardContext::EXECUTIVE),
        $menuAccess
    );
@endphp
<aside id="layout-menu" class="layout-menu menu-vertical menu bg-menu-theme">
  <div class="app-brand demo">
    <a href="{{ url('home') }}" class="app-brand-link">
      <span class="app-brand-logo demo"><img width="70px" src="{{ asset('img/icons/brands/issobs.png') }}" alt=""></span>
      <span class="app-brand-text demo menu-text fw-bold ms-2">ISSOBS</span>
    </a>
    <a href="javascript:void(0);" class="layout-menu-toggle menu-link text-large ms-auto">
      <i class="bx bx-chevron-left d-block d-xl-none align-middle"></i>
    </a>
  </div>
  <div class="menu-divider mt-0"></div>
  <div class="menu-inner-shadow"></div>

  <ul class="menu-inner py-1">
    <li class="menu-item {{ request()->is('home') || request()->is('dashboard/executive') ? 'active' : '' }}">
      <a href="{{ route('dashboard.show', ['board' => 'executive']) }}" class="menu-link">
        <i class="menu-icon tf-icons bx bx-home-smile"></i>
        <div class="text-truncate">Executive dashboard</div>
      </a>
    </li>
    <li class="menu-item">
      <a href="{{ route('approvals.index') }}" class="menu-link">
        <i class="menu-icon tf-icons bx bx-bell"></i>
        <div class="text-truncate">Waiting for me</div>
      </a>
    </li>

    <li class="menu-header small text-uppercase"><span class="menu-header-text">Reports</span></li>
    @foreach($menuTiles as $tile)
      @if($tile['links'])
        <li class="menu-item">
          <a href="javascript:void(0);" class="menu-link menu-toggle">
            <i class="menu-icon tf-icons bx bx-bar-chart-alt-2"></i>
            <div class="text-truncate">{{ $tile['label'] }}</div>
          </a>
          <ul class="menu-sub">
            @foreach($tile['links'] as [$label, $url])
              <li class="menu-item"><a href="{{ $url }}" class="menu-link"><div class="text-truncate">{{ $label }}</div></a></li>
            @endforeach
          </ul>
        </li>
      @endif
    @endforeach
  </ul>
</aside>

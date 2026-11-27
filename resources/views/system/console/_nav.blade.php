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
    <li class="menu-header small text-uppercase"><span class="menu-header-text">System console</span></li>
    <li class="menu-item {{ request()->routeIs('system.index') ? 'active' : '' }}">
      <a href="{{ route('system.index') }}" class="menu-link"><i class="menu-icon tf-icons bx bx-pulse"></i><div class="text-truncate">Health</div></a>
    </li>
    <li class="menu-item {{ request()->routeIs('system.tables', 'system.browse', 'system.row', 'system.create') ? 'active' : '' }}">
      <a href="{{ route('system.tables') }}" class="menu-link"><i class="menu-icon tf-icons bx bx-data"></i><div class="text-truncate">Data (all tables)</div></a>
    </li>
    <li class="menu-item {{ request()->routeIs('system.changes') ? 'active' : '' }}">
      <a href="{{ route('system.changes') }}" class="menu-link"><i class="menu-icon tf-icons bx bx-history"></i><div class="text-truncate">Change log</div></a>
    </li>
    <li class="menu-item {{ request()->routeIs('system.maintenance') ? 'active' : '' }}">
      <a href="{{ route('system.maintenance') }}" class="menu-link"><i class="menu-icon tf-icons bx bx-wrench"></i><div class="text-truncate">Maintenance</div></a>
    </li>

    <li class="menu-header small text-uppercase"><span class="menu-header-text">Business</span></li>
    <li class="menu-item">
      <a href="{{ route('dashboard.show', ['board' => 'executive']) }}" class="menu-link"><i class="menu-icon tf-icons bx bx-bar-chart-alt-2"></i><div class="text-truncate">Dashboards</div></a>
    </li>
    <li class="menu-item">
      <a href="{{ route('access.index') }}" class="menu-link"><i class="menu-icon tf-icons bx bx-lock-open-alt"></i><div class="text-truncate">Access (modules &amp; actions)</div></a>
    </li>
    <li class="menu-item">
      <a href="{{ url('staff') }}" class="menu-link"><i class="menu-icon tf-icons bx bx-group"></i><div class="text-truncate">Staff</div></a>
    </li>
    <li class="menu-item">
      <a href="{{ url('departments') }}" class="menu-link"><i class="menu-icon tf-icons bx bx-buildings"></i><div class="text-truncate">Departments &amp; roles</div></a>
    </li>
  </ul>
</aside>

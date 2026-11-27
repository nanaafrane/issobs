{{-- Side menu of the access screens. --}}
<aside id="layout-menu" class="layout-menu menu-vertical menu bg-menu-theme">
    <div class="app-brand demo">
        <a href="{{ url('home') }}" class="app-brand-link">
            <span class="app-brand-logo demo">
                <img width="70px" src="{{ asset('img/icons/brands/issobs.png') }}" alt="">
            </span>
            <span class="app-brand-text demo menu-text fw-bold ms-2">ISSOBS</span>
        </a>
        <a href="javascript:void(0);" class="layout-menu-toggle menu-link text-large ms-auto">
            <i class="bx bx-chevron-left d-block d-xl-none align-middle"></i>
        </a>
    </div>

    <div class="menu-divider mt-0"></div>
    <div class="menu-inner-shadow"></div>

    <ul class="menu-inner py-1">
        <li class="menu-item">
            <a href="{{ url('home') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-home-smile"></i>
                <div class="text-truncate">Dashboard</div>
            </a>
        </li>

        <li class="menu-header small text-uppercase"><span class="menu-header-text">Staff &amp; access</span></li>
        <li class="menu-item">
            <a href="{{ url('staff') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-group"></i>
                <div class="text-truncate">Staff list</div>
            </a>
        </li>
        <li class="menu-item">
            <a href="{{ url('staffAdd') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-user-plus"></i>
                <div class="text-truncate">Register staff</div>
            </a>
        </li>
        <li class="menu-item">
            <a href="{{ url('departments') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-buildings"></i>
                <div class="text-truncate">Departments &amp; roles</div>
            </a>
        </li>
        <li class="menu-item {{ request()->routeIs('access.index') && request('tab') !== 'users' ? 'active' : '' }}">
            <a href="{{ route('access.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-lock-open-alt"></i>
                <div class="text-truncate">Access by role</div>
            </a>
        </li>
        <li class="menu-item {{ request()->routeIs('access.index') && request('tab') === 'users' ? 'active' : '' }}">
            <a href="{{ route('access.index', ['tab' => 'users']) }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-user-check"></i>
                <div class="text-truncate">Access by user</div>
            </a>
        </li>
    </ul>
</aside>

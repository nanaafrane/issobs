{{-- The one side menu (config/menu.php, App\Support\Menu): a link shows when the user
     has the permission its page needs. Nothing here checks a role or department. --}}
@once
@php($menu = \App\Support\Menu::for(Auth::user()))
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
    @foreach($menu as $section)
      @if($section['heading'])
        <li class="menu-header small text-uppercase"><span class="menu-header-text {{ $section['class'] }}">{{ $section['heading'] }}</span></li>
      @endif
      @foreach($section['items'] as $entry)
        @isset($entry['links'])
          <li @class(['menu-item', 'active open' => $entry['open']])>
            <a href="javascript:void(0);" class="menu-link menu-toggle">
              <i class="menu-icon tf-icons {{ $entry['icon'] ?? 'bx bx-circle' }} me-2"></i>
              <div class="text-truncate"><strong>{{ $entry['label'] }}</strong></div>
            </a>
            <ul class="menu-sub">
              @foreach($entry['links'] as $link)
                <li @class(['menu-item', 'active' => $link['active']])>
                  <a href="{{ $link['href'] }}" class="menu-link"><div class="text-truncate">{{ $link['label'] }}</div></a>
                </li>
              @endforeach
            </ul>
          </li>
        @else
          <li @class(['menu-item', 'active' => $entry['active']])>
            <a href="{{ $entry['href'] }}" class="menu-link">
              <i class="menu-icon tf-icons {{ $entry['icon'] ?? 'bx bx-circle' }} me-2"></i>
              <div class="text-truncate" data-i18n="{{ $entry['i18n'] ?? $entry['label'] }}">{{ $entry['label'] }}</div>
            </a>
          </li>
        @endisset
      @endforeach
    @endforeach
  </ul>
</aside>
@endonce

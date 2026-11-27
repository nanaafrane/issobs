<x-sales-dashboard>

  @php
      $user = Auth::user();
      $canViewInvoices = $user?->hasRole(['Invoice','Finance Manager', 'Director']) ?? false;
      $canViewReceipts = $user?->hasRole(['Finance Manager', 'Manager','Admin Assistant']) ?? false;
      $canManageFinance = $user?->hasRole(['Finance Manager']) ?? false;
      $canManageOperations = $user?->hasRole(['Invoice' ,'Director', 'Manager', 'Admin Assistant']) ?? false;
      $canViewAccounts = $user?->hasRole(['Finance Manager', 'Director']) ?? false;
      $canViewPayroll = ($user?->hasPermission('Accounts') ?? false) && ($user?->hasRole(['Invoice', 'Officer', 'Director', 'Finance Manager']) ?? false);
  @endphp

    @section('css')
    <style>tr.ot-highlight > td { background: #fff4d6 !important; } tr.ot-highlight { outline: 2px solid #f0ad4e; outline-offset: -2px; } tr[id^="ot-"] { scroll-margin-top: 120px; }</style>
    <link href="{{ asset('libs/select2/4.1.0-rc.0/css/select2.min.css') }}" rel="stylesheet" />
    <style>
        .ot-card { border-radius: 12px; border: 1px solid #e5e7eb; }
        .ot-card .card-header { background: #f9fafb; border-bottom: 1px solid #e5e7eb; }
        .shift-total { font-size: 1.4rem; font-weight: 700; }
        .ot-kpi { border-radius: 10px; padding: .9rem 1.1rem; color: #fff; }
        .ot-kpi small { opacity: .85; }
        .ot-kpi .value { font-size: 1.35rem; font-weight: 700; }
        .quick-row td { vertical-align: middle; padding: .35rem; }
        .quick-row .form-control, .quick-row .select2-container { min-width: 130px; }
        table.ot-table td, table.ot-table th { white-space: nowrap; font-size: .85rem; }
        .badge-shift-day { background: #fef3c7; color: #92400e; }
        .badge-shift-night { background: #1f2937; color: #fff; }
        .stage-dot { width: 9px; height: 9px; border-radius: 50%; display:inline-block; }
        .stage-dot.approved { background:#16a34a; } .stage-dot.rejected{background:#dc2626;}
        .stage-dot.pending{background:#f59e0b;} .stage-dot.waiting{background:#d1d5db;}
    </style>
    @endsection

    @section('side_nav')
  <aside id="layout-menu" class="layout-menu menu-vertical menu bg-menu-theme">
    <div class="app-brand demo">
      <a href="#" class="app-brand-link">
        <span class="app-brand-logo demo">
          <img width="70px" src="{{asset('img/icons/brands/issobs.png')}}" alt="">
          <!-- Logo -->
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
      <!-- Dashboards -->
      <li class="menu-item ">
        <a href="javascript:void(0);" class="menu-link menu-toggle">
          <i class="menu-icon tf-icons bx bx-home-smile"></i>
          <div class="text-truncate" data-i18n="Dashboards">Dashboard</div>
        </a>
        <ul class="menu-sub">
          <li class="menu-item">
            <a href="{{url('home')}}" class="menu-link">
              <div class="text-truncate" data-i18n="Dashboard">Dashboard</div>
            </a>
          </li>
        </ul>
      </li>
      <!-- Components -->
      <li class="menu-header small text-uppercase"><span class="menu-header-text">Management</span></li>
       @if(Auth::user()->hasRole(['Manager']))
      <li class="menu-item">
        <a href="javascript:void(0);" class="menu-link menu-toggle">
          <i class="menu-icon tf-icons bx bx-bxs-group"></i>
          <div class="text-truncate" data-i18n="Staffs">System Users</div>
        </a>
        <ul class="menu-sub">
          <li class="menu-item">
            <a href="{{url('staffAdd')}}" class="menu-link">
              <div class="text-truncate" data-i18n="SRegister">Register</div>
            </a>
          </li>
          <li class="menu-item">
            <a href="{{url('staff')}}" class="menu-link">
              <div class="text-truncate" data-i18n="SList">List</div>
            </a>
          </li>
        </ul>
      </li>
      @endif
      <li class="menu-item ">
        <a href="javascript:void(0);" class="menu-link menu-toggle">
          <i class="menu-icon tf-icons bx bxs-user-account"></i>
          <div class="text-truncate" data-i18n="Staffs">Employees</div>
        </a>
        <ul class="menu-sub">
          <li class="menu-item ">
            <a href="{{url('employees/create')}}" class="menu-link">
              <div class="text-truncate" data-i18n="SRegister">Register</div>
            </a>
          </li>

          <li class="menu-item">
            <a href="{{url('employees')}}" class="menu-link">
              <div class="text-truncate" data-i18n="SList">List</div>
            </a>
          </li>

          <li class="menu-item">
            <a href="{{url('employeesPending')}}" class="menu-link">
              <div class="text-truncate" data-i18n="SList">Pending</div>
            </a>
          </li>
        </ul>
      </li>

      <li class="menu-item">
        <a href="javascript:void(0);" class="menu-link menu-toggle">
          <i class="menu-icon tf-icons bx bx-bxs-user-detail"></i>
          <div class="text-truncate" data-i18n="Clients">Clients</div>
        </a>
        <ul class="menu-sub">
          <li class="menu-item">
            <a href="{{url('client/create')}}" class="menu-link">
              <div class="text-truncate" data-i18n="CRegister">Register</div>
            </a>
          </li>
          <li class="menu-item">
            <a href="{{url('client')}}" class="menu-link">
              <div class="text-truncate" data-i18n="CList">List</div>
            </a>
          </li>
        </ul>
      </li>
      @if(Auth::user()->hasRole(['Manager']))

      <li class="menu-item">
        <a href="{{url('departments')}}" class="menu-link">
          <i class="menu-icon tf-icons bx bxs-buildings"></i>
          <div class="text-truncate" data-i18n="depnroles">Department & Roles </div>
        </a>
      </li>
        @can('manage-access')
        <li class="menu-item">
            <a href="{{ route('access.index') }}" class="menu-link">
            <i class="menu-icon tf-icons bx bx-lock-open-alt"></i>
            <div class="text-truncate">Access (modules &amp; actions)</div>
            </a>
        </li>
        @endcan

      <li class="menu-item">
        <a href="{{url('field')}}" class="menu-link">
          <i class="menu-icon tf-icons bx bx-bxs-location-plus"></i>
          <div class="text-truncate" data-i18n="fOffices">Field Offices</div>
        </a>
      </li>

      <li class="menu-header small text-uppercase"> <span class="menu-header-text text-danger">Accounts</span></li>
      <li class="menu-item active open">
          <a href="javascript:void(0);" class="menu-link menu-toggle"><i class="menu-icon tf-icons bx bx-time-five bg-danger"></i><div>Overtime</div></a>
          <ul class="menu-sub">
              <li class="menu-item active"><a href="{{url('overtime')}}" class="menu-link"><div>Daily Entry</div></a></li>
              <li class="menu-item"><a href="{{url('overtime-report')}}" class="menu-link"><div>Reports</div></a></li>
          </ul>
      </li>
        </ul>
      </li>

      @endif

    </ul>
  </aside>
    @endsection

    @section('content')
    <div class="container-xxl flex-grow-1 container-p-y">

        <div class="row mb-4">
            <div class="col-12 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h3 class="mb-0"><i class="bx bx-time-five"></i> Overtime — Daily Entry</h3>
                <a href="{{ url('overtime-report') }}" class="btn btn-outline-dark btn-sm"><i class="bx bx-bar-chart-alt-2"></i> View Reports</a>
            </div>
        </div>

        <div class="card-header ml-2 d-none d-lg-block">
            @include('flash-messages')
        </div>

        @include('overtime._shortage_banner')

        <form method="GET" action="{{ url('overtime') }}" class="row g-2 align-items-end mb-4">
            <div class="col-auto">
                <label class="form-label small mb-0">Date</label>
                <input type="date" name="date" value="{{ $date->format('Y-m-d') }}" class="form-control form-control-sm" max="{{ now()->format('Y-m-d') }}" onchange="this.form.submit()">
            </div>
            @if($fields->count() > 1 || Auth::user()->hasRole(['Finance Manager','Director']))
            <div class="col-auto">
                <label class="form-label small mb-0">Field Office</label>
                <select name="field_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    @foreach(\App\Models\Field::all() as $f)
                        <option value="{{ $f->id }}" @selected($fieldId == $f->id)>{{ $f->name }}</option>
                    @endforeach
                </select>
            </div>
            @endif
        </form>

        <div class="row g-3 mb-4">
            <div class="col-lg-3 col-6"><div class="ot-kpi" style="background:#111827;"><small>DAY TOTAL — {{ $date->format('d M') }}</small><div class="value">GH&#x20B5; {{ number_format($dayTotal,2) }}</div></div></div>
            <div class="col-lg-3 col-6"><div class="ot-kpi" style="background:#374151;"><small>NIGHT TOTAL — {{ $date->format('d M') }}</small><div class="value">GH&#x20B5; {{ number_format($nightTotal,2) }}</div></div></div>
            <div class="col-lg-3 col-6"><div class="ot-kpi" style="background:#b45309;"><small>THIS WEEK</small><div class="value">GH&#x20B5; {{ number_format($weekTotal,2) }}</div></div></div>
            <div class="col-lg-3 col-6"><div class="ot-kpi" style="background:#7c3aed;"><small>THIS MONTH</small><div class="value">GH&#x20B5; {{ number_format($monthTotal,2) }}</div></div></div>
        </div>

        @foreach(['day' => ['label' => 'Day Shift', 'rows' => $day, 'total' => $dayTotal, 'badge' => 'badge-shift-day'],
                  'night' => ['label' => 'Night Shift', 'rows' => $night, 'total' => $nightTotal, 'badge' => 'badge-shift-night']] as $shiftKey => $shiftData)
        <div class="card ot-card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong><span class="badge {{ $shiftData['badge'] }}">{{ $shiftData['label'] }}</span></strong>
                <span class="shift-total">GH&#x20B5; {{ number_format($shiftData['total'], 2) }}</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm ot-table mb-0" id="ot-table-{{ $shiftKey }}">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Absent / Post Vacant</th>
                            <th>Client / Site</th>
                            <th>O.T Employee</th>
                            <th>Officer On Duty</th>
                            <th>Reason</th>
                            <th>Amount</th>
                            <th>Phone</th>
                            <th>Approval</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($shiftData['rows'] as $key => $row)
                        <tr data-id="{{ $row->id }}" id="ot-{{ $row->id }}" @class(['ot-highlight' => (int) request('highlight') === $row->id])>
                            <td>{{ $key + 1 }}</td>
                            <td>{{ $row->absentLabel() }}@if($row->absentEmployee)<div>@include('partials.guard_contact', ['emp' => $row->absentEmployee])</div>@endif</td>
                            <td>{{ $row->clientLabel() }}</td>
                            <td><strong>{{ $row->otEmployee?->name }}</strong><div>@include('partials.guard_contact', ['emp' => $row->otEmployee])</div></td>
                            <td>{{ $row->officer?->name }}<div>@include('partials.guard_contact', ['emp' => $row->officer])</div></td>
                            <td>
                                <span class="badge ot-type ot-type-{{ $row->type ?? 'other' }}">{{ $row->typeLabel() }}</span>
                                {{ $row->reason }}@include('overtime._attendance_badge')
                                @foreach((array) $row->checks as $check)
                                    <div class="small ot-warn"><i class="bx bx-error"></i> {{ $check }}</div>
                                @endforeach
                            </td>
                            <td class="text-nowrap">GH&#x20B5; {{ number_format($row->amount, 2) }}
                                <div class="small {{ $row->pay_by === 'salary' ? 'text-primary' : 'text-muted' }}">{{ $row->payByLabel() }}{{ $row->payout_id ? ' · pay-out #' . $row->payout_id : '' }}</div>
                                @if($row->pay_note)<div class="small text-muted" title="Why cash">{{ $row->pay_note }}</div>@endif
                            </td>
                            <td>{{ $row->phone_number }}</td>
                            <td>
                                @foreach($row->approvalTimeline() as $stage)
                                    <span class="stage-dot {{ $stage['status'] }}" title="{{ $stage['label'] }}: {{ $stage['status'] }}"></span>
                                @endforeach
                                @if($row->currentStage() && $row->canActOnStage(Auth::user(), $row->currentStage()))
                                    <form action="{{ url('overtime/'.$row->id.'/approve') }}" method="POST" class="d-inline">@csrf<button class="btn btn-link btn-sm p-0 text-success" title="Approve"><i class="bx bx-check"></i></button></form>
                                    <form action="{{ url('overtime/'.$row->id.'/reject') }}" method="POST" class="d-inline">@csrf<button class="btn btn-link btn-sm p-0 text-danger" title="Reject"><i class="bx bx-x"></i></button></form>
                                @endif
                            </td>
                            <td>
                                @if($row->isEditableBy(Auth::user()))
                                <form action="{{ url('overtime/'.$row->id) }}" method="POST" onsubmit="return confirm('Delete this entry?');" class="d-inline">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-link btn-sm p-0 text-danger"><i class="bx bx-trash"></i></button>
                                </form>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="quick-row table-light">
                            <td colspan="10">
                                <form class="ot-quick-form" data-shift="{{ $shiftKey }}">
                                    @csrf
                                    <input type="hidden" name="entry_date" value="{{ $date->format('Y-m-d') }}">
                                    <input type="hidden" name="shift" value="{{ $shiftKey }}">
                                    <input type="hidden" name="field_id" value="{{ $fieldId }}">

                                    <div class="ot-types mb-2">
                                        <span class="small fw-semibold me-1">Type:</span>
                                        @foreach(\App\Support\OvertimePay::TYPES as $tk => $tl)
                                            <input type="radio" class="btn-check" name="type" value="{{ $tk }}" id="type-{{ $shiftKey }}-{{ $tk }}" autocomplete="off" @checked($tk === 'replacement')>
                                            <label class="btn btn-sm btn-outline-dark py-0" for="type-{{ $shiftKey }}-{{ $tk }}">{{ $tl }}</label>
                                        @endforeach
                                        <span class="small text-muted ms-2 ot-type-help"></span>
                                    </div>
                                    <div class="ot-steps">
                                        <div class="ot-step">
                                            <label class="ot-step-label"><span class="ot-num">1</span> Client / post</label>
                                            <select class="form-select form-select-sm ot-select-client" name="client_id" data-placeholder="Choose the client"></select>
                                            <a href="#" class="ot-site-toggle small">Site not in the list?</a>
                                            <input type="text" class="form-control form-control-sm mt-1 d-none" name="client_site_note" placeholder="Type the site / post name">
                                        </div>

                                        <div class="ot-step">
                                            <label class="ot-step-label"><span class="ot-num">2</span> <span class="ot-absent-label">Who didn't show up?</span></label>
                                            <div class="small text-muted ot-noabsent d-none">Nobody absent.</div>
                                            <select class="form-select form-select-sm ot-select-absent" name="absent_employee_id" disabled></select>
                                            <input type="text" class="form-control form-control-sm mt-1 d-none" name="absent_employee_note" placeholder="Note, e.g. Shortage / new post">
                                            <select class="form-select form-select-sm mt-1 ot-reason" name="reason">
                                                <option value="">Reason...</option>
                                                <optgroup label="Guard named (goes on attendance)">
                                                    @foreach(\App\Support\Attendance\ShiftReasons::guardReasons() as $r)<option value="{{ $r }}">{{ $r }}</option>@endforeach
                                                </optgroup>
                                                <optgroup label="Post vacant">
                                                    @foreach(array_diff($reasons, \App\Support\Attendance\ShiftReasons::guardReasons()) as $r)<option value="{{ $r }}">{{ $r }}</option>@endforeach
                                                </optgroup>
                                            </select>
                                        </div>

                                        <div class="ot-step">
                                            <label class="ot-step-label"><span class="ot-num">3</span> <span class="ot-cover-label">Who fills the gap?</span></label>
                                            <select class="form-select form-select-sm ot-select-cover" name="ot_employee_id" required disabled></select>
                                            <div class="small text-muted mt-1">Only guards not already working this shift.</div>
                                            <div class="ot-move-note small mt-1 d-none" style="color:#0e7490"></div>
                                        </div>

                                        <div class="ot-step ot-step-last">
                                            <label class="ot-step-label"><span class="ot-num">4</span> Officer, amount, pay</label>
                                            <select class="form-select form-select-sm ot-select-employee" name="officer_id" data-placeholder="Officer on duty"></select>
                                            <div class="d-flex gap-1 mt-1">
                                                <input type="number" step="0.01" min="0" class="form-control form-control-sm" name="amount" placeholder="Amount" value="{{ number_format($defaultAmount ?? 30, 2, '.', '') }}" required title="Default amount per shift (Overtime pay-outs)">
                                                <input type="text" class="form-control form-control-sm" name="phone_number" placeholder="Phone">
                                            </div>
                                            <select class="form-select form-select-sm mt-1 ot-pay-by" name="pay_by" required>
                                                <option value="">Pay by...</option>
                                                @foreach(\App\Support\OvertimePay::PAY_BY as $pk => $pl)<option value="{{ $pk }}">{{ $pl }}{{ $pk === 'salary' ? ' (month end)' : ' (cash / MoMo)' }}</option>@endforeach
                                            </select>
                                            <input type="text" class="form-control form-control-sm mt-1 d-none ot-pay-note" name="pay_note" placeholder="Why cash? (shortage is paid with salary)">
                                            <button type="submit" class="btn btn-dark btn-sm mt-1 w-100"><i class="bx bx-plus"></i> Add overtime</button>
                                        </div>
                                    </div>
                                </form>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
        @endforeach

    </div>
    @endsection

    @section('scripts')
    <script src="{{ asset('libs/jquery/3.7.1/jquery.js') }}"></script>
    <script src="{{ asset('libs/select2/4.1.0-rc.0/js/select2.min.js') }}"></script>
    <style>
        .ot-steps { display: grid; grid-template-columns: repeat(4, minmax(200px, 1fr)); gap: .75rem; align-items: start; white-space: normal; }
        @media (max-width: 1100px) { .ot-steps { grid-template-columns: repeat(2, minmax(200px, 1fr)); } }
        .ot-step { background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; padding: .5rem .6rem; min-width: 0; }
        .ot-step.ot-off { opacity: .55; }
        .ot-step-label { display: block; font-size: .75rem; font-weight: 600; color: #374151; margin-bottom: .3rem; text-transform: none; }
        .ot-num { display: inline-block; width: 1.25rem; height: 1.25rem; line-height: 1.25rem; text-align: center; border-radius: 50%; background: #111827; color: #fff; font-size: .7rem; margin-right: .25rem; }
        .ot-step .select2-container { width: 100% !important; }
        .ot-types { white-space: normal; }
        .ot-type { font-weight: 500; margin-right: .25rem; }
        .ot-warn { color: #a16207; }
        .badge.ot-type-replacement { background: #e0f2fe; color: #075985; }
        .badge.ot-type-shortage { background: #fef3c7; color: #92400e; }
        .badge.ot-type-off_day { background: #ede9fe; color: #5b21b6; }
        .badge.ot-type-other { background: #f3f4f6; color: #374151; }
    </style>
    <script>
    $(function () {
        const employeeUrl = "{{ route('overtime.lookup.employees') }}";
        const clientUrl = "{{ route('overtime.lookup.clients') }}";
        const clientGuardsUrl = "{{ route('overtime.lookup.clientGuards') }}";
        const availableUrl = "{{ route('overtime.lookup.availableGuards') }}";
        const storeUrl = "{{ route('overtime.store') }}";
        const csrf = "{{ csrf_token() }}";

        $('.ot-quick-form').each(function () {
            const form = $(this);
            const val = n => form.find('[name=' + n + ']').val();
            const $client = form.find('.ot-select-client');
            const $absent = form.find('.ot-select-absent');
            const $cover = form.find('.ot-select-cover');
            const $reason = form.find('.ot-reason');
            const $note = form.find('[name=absent_employee_note]');
            const $site = form.find('[name=client_site_note]');
            const step = n => form.find('.ot-step').eq(n - 1);

            // 1. Client
            $client.select2({
                width: '100%', placeholder: $client.data('placeholder'), allowClear: true,
                ajax: { url: clientUrl, dataType: 'json', delay: 200,
                    data: p => ({ q: p.term, field_id: val('field_id') }), processResults: d => ({ results: d }) }
            });

            // 2. Guards posted to that client, with what the sheet says for this date/shift
            $absent.select2({ width: '100%', placeholder: 'Choose the client first', allowClear: true, data: [] });

            // 3. Guards free for this shift
            $cover.select2({
                width: '100%', placeholder: 'Choose the guard covering', allowClear: true,
                ajax: { url: availableUrl, dataType: 'json', delay: 200,
                    data: p => ({ q: p.term, date: val('entry_date'), shift: val('shift'), field_id: val('field_id'), exclude: /^\d+$/.test($absent.val() || '') ? $absent.val() : '' }),
                    processResults: d => ({ results: d }) }
            });

            form.find('.ot-select-employee').select2({
                width: '100%', placeholder: 'Officer on duty', allowClear: true,
                ajax: { url: employeeUrl, dataType: 'json', delay: 200,
                    data: p => ({ q: p.term, select_name: 'officer_id', field_id: val('field_id') }), processResults: d => ({ results: d }) }
            });

            function refreshSteps() {
                const hasPost = !!$client.val() || !!$site.val().trim();
                step(2).toggleClass('ot-off', !hasPost);
                step(3).toggleClass('ot-off', !hasPost);
                $cover.prop('disabled', !hasPost);
            }

            function loadAbsent(clientId) {
                $absent.empty().prop('disabled', true);
                if (!clientId) { $absent.select2({ width: '100%', placeholder: 'Choose the client first', data: [] }); refreshSteps(); return; }
                $.getJSON(clientGuardsUrl, { client_id: clientId, date: val('entry_date'), shift: val('shift') }, function (groups) {
                    const data = [{ id: '', text: '' }, { id: 'vacant', text: 'Nobody (post vacant / shortage)' }].concat(groups);
                    $absent.empty().select2({ width: '100%', placeholder: groups.length ? 'Choose the guard who didn’t show' : 'No guards posted here: post vacant', allowClear: true, data: data });
                    $absent.prop('disabled', false).val(null).trigger('change');
                    refreshSteps();
                });
            }

            $client.on('change', function () { loadAbsent($client.val()); $cover.val(null).trigger('change'); });
            form.find('.ot-site-toggle').on('click', function (e) { e.preventDefault(); $site.toggleClass('d-none').trigger('focus'); });
            $site.on('input', refreshSteps);

            $absent.on('change', function () {
                const v = $absent.val();
                const vacant = v === 'vacant';
                $note.toggleClass('d-none', !vacant);
                if (vacant && !$note.val()) { $note.val('POST VACANT'); }
                if (!vacant) { $note.val(''); }
                // Sensible default reason for what was picked.
                const guardReasons = @json(\App\Support\Attendance\ShiftReasons::guardReasons());
                const r = $reason.val();
                if (v && !vacant && (!r || !guardReasons.includes(r))) { $reason.val('Absent'); }
                if (vacant && (!r || guardReasons.includes(r))) { $reason.val('Shortage'); }
                $cover.val(null).trigger('change');   // the absent guard can't cover
                // "Nobody (post vacant / shortage)" under Replacement: it is a shortage.
                if (vacant && form.find('[name=type]:checked').val() === 'replacement') {
                    form.find('[name=type][value=shortage]').prop('checked', true).trigger('change');
                }
            });

            // Guard taken off his own active shift: it's a move. His post shows "M", not absent, and is one short.
            const $moveNote = form.find('.ot-move-note');
            $cover.on('select2:select', function (e) {
                const phone = e.params.data.phone;
                const $phone = form.find('[name=phone_number]');
                if (phone && !$phone.val()) { $phone.val(phone); }
                const from = e.params.data.moved_from;
                $moveNote.toggleClass('d-none', !from).html(from
                    ? '<strong>Moved</strong> off his own ' + val('shift') + ' shift at ' + $('<div>').text(from).html()
                      + '. That post shows <strong>M</strong> (not absent) and will be one guard short. Moving a guard on duty is usually not extra pay: check the amount.'
                    : '');
            });
            $cover.on('select2:clear', () => $moveNote.addClass('d-none').empty());

            // Type: what the form asks for.
            const help = {
                replacement: 'A guard was absent, sick or on pass, and another covered. Cash today or with salary.',
                shortage: 'Nobody absent, the post was short: a guard worked it after his own shift. Paid with the salary.',
                off_day: 'The guard worked his own weekly day off. Cash today or with salary.',
                other: 'Extra post, event, ...'
            };
            const $payBy = form.find('.ot-pay-by');
            const $payNote = form.find('.ot-pay-note');
            const type = () => form.find('[name=type]:checked').val();
            function applyPay() {
                const exception = type() === 'shortage' && $payBy.val() === 'cash';
                $payNote.toggleClass('d-none', !exception).prop('required', exception);
            }
            function applyType() {
                const t = type();
                const noAbsent = t === 'shortage' || t === 'off_day';
                form.find('.ot-type-help').text(help[t] || '');
                form.find('.ot-absent-label').text(t === 'off_day' ? 'His off day' : (t === 'shortage' ? 'Shortage' : 'Who didn\u2019t show up?'));
                form.find('.ot-cover-label').text(t === 'off_day' ? 'Guard working his off day' : (t === 'shortage' ? 'Guard doing the double duty' : 'Who fills the gap?'));
                $absent.next('.select2').toggleClass('d-none', noAbsent);
                $reason.toggleClass('d-none', noAbsent);
                form.find('.ot-noabsent').toggleClass('d-none', !noAbsent).text(t === 'off_day' ? 'Nobody absent: his own post, on his day off.' : 'Nobody absent: the post was one guard short.');
                if (noAbsent) { $absent.val(null).trigger('change.select2'); $note.addClass('d-none').val(t === 'off_day' ? 'OFF-DAY WORK' : 'SHORTAGE'); $reason.val(t === 'off_day' ? 'Off-day work' : 'Shortage'); }
                else if ($note.val() === 'OFF-DAY WORK' || $note.val() === 'SHORTAGE') { $note.val(''); }
                if (t === 'shortage' && !$payBy.val()) { $payBy.val('salary'); }
                applyPay();
            }
            form.find('[name=type]').on('change', applyType);
            $payBy.on('change', applyPay);
            applyType();

            refreshSteps();

            // Submit via AJAX, then reload for totals / approval state.
            form.on('submit', function (e) {
                e.preventDefault();
                const payload = form.serializeArray().filter(f => !(f.name === 'absent_employee_id' && (f.value === 'vacant' || f.value === '' || type() === 'shortage' || type() === 'off_day')));
                $.ajax({
                    url: storeUrl, method: 'POST', data: $.param(payload), headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                    success: () => window.location.reload(),
                    error: function (xhr) {
                        const errs = xhr.responseJSON?.errors;
                        alert(errs ? Object.values(errs).flat().join('\n') : (xhr.responseJSON?.message || 'Please check the form.'));
                    }
                });
            });
        });
    });
    </script>
    @endsection

</x-sales-dashboard>

<x-hr-dashboard>

  @section('css')
    <link rel="stylesheet" href="{{ asset('libs/datatables/2.3.3/css/dataTables.dataTables.css') }}" />
    @include('attendance._styles')
  @endsection

  @section('side_nav')
    @include('partials.payroll_side_nav')
  @endsection

  @section('content')
  @php
      $tot = [
          'required' => $rows->sum('required'), 'posted' => $rows->sum('posted'), 'shortage' => $rows->sum('shortage'),
          // Same figure as the staffing chip: shifts nobody covered, up to yesterday (today is still running).
          'uncovered' => $staffing->sum(fn ($s) => $s['has_plan'] ? $s['totals']['vacant_guard_shifts'] : 0), 'absent' => $rows->sum('absent'),
          'noPlan' => $rows->whereNull('plan')->count(),
      ];
      $isToday = $date->isToday();
      // "Marking for" stays inside the month picked at the top.
      [$dateMin, $dateMax] = \App\Http\Controllers\AttendanceController::markingBounds($month);
      // Column visibility: [index, label, shown by default]. Indexes match <thead> and columns[] below.
      $optional = [[4, 'Field', true], [5, 'Plan', false], [6, 'Required', false], [7, 'Posted', false], [8, 'Shortage', true],
                   [9, 'Worked', false], [10, 'Absent', false], [11, 'Uncovered', true], [12, 'QR', false]];
  @endphp
  <div class="container-xxl flex-grow-1 container-p-y">
      @include('attendance._flash')

      <div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-4">
          <div>
              <h4 class="mb-1">Guard attendance</h4>
              <div class="text-muted small">Who still needs marking, each client's shift plan, and how {{ $month->format('F Y') }} is going.</div>
          </div>
          <div class="d-flex gap-2 align-items-end">
              <form method="get" class="d-flex gap-2 align-items-end">
                  <div>
                      <label class="form-label small mb-1" for="month">Month</label>
                      <input type="month" id="month" name="month" class="form-control form-control-sm" value="{{ $month->format('Y-m') }}" max="{{ now()->format('Y-m') }}" onchange="this.form.submit()">
                  </div>
              </form>
              <a href="{{ route('attendance.review') }}" class="btn btn-sm {{ $pending ? 'btn-warning' : 'btn-outline-secondary' }}">
                  <i class="bx bx-error-circle"></i> Review sign-ins @if($pending)<span class="badge bg-white text-warning ms-1">{{ $pending }}</span>@endif
              </a>
          </div>
      </div>

      <div class="row g-3 mb-4">
          <div class="col-6 col-md-3"><div class="att-metric"><div class="k">Guards required</div><div class="v">{{ $tot['required'] }}</div></div></div>
          <div class="col-6 col-md-3"><div class="att-metric"><div class="k">Guards posted</div><div class="v">{{ $tot['posted'] }}</div></div></div>
          <div class="col-6 col-md-3"><div class="att-metric {{ $tot['shortage'] ? 'bad' : '' }}"><div class="k">Total shortages</div><div class="v">{{ $tot['shortage'] ?: 'Nil' }}</div></div></div>
          <div class="col-6 col-md-3"><div class="att-metric {{ $tot['uncovered'] ? 'warn' : '' }}"><div class="k">Uncovered guard-shifts</div><div class="v">{{ number_format($tot['uncovered']) }}</div></div></div>
      </div>

      @if($tot['noPlan'])
          <div class="alert alert-info py-2 small">{{ $tot['noPlan'] }} client(s) have no shift plan yet, so shortages can't be worked out for them. Open the client and set how many day and night guards they need.</div>
      @endif

      <div class="card">
          <div class="card-body pb-2">
              <div class="d-flex flex-wrap align-items-end gap-2 mb-3">
                  <div class="flex-grow-1" style="min-width: 220px; max-width: 420px;">
                      <label class="form-label small mb-1" for="att-search">Search</label>
                      <div class="input-group input-group-sm">
                          <span class="input-group-text"><i class="bx bx-search"></i></span>
                          <input type="search" id="att-search" class="form-control" placeholder="Client, branch or field" autocomplete="off">
                      </div>
                  </div>
                  <div>
                      <label class="form-label small mb-1" for="att-date">Marking for</label>
                      <div class="input-group input-group-sm">
                          <button type="button" class="btn btn-outline-secondary" id="att-prev" title="Day before" aria-label="Day before"><i class="bx bx-chevron-left"></i></button>
                          <input type="date" id="att-date" class="form-control" value="{{ $date->toDateString() }}" min="{{ $dateMin->toDateString() }}" max="{{ $dateMax->toDateString() }}">
                          <button type="button" class="btn btn-outline-secondary" id="att-next" title="Day after" aria-label="Day after"><i class="bx bx-chevron-right"></i></button>
                      </div>
                  </div>
                  @if($fields->count() > 1)
                      <div>
                          <label class="form-label small mb-1" for="att-field">Field</label>
                          <select id="att-field" class="form-select form-select-sm">
                              <option value="">All fields</option>
                              @foreach($fields as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                          </select>
                      </div>
                  @endif
                  <div class="dropdown ms-auto">
                      <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                          <i class="bx bx-columns"></i> Columns
                      </button>
                      <div class="dropdown-menu dropdown-menu-end p-2" style="min-width: 180px;">
                          @foreach($optional as [$i, $label, $on])
                              <label class="dropdown-item d-flex align-items-center gap-2 small mb-0">
                                  <input type="checkbox" class="form-check-input m-0 js-col" data-col="{{ $i }}" data-default="{{ $on ? 1 : 0 }}" @checked($on)> {{ $label }}
                              </label>
                          @endforeach
                      </div>
                  </div>
              </div>

              <div class="mk-chips mb-2" role="group" aria-label="Filter by marking">
                  <span class="mk-chips-label" id="mk-day-label">{{ $isToday ? 'Today' : $date->format('D j M') }}</span>
                  <button type="button" class="staff-filter js-mark active" data-marking="" aria-pressed="true">All</button>
                  @foreach(\App\Http\Controllers\AttendanceController::MARKING_FILTERS as $key => $label)
                      <button type="button" class="staff-filter js-mark mk-chip-{{ $key }}" data-marking="{{ $key }}" aria-pressed="false">
                          <i class="mk-dot"></i>{{ $label }}<span class="n" data-count="{{ $key }}">…</span>
                      </button>
                  @endforeach
              </div>
              <div class="mk-chips mb-2" role="group" aria-label="Filter by staffing this month">
                  <span class="mk-chips-label">{{ $month->format('M Y') }}</span>
                  <button type="button" class="staff-filter js-staff active" data-staff="" aria-pressed="true">All<span class="n">{{ $staffing->count() }}</span></button>
                  @foreach(\App\Http\Controllers\AttendanceController::STAFF_FILTERS as $key => $label)
                      <button type="button" class="staff-filter js-staff" data-staff="{{ $key }}" aria-pressed="false" @disabled(! $staffCounts[$key])>{{ $label }}<span class="n">{{ $staffCounts[$key] }}</span></button>
                  @endforeach
              </div>
          </div>

          <div class="table-responsive">
              <table id="att-table" class="table table-sm table-hover mb-0 att-overview" data-source="{{ route('attendance.data') }}" style="width: 100%;">
                  <thead class="table-light">
                      <tr>
                          <th>Client</th>
                          <th title="Guards marked out of guards posted, by shift. Any status counts: present, absent, off, sick or pass.">{{ $isToday ? 'Today' : $date->format('D j M') }}</th>
                          <th><span id="mk-week-label">{{ $date->copy()->startOfWeek()->isSameDay(now()->startOfWeek()) ? 'This week' : 'Week of ' . $date->copy()->startOfWeek()->format('j M') }}</span><br><span class="fw-normal text-muted">Mon – Sun</span></th>
                          <th>Staffing</th>
                          <th>Field</th>
                          <th class="text-center">Plan</th>
                          <th class="text-end">Required<br><span class="fw-normal text-muted">day/night</span></th>
                          <th class="text-end">Posted<br><span class="fw-normal text-muted">day/night/rot.</span></th>
                          <th class="text-end">Shortage</th>
                          <th class="text-end" title="Present guard-shifts this month">Worked</th>
                          <th class="text-end">Absent</th>
                          <th class="text-end" title="Guard-shifts in the plan nobody was present for, up to yesterday (today is still running)">Uncovered</th>
                          <th class="text-center">QR</th>
                      </tr>
                  </thead>
                  <tbody>{{-- Rows are loaded by the server-side DataTable (attendance.data). --}}</tbody>
              </table>
          </div>
          <div class="card-footer small text-muted d-flex flex-wrap gap-3 mk-legend">
              <span><i class="mk-sq mk-done"></i>All marked</span>
              <span><i class="mk-sq mk-review"></i>All marked, scans awaiting review</span>
              <span><i class="mk-sq mk-part"></i>Partly marked</span>
              <span><i class="mk-sq mk-none"></i>Nothing marked</span>
              <span><i class="mk-sq mk-empty"></i>No guards posted</span>
              <span><i class="mk-sq mk-future"></i>Not yet due</span>
          </div>
      </div>
  </div>
  @include('partials.staffing_panel')
  @endsection

  @section('scripts')
  <script src="{{ asset('libs/datatables/2.3.3/js/dataTables.js') }}"></script>
  @include('partials.dt_compact')
  <script>
  $(function () {
      const filters = { marking: '', staff: '', field_id: '', date: $('#att-date').val() };
      const COLS_KEY = 'att-overview-cols';
      let savedCols = {};
      try { savedCols = JSON.parse(localStorage.getItem(COLS_KEY) || '{}') || {}; } catch (e) { savedCols = {}; }

      const table = new DataTable('#att-table', {
          processing: true,
          serverSide: true,
          pageLength: 25,
          lengthMenu: [10, 25, 50, 100, 250],
          searchDelay: 350,
          order: [[1, 'asc']],   // nothing marked first
          ajax: DtCompact.ajax({
              url: $('#att-table').data('source'),
              data: function (d) {
                  d.month = @json($month->format('Y-m'));
                  d.date = filters.date;
                  d.marking = filters.marking;
                  d.staff = filters.staff;
                  d.field_id = filters.field_id;
              },
              dataSrc: function (json) {
                  Object.keys(json.counts || {}).forEach(function (k) { $('[data-count="' + k + '"]').text(json.counts[k]); });
                  return json.data;
              },
          }),
          columns: [
              { data: 'client' },
              { data: 'today' },
              { data: 'week' },
              { data: 'staffing', orderable: false },
              { data: 'field' },
              { data: 'plan', orderable: false, className: 'text-center' },
              { data: 'required', className: 'text-end' },
              { data: 'posted', className: 'text-end' },
              { data: 'shortage', className: 'text-end' },
              { data: 'worked', className: 'text-end' },
              { data: 'absent', className: 'text-end' },
              { data: 'uncovered', orderable: false, className: 'text-end' },
              { data: 'qr', orderable: false, className: 'text-center' },
          ],
          columnDefs: [{ targets: [6, 7, 8, 9, 10], orderSequence: ['desc', 'asc'] }],
          layout: { topStart: null, topEnd: null, bottomStart: ['pageLength', 'info'], bottomEnd: 'paging' },
          language: {
              emptyTable: 'No active clients for your field.',
              zeroRecords: 'No clients match. Try another search or filter.',
              info: 'Showing _START_ to _END_ of _TOTAL_ clients',
              infoFiltered: '(of _MAX_)',
              lengthMenu: 'Show _MENU_ clients',
          },
      });

      // Columns: defaults, then what this browser last chose.
      $('.js-col').each(function () {
          const i = $(this).data('col');
          const on = savedCols[i] !== undefined ? !!savedCols[i] : $(this).data('default') === 1;
          this.checked = on;
          table.column(i).visible(on, false);
      });
      table.columns.adjust();
      $('.js-col').on('change', function () {
          savedCols[$(this).data('col')] = this.checked ? 1 : 0;
          try { localStorage.setItem(COLS_KEY, JSON.stringify(savedCols)); } catch (e) { /* private mode */ }
          table.column($(this).data('col')).visible(this.checked);
      });

      $('#att-search').on('input', function () { table.search(this.value).draw(); });
      $('#att-field').on('change', function () { filters.field_id = this.value; table.draw(); });

      function chip(group, attr, value) {
          filters[attr] = value;
          $(group).each(function () {
              const on = String($(this).data(attr)) === value;
              $(this).toggleClass('active', on).attr('aria-pressed', on ? 'true' : 'false');
          });
          table.draw();
      }
      $('.js-mark').on('click', function () { chip('.js-mark', 'marking', String($(this).data('marking'))); });
      $('.js-staff').on('click', function () { chip('.js-staff', 'staff', String($(this).data('staff'))); });

      // Marking day: inside the month picked at the top, never after today. Stepping past
      // either end of the month (arrows, or a date typed in) opens that month instead.
      const $date = $('#att-date');
      const minDay = $date.attr('min'), maxDay = $date.attr('max'), today = @json(now()->toDateString());
      function ymd(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
      function paintArrows(v) {
          $('#att-prev').attr('title', v <= minDay ? 'Last day of the month before' : 'Day before');
          $('#att-next').prop('disabled', v >= today)
              .attr('title', v >= maxDay && v < today ? 'First day of the next month' : 'Day after');
      }
      function setDate(v) {
          if (!v) v = maxDay;
          if (v > today) v = today;
          if (v < minDay || v > maxDay) {   // another month: reload so the month figures follow
              const url = new URL(window.location.href);
              url.searchParams.set('month', v.slice(0, 7));
              url.searchParams.set('date', v);
              window.location = url.toString();
              return;
          }
          filters.date = v;
          $date.val(v);
          paintArrows(v);
          const d = new Date(v + 'T00:00:00');   // "Mon 30 Nov", as the server writes it
          const label = v === today ? 'Today' : ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'][d.getDay()] + ' ' + d.getDate() + ' '
              + ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][d.getMonth()];
          $('#mk-day-label').text(label);
          $(table.column(1).header()).find('.dt-column-title').text(label);
          const mon = new Date(d), monNow = new Date(today + 'T00:00:00');
          mon.setDate(mon.getDate() - (mon.getDay() + 6) % 7);
          monNow.setDate(monNow.getDate() - (monNow.getDay() + 6) % 7);
          $('#mk-week-label').text(ymd(mon) === ymd(monNow) ? 'This week'
              : 'Week of ' + mon.getDate() + ' ' + ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][mon.getMonth()]);
          const url = new URL(window.location.href);
          if (v === maxDay) url.searchParams.delete('date'); else url.searchParams.set('date', v);
          history.replaceState(null, '', url);
          table.draw();
      }
      function shift(days) {
          const d = new Date(filters.date + 'T00:00:00');
          d.setDate(d.getDate() + days);
          setDate(ymd(d));
      }
      $date.on('change', function () { setDate(this.value); });
      $('#att-prev').on('click', function () { shift(-1); });
      $('#att-next').on('click', function () { shift(1); });
      paintArrows(filters.date);
  });
  </script>
  @endsection
</x-hr-dashboard>

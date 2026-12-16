<x-hr-dashboard>

  @section('css')
    @include('attendance._styles')
  @endsection

  @section('side_nav')
    @include('partials.payroll_side_nav')
  @endsection

  @section('content')
  @php
      $t = $sheet->totals;
      $plan = $sheet->plan;
      $times = \App\Support\Attendance\ShiftClock::times($plan);
      $m = $month->format('Y-m');
      $today = now()->toDateString();
      $clientName = $client->business_name ?: $client->name;
      $awayInfo = fn (array $away) => collect($away)->map(fn ($r) => [
          'client' => $r->client?->business_name ?: $r->client?->name, 'client_id' => $r->client_id, 'status' => $r->status,
          'moved_here' => (int) $r->moved_from_client_id === (int) $client->id,
          'cancellable' => (int) $r->moved_from_client_id === (int) $client->id && ! $r->overtime_id && $r->source !== 'scan',
          'overtime_id' => $r->overtime_id,
      ])->all();
      $cellJson = function (array $cell) {
          return collect($cell)->map(fn ($r) => [
              'status' => $r->status, 'source' => $r->source,
              'time' => $r->checked_in_at?->format('H:i'),
              'distance' => $r->distance_m, 'flags' => $r->flags, 'note' => $r->note,
              'reason' => $r->reason, 'overtime_id' => $r->overtime_id,
          ])->all();
      };
  @endphp
  <div class="container-xxl flex-grow-1 container-p-y">
      <x-back-link :href="route('attendance.index', ['month' => \Carbon\Carbon::parse($month)->format('Y-m')])" label="Attendance" />
      @include('attendance._flash')

      @if($newPin)
          <div class="alert alert-primary d-flex align-items-center gap-3" role="alert">
              <i class="bx bx-key fs-3"></i>
              <div>New attendance PIN for <strong>{{ $newPin['name'] }}</strong> ({{ employee_no($newPin['id']) }}):
                  <span class="fs-4 fw-bold ms-2 font-monospace">{{ $newPin['pin'] }}</span>
                  <div class="small">Give it to the guard now. It is not shown again; reset it if it is lost.</div></div>
          </div>
      @endif

      <div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-3">
          <div>
              <a href="{{ route('attendance.index', ['month' => $m]) }}" class="small"><i class="bx bx-chevron-left"></i> All clients</a>
              <h4 class="mb-0 mt-1">{{ $clientName }}</h4>
              <div class="text-muted small">{{ $client->branch }} {{ $client->address ? '· ' . $client->address : '' }} · {{ $month->format('F Y') }} time sheet</div>
              <div class="mt-2 d-flex flex-wrap align-items-center gap-2">
                  <x-staffing-chip :s="$staffing" :client="$client" />
                  @if($staffing['double_pay']['missing'])
                      <a class="small text-danger" href="{{ route('overtime.shortages', ['month' => $m, 'client' => $client->id]) }}">{{ $staffing['double_pay']['missing'] }} double {{ $staffing['double_pay']['missing'] === 1 ? 'duty has' : 'duties have' }} no overtime entry</a>
                  @endif
              </div>
          </div>
          <div class="d-flex flex-wrap gap-2 align-items-end">
              <a class="btn btn-sm btn-outline-secondary" href="{{ route('attendance.show', ['client' => $client->id, 'month' => $month->copy()->subMonth()->format('Y-m')]) }}" title="Previous month"><i class="bx bx-chevron-left"></i></a>
              <form method="get"><input type="month" name="month" class="form-control form-control-sm" value="{{ $m }}" onchange="this.form.submit()"></form>
              <a class="btn btn-sm btn-outline-secondary" href="{{ route('attendance.show', ['client' => $client->id, 'month' => $month->copy()->addMonth()->format('Y-m')]) }}" title="Next month"><i class="bx bx-chevron-right"></i></a>
              <a class="btn btn-sm btn-outline-success" href="{{ route('attendance.export', ['client' => $client->id, 'month' => $m]) }}"><i class="bx bx-download"></i> Excel</a>
              <a class="btn btn-sm btn-outline-primary" href="{{ route('attendance.kiosk', $client->id) }}" title="Open on the supervisor's phone at the site"><i class="bx bx-mobile-alt"></i> Supervisor kiosk</a>
              <a class="btn btn-sm btn-primary" target="_blank" href="{{ route('attendance.poster', $client->id) }}"><i class="bx bx-qr"></i> QR poster</a>
          </div>
      </div>

      <div class="row g-3 mb-3">
          <div class="col-6 col-lg-2"><div class="att-metric"><div class="k">Required</div><div class="v">{{ $plan ? $t['required'] : '–' }}</div>
              <div class="small text-muted">{{ $plan ? $t['required_day'] . ' day · ' . $t['required_night'] . ' night' : 'No shift plan' }}</div></div></div>
          <div class="col-6 col-lg-2"><div class="att-metric"><div class="k">Posted</div><div class="v">{{ $t['posted'] }}</div>
              <div class="small text-muted" id="posted-by-shift">{{ $t['posted_by_shift']['day'] }} day · {{ $t['posted_by_shift']['night'] }} night · {{ $t['posted_by_shift']['rotate'] }} rotate</div></div></div>
          <div class="col-6 col-lg-2"><div class="att-metric {{ $t['shortage'] ? 'bad' : '' }}"><div class="k">Total shortages</div><div class="v">{{ $plan ? ($t['shortage'] ?: 'Nil') : '–' }}</div></div></div>
          <div class="col-6 col-lg-2"><div class="att-metric {{ $t['uncovered_guard_days'] ? 'warn' : '' }}"><div class="k">Uncovered shifts</div><div class="v">{{ $plan ? $t['uncovered_guard_days'] : '–' }}</div>
              <div class="small text-muted">of {{ $t['required_guard_days'] }} so far</div></div></div>
          <div class="col-6 col-lg-2"><div class="att-metric"><div class="k">Absent days</div><div class="v">{{ $t['absent'] }}</div></div></div>
          <div class="col-6 col-lg-2"><div class="att-metric {{ $t['pending'] ? 'warn' : '' }}"><div class="k">Awaiting review</div><div class="v">{{ $t['pending'] }}</div>
              @if($t['pending'])<a class="small" href="{{ route('attendance.review') }}">Review</a>@endif</div></div>
      </div>

      @if($t['posted_by_shift']['unset'])
          <div class="alert alert-warning py-2 small">{{ $t['posted_by_shift']['unset'] }} guard(s) have no shift set. Pick Day, Night or Rotate in the Shift column so scans and shortages are worked out correctly.</div>
      @endif

      @if($t['own_open'])
          <div class="alert alert-warning py-2 small d-flex flex-wrap align-items-center justify-content-between gap-2" id="own-open">
              <div><strong>{{ $t['own_open'] }} own shift{{ $t['own_open'] === 1 ? '' : 's' }} not marked</strong> for guards who covered on overtime that day, shown as <span class="att-own-open px-1">-</span>.
                  Click a day to mark it, or mark them all present if they were all at this post.</div>
              <form method="post" action="{{ route('attendance.fill', $client->id) }}" class="m-0"
                    onsubmit="return confirm('Mark these guards present here on their own shift, on every day shown as - ?\n\nOvertime entries are not changed. Guards with no Day or Night shift set are skipped.');">@csrf
                  <input type="hidden" name="month" value="{{ $m }}"><input type="hidden" name="overtime_only" value="1">
                  <button class="btn btn-sm btn-success"><i class="bx bx-check-double"></i> Mark all present</button>
              </form>
          </div>
      @endif

      <div class="card mb-4">
          <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 py-2">
              <div class="att-legend small">
                  <span class="att-present">P</span>Present
                  <span class="att-absent ms-2">A</span>Absent
                  <span class="att-leave ms-2">OFF</span>Off Duty
                  <span class="att-leave ms-2">S</span>Sick
                  <span class="att-leave ms-2">PS</span>Pass
                  <span class="att-terminated ms-2">T</span>Terminated
                  <span class="att-moved ms-2">M</span>Moved to another client
                  <span class="att-own-open ms-2">-</span>Own shift not marked (did overtime that day)
                  <span class="att-pending ms-2">?</span>Awaiting review (<em>S?</em> = overtime entry not yet approved)
                  <span class="text-muted ms-2">Click a day to change it. OFF, S and PS count as paid days; T is neither paid nor absent.
                      The day and night rows at the bottom show each shift: <span class="att-present">staffed</span> <span class="att-moved" style="font-style:normal">relief</span> <span class="att-pending">double duty</span> <span class="att-absent">vacant</span>.</span>
              </div>
              <div class="d-flex gap-2">
                  @if($month->isSameMonth(now()))
                      <button type="button" id="att-jump" class="btn btn-sm btn-primary" title="Scroll to today's column"><i class="bx bx-calendar-check"></i> Today: {{ now()->format('D j M') }}</button>
                  @endif
                  <button type="button" id="att-refresh" class="btn btn-sm btn-outline-primary d-none" onclick="location.reload()"><i class="bx bx-refresh"></i> Refresh totals</button>
                  <form method="post" action="{{ route('attendance.pins', $client->id) }}" target="_blank" class="d-flex gap-1">
                      @csrf
                      <select name="mode" class="form-select form-select-sm" style="width:auto">
                          <option value="missing">Guards without a PIN</option>
                          <option value="all">All guards (replace PINs)</option>
                      </select>
                      <button type="submit" class="btn btn-sm btn-warning text-white" onclick="return this.form.mode.value !== 'all' || confirm('Replace the PIN of every guard at this client? Their old PINs stop working.');"><i class="bx bx-key"></i> Issue PINs &amp; print slips</button>
                  </form>
              </div>
          </div>

          {{-- Find guards, tick them, fill their blanks as present for a range of days (never past today). --}}
          @php
              $fillFrom = $month->copy()->startOfMonth()->toDateString();
              $fillMax = $month->copy()->endOfMonth()->min(now()->startOfDay())->toDateString();
          @endphp
          <div class="att-tools border-bottom px-3 py-2" id="att-tools">
              <div class="d-flex flex-wrap align-items-center gap-2">
                  <div class="input-group input-group-sm att-search">
                      <span class="input-group-text"><i class="bx bx-search"></i></span>
                      <input type="search" id="att-q" class="form-control" placeholder="Find guard: name, number or phone" autocomplete="off"
                             aria-label="Find guard by name, employee number or phone" title="Press / to search. Enter ticks the first match and clears the box for the next name.">
                  </div>
                  <div class="btn-group btn-group-sm" role="group" aria-label="Show guards">
                      <input type="radio" class="btn-check" name="att-f" id="att-f-all" value="all" checked><label class="btn btn-outline-secondary" for="att-f-all">All</label>
                      <input type="radio" class="btn-check" name="att-f" id="att-f-day" value="day"><label class="btn btn-outline-secondary" for="att-f-day">Day</label>
                      <input type="radio" class="btn-check" name="att-f" id="att-f-night" value="night"><label class="btn btn-outline-secondary" for="att-f-night">Night</label>
                      <input type="radio" class="btn-check" name="att-f" id="att-f-blank" value="blank"><label class="btn btn-outline-secondary" for="att-f-blank" title="Guards with blank days in the dates below">With blanks</label>
                      <input type="radio" class="btn-check" name="att-f" id="att-f-ticked" value="ticked"><label class="btn btn-outline-secondary" for="att-f-ticked">Ticked</label>
                  </div>
                  <span class="small text-muted" id="att-shown"></span>
                  <span class="small text-muted d-none d-xl-inline ms-auto">Tip: type a name, press <kbd>Enter</kbd> to tick it, type the next.</span>
              </div>

              @unless($month->isFuture())
              <form method="post" action="{{ route('attendance.fill', $client->id) }}" id="att-fill" class="att-fill d-flex flex-wrap align-items-center gap-2 mt-2">
                  @csrf <input type="hidden" name="month" value="{{ $m }}">
                  <span class="att-sel-count" id="att-sel-count">No guards ticked</span>
                  <button type="button" class="btn btn-sm btn-link p-0 d-none" id="att-sel-clear">Untick all</button>
                  <span class="text-muted small ms-1">Fill blanks as present from</span>
                  <input type="date" name="from" id="att-from" class="form-control form-control-sm" style="width:auto" value="{{ $fillFrom }}" min="{{ $fillFrom }}" max="{{ $fillMax }}" required>
                  <span class="text-muted small">to</span>
                  <input type="date" name="to" id="att-to" class="form-control form-control-sm" style="width:auto" value="{{ $fillMax }}" min="{{ $fillFrom }}" max="{{ $fillMax }}" required>
                  @if($month->isSameMonth(now()))
                      <div class="btn-group btn-group-sm" role="group" aria-label="Fill up to">
                          <button type="button" class="btn btn-outline-secondary" data-to="{{ now()->toDateString() }}">Today</button>
                          @unless(now()->day === 1)<button type="button" class="btn btn-outline-secondary" data-to="{{ now()->subDay()->toDateString() }}" title="Leave today open, e.g. the night shift has not started">Yesterday</button>@endunless
                      </div>
                  @endif
                  <button type="submit" class="btn btn-sm btn-success" id="att-fill-go" disabled><i class="bx bx-check-double"></i> <span>Fill</span></button>
                  <span class="small text-warning" id="att-fill-warn"></span>
              </form>
              @endunless
          </div>
          <div class="table-responsive" style="max-height: 70vh;">
              <table class="att-grid" id="att-grid">
                  <thead>
                      <tr>
                          <th class="sticky-col text-start">
                              @unless($month->isFuture())<input type="checkbox" class="form-check-input att-tick me-1" id="att-tick-all" title="Tick every guard shown" aria-label="Tick every guard shown">@endunless
                              Guard <span class="fw-normal text-muted ms-1">{{ $month->format('F Y') }}</span></th>
                          <th>Shift</th>
                          <th title="Attendance PIN the guard types with their employee number">PIN</th>
                          <th class="tot" title="Present shifts">Wkd</th>
                          <th class="tot" title="Present + Off + Sick + Pass (paid days)">Paid</th>
                          <th class="tot" title="Marked absent">Abs</th>
                          <th class="tot" title="Days so far with nothing recorded">Blank</th>
                          @foreach($sheet->days as $d)
                              <th class="day-h {{ in_array($d['weekday'], ['Sat', 'Sun']) ? 'we' : '' }} {{ $d['date']->toDateString() === $today ? 'today' : '' }} {{ $d['future'] ? 'future' : '' }}"
                                  data-date="{{ $d['date']->toDateString() }}" title="{{ $d['date']->format('l j F Y') }}{{ $d['date']->toDateString() === $today ? ' (today)' : '' }}">
                                  <div class="fw-normal wd">{{ $d['date']->toDateString() === $today ? 'Today' : substr($d['weekday'], 0, 2) }}</div>{{ $d['day'] }}</th>
                          @endforeach
                      </tr>
                  </thead>
                  <tbody>
                  @forelse($sheet->rows as $i => $row)
                      @php($e = $row['employee'])
                      <tr class="{{ $row['former'] ? 'former' : '' }} {{ ($row['offduty_cover'] ?? false) ? 'ot-cover-row' : '' }}" data-employee="{{ $e->id }}" data-name="{{ $e->name }}" data-phone="{{ $e->phone_number }}" data-shift="{{ $row['shift'] }}" data-no="{{ employee_no($e->id) }}" @if($row['offduty_cover'] ?? false) data-virtual="1" @endif>
                          <td class="sticky-col">
                            <div class="d-flex align-items-start justify-content-between gap-1">
                            @if(! $row['former'] && ! $month->isFuture())
                                <input type="checkbox" class="form-check-input att-tick att-pick mt-1 flex-shrink-0" value="{{ $e->id }}" aria-label="Tick {{ $e->name }}">
                            @endif
                            <div class="overflow-hidden flex-grow-1">
                              <div class="fw-semibold text-truncate" title="{{ $e->name }}">{{ sprintf('%02d', $i + 1) }}. {{ $e->name }}</div>
                              <div class="text-muted" style="font-size:.7rem">{{ employee_no($e->id) }} @include('partials.guard_contact', ['emp' => $e])
                                  @if($row['offduty_cover'] ?? false)<span class="badge bg-label-info" title="Covered here on overtime while off duty: his OFF stays on his own row">O.T cover (off duty)</span>@elseif($row['ot_cover'])<span class="badge bg-label-info" title="Posted elsewhere; covered shifts here on overtime">O.T cover</span>@elseif($row['relief'])<span class="badge bg-label-info" title="Posted at {{ $e->client?->business_name ?: $e->client?->name }}; moved here for some shifts">Relief</span>@elseif($row['former'])<span class="badge bg-label-secondary">moved</span>@endif
                                  @if($row['moved'])<span class="badge bg-label-info" title="Shifts this month worked at another client (M)">{{ $row['moved'] }} M</span>@endif
                                  @if($row['span'])<span class="badge bg-label-warning" title="Posted here and employed only on these days this month">{{ $row['span'] }}</span>@endif
                                  @unless($row['former'])
                                      @if($e->attendance_pin)<i class="bx bx-key text-success" title="Has a PIN"></i>@else<i class="bx bx-key text-muted" title="No PIN yet"></i>@endif
                                      @if($e->attendance_device)<i class="bx bx-mobile text-success" title="Phone registered"></i>@endif
                                  @endunless
                              </div>
                            </div>
                              @unless($row['former'])
                              <div class="dropdown flex-shrink-0">
                                  <!-- <button class="btn btn-sm p-0 px-1" data-bs-toggle="dropdown" aria-label="Guard actions"><i class="bx bx-dots-vertical-rounded"></i></button> -->
                                  <div class="dropdown-menu dropdown-menu-end">
                                      <form method="post" action="{{ route('attendance.pin', [$client->id, $e->id]) }}" onsubmit="return confirm('Give {{ addslashes($e->name) }} a new PIN? The old one stops working.');">@csrf
                                          <button class="dropdown-item"><i class="bx bx-key me-1"></i> {{ $e->attendance_pin ? 'Reset PIN' : 'Issue PIN' }}</button></form>
                                      @if($e->attendance_device)
                                      <form method="post" action="{{ route('attendance.forgetPhone', [$client->id, $e->id]) }}">@csrf
                                          <button class="dropdown-item"><i class="bx bx-mobile-vibration me-1"></i> Forget registered phone</button></form>
                                      @endif
                                      <form method="post" action="{{ route('attendance.fill', $client->id) }}">@csrf
                                          <input type="hidden" name="month" value="{{ $m }}"><input type="hidden" name="employee_id" value="{{ $e->id }}">
                                          <button class="dropdown-item" @disabled($month->isFuture())><i class="bx bx-check-double me-1"></i> Fill this guard's blanks as present</button></form>
                                  </div>
                              </div>
                              @endunless
                            </div>
                          </td>
                          <td>
                              @unless($row['former'])
                              <select class="form-select form-select-sm py-0 att-shift" style="width:5.8rem;font-size:.75rem" data-employee="{{ $e->id }}">
                                  <option value="">—</option>
                                  @foreach(\App\Support\Attendance\Roster::SHIFTS as $k => $label)
                                      <option value="{{ $k }}" @selected($row['shift'] === $k)>{{ $label }}</option>
                                  @endforeach
                              </select>
                              @endunless
                          </td>
                          <td>
                              @unless($row['former'])
                              <form method="post" action="{{ route('attendance.pin', [$client->id, $e->id]) }}" class="m-0"
                                    @if($e->attendance_pin) onsubmit="return confirm('Give {{ addslashes($e->name) }} a new PIN? The old one stops working.');" @endif>@csrf
                                  @if($e->attendance_pin)
                                      <button class="btn btn-xs btn-sm btn-outline-secondary py-0 px-2" style="font-size:.72rem" title="Guard has a PIN. Click to replace it."><i class="bx bx-check text-success"></i> Reset</button>
                                  @else
                                      <button class="btn btn-xs btn-sm btn-warning py-0 px-2" style="font-size:.72rem"><i class="bx bx-key"></i> Issue</button>
                                  @endif
                              </form>
                              @endunless
                          </td>
                          <td class="tot">{{ $row['worked'] }}</td>
                          <td class="tot">{{ $row['paid'] }}</td>
                          <td class="tot {{ $row['absent'] ? 'text-danger' : '' }}">{{ $row['absent'] }}</td>
                          <td class="tot text-muted">{{ $row['unmarked'] ?: '' }}</td>
                          @foreach($sheet->days as $n => $d)
                              @php($cell = $row['cells'][$n] ?? [])
                              @php($off = $cell ? null : ($row['off'][$n] ?? null))
                              @if($off)
                              {{-- Not this guard's day here (posted elsewhere, after the last day, before joining). --}}
                              <td class="cell off-post off-{{ $off['kind'] }} {{ $d['future'] ? 'future' : '' }} {{ in_array($d['weekday'], ['Sat', 'Sun']) ? 'we' : '' }}"
                                  data-date="{{ $d['date']->toDateString() }}" title="{{ \App\Support\Attendance\MonthSheet::offTitle($off, $sheet->clientNames) }}">{{ $off['kind'] === 'ended' ? '×' : '·' }}</td>
                              @continue
                              @endif
                              @php($away = $cell ? [] : ($row['away'][$n] ?? []))
                              @php($extra = $row['extra'][$n] ?? [])
                              @php($open = $row['open'][$n] ?? null)
                              @php($awayJson = $awayInfo($away ?: $extra))
                              <td class="cell {{ $away ? 'att-moved' : ($open ? 'att-own-open' : \App\Support\Attendance\MonthSheet::css($cell)) }} {{ $d['future'] ? 'future' : '' }} {{ in_array($d['weekday'], ['Sat', 'Sun']) ? 'we' : '' }} {{ $d['date']->toDateString() === $today ? 'today' : '' }}"
                                  data-date="{{ $d['date']->toDateString() }}" data-recs='@json($cellJson($cell))'
                                  @if($away) data-moved="1" @endif @if($open) data-open="{{ $open }}" @endif
                                  @if($away || $extra) data-away='@json($awayJson)' @endif
                                  @if($open) title="{{ \App\Support\Attendance\MonthSheet::openTitle($open, $extra) }}" @elseif($away || $extra) title="{{ \App\Support\Attendance\MonthSheet::awayTitle($away ?: $extra) }}" @endif
                                  >{{ \App\Support\Attendance\MonthSheet::text($row, $n) }}</td>
                          @endforeach
                      </tr>
                  @empty
                      <tr><td colspan="{{ count($sheet->days) + 7 }}" class="text-center text-muted py-4">No guards are posted to this client. Attach guards from the client page.</td></tr>
                  @endforelse
                  </tbody>
                  @if($sheet->rows)
                  <tfoot>
                      @foreach(['day' => $t['required_day'], 'night' => $t['required_night']] as $shift => $req)
                      <tr>
                          <td class="sticky-col text-start">{{ ucfirst($shift) }} present{{ $plan ? ' / ' . $req . ' required' : '' }}</td>
                          <td colspan="6"></td>
                          @foreach($sheet->days as $n => $d)
                              @php($have = $sheet->cover[$n][$shift])
                              @php($slot = $staffing['slots'][$d['date']->toDateString()][$shift] ?? null)
                              <td class="{{ ! $d['future'] && $plan && $have < $req ? 'short' : '' }} {{ $slot ? 'slot-' . $slot['state'] : '' }}"
                                  @if($slot) title="{{ \App\Support\Attendance\StaffingMonth::LABELS[$slot['state']] }}: {{ $slot['present'] }} of {{ $slot['required'] }}" @endif>{{ $d['future'] ? '' : $have }}</td>
                          @endforeach
                      </tr>
                      @endforeach
                  </tfoot>
                  @endif
              </table>
          </div>
      </div>

      <div class="row g-4 att-side">
          {{-- Shift plan --}}
          <div class="col-lg-6" id="shift-plan">
              <div class="card h-100">
                  <div class="card-header pb-2"><h6 class="mb-0"><i class="bx bx-time-five me-1"></i> Shift plan</h6>
                      <div class="small text-muted">How many guards this client needs on each shift. A change applies from the month you choose; earlier months keep their old plan.</div></div>
                  <div class="card-body">
                      <form method="post" action="{{ route('attendance.plan', $client->id) }}" id="plan-form">
                          @csrf
                          <div class="row g-2">
                              <div class="col-6"><label class="form-label small mb-0">Day guards</label>
                                  <input type="number" min="0" name="day_guards" id="plan-day" class="form-control form-control-sm" value="{{ old('day_guards', $plan->day_guards ?? 0) }}" data-saved="{{ $plan->day_guards ?? 0 }}" required></div>
                              <div class="col-6"><label class="form-label small mb-0">Night guards</label>
                                  <input type="number" min="0" name="night_guards" id="plan-night" class="form-control form-control-sm" value="{{ old('night_guards', $plan->night_guards ?? 0) }}" data-saved="{{ $plan->night_guards ?? 0 }}" required></div>
                              {{-- Totals of the Shift column above: setting guards to Day / Night fills these in; Save plan keeps them. --}}
                              <div class="col-12 small d-flex flex-wrap align-items-center gap-2" id="plan-roster">
                                  <span class="text-muted">Guards set on the sheet:
                                      <strong id="roster-day">{{ $t['posted_by_shift']['day'] }}</strong> day ·
                                      <strong id="roster-night">{{ $t['posted_by_shift']['night'] }}</strong> night<span id="roster-rotate-wrap" class="{{ $t['posted_by_shift']['rotate'] ? '' : 'd-none' }}"> ·
                                      <strong id="roster-rotate">{{ $t['posted_by_shift']['rotate'] }}</strong> rotate (not counted)</span></span>
                                  <button type="button" class="btn btn-xs btn-sm btn-outline-primary py-0 px-2" id="plan-use-roster" style="font-size:.72rem">Use these numbers</button>
                              </div>
                              <div class="col-12 d-none" id="plan-unsaved">
                                  <div class="alert alert-warning py-1 px-2 small mb-0">Plan filled in from the guards' shifts
                                      (saved plan: <span id="plan-was"></span>). Press <strong>Save plan</strong> to keep it.
                                      <a href="#" id="plan-undo" class="ms-1">Put back</a></div>
                              </div>
                              <div class="col-3"><label class="form-label small mb-0">Day starts</label><input type="time" name="day_start" class="form-control form-control-sm" value="{{ $times['day_start'] }}"></div>
                              <div class="col-3"><label class="form-label small mb-0">Day ends</label><input type="time" name="day_end" class="form-control form-control-sm" value="{{ $times['day_end'] }}"></div>
                              <div class="col-3"><label class="form-label small mb-0">Night starts</label><input type="time" name="night_start" class="form-control form-control-sm" value="{{ $times['night_start'] }}"></div>
                              <div class="col-3"><label class="form-label small mb-0">Night ends</label><input type="time" name="night_end" class="form-control form-control-sm" value="{{ $times['night_end'] }}"></div>
                              <div class="col-12">
                                  <div class="btn-group btn-group-sm w-100 mt-1" role="radiogroup" aria-label="Kind of change">
                                      <input type="radio" class="btn-check" name="plan_reason" id="pr-std" value="standard" @checked(old('plan_reason', 'standard') !== 'agreed_reduction')>
                                      <label class="btn btn-outline-secondary" for="pr-std">Lasting change</label>
                                      <input type="radio" class="btn-check" name="plan_reason" id="pr-agreed" value="agreed_reduction" @checked(old('plan_reason') === 'agreed_reduction')>
                                      <label class="btn btn-outline-secondary" for="pr-agreed">Temporary reduction agreed with the client</label>
                                  </div>
                              </div>
                              <div class="col-5"><label class="form-label small mb-0">Applies from</label><input type="month" name="effective_month" class="form-control form-control-sm" value="{{ old('effective_month', $m) }}" required></div>
                              <div class="col-7 pr-until {{ old('plan_reason') === 'agreed_reduction' ? '' : 'd-none' }}"><label class="form-label small mb-0">Until (last month)</label>
                                  <input type="month" name="until_month" class="form-control form-control-sm @error('until_month') is-invalid @enderror" value="{{ old('until_month') }}">
                                  @error('until_month')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                              <div class="col-12"><label class="form-label small mb-0">Note</label><input type="text" name="plan_note" class="form-control form-control-sm" placeholder="e.g. client added a night post" maxlength="255" value="{{ old('plan_note') }}"></div>
                              <div class="col-12 small text-muted pr-until {{ old('plan_reason') === 'agreed_reduction' ? '' : 'd-none' }}">
                                  Those months are not counted as short. The usual plan comes back by itself the month after. Bill the agreed number on the invoice.</div>
                          </div>
                          <button class="btn btn-sm btn-primary mt-3">Save plan</button>
                      </form>
                      @if($plans->isNotEmpty())
                          <hr>
                          <div class="small fw-semibold mb-1">History</div>
                          <table class="table table-sm small mb-0">
                              @foreach($plans as $p)
                                  <tr @class(['table-primary' => $plan && $p->id === $plan->id])>
                                      <td>From {{ $p->effective_month->format('M Y') }}</td>
                                      <td>{{ $p->day_guards }} day · {{ $p->night_guards }} night
                                          @if($p->isAgreedReduction())<span class="badge bg-label-info ms-1">Agreed with client until {{ $p->until_month?->format('M Y') }}</span>@endif
                                          @if($p->kind === 'restored')<span class="badge bg-label-secondary ms-1">Usual plan back</span>@endif</td>
                                      <td class="text-muted">{{ $p->day_start }}–{{ $p->day_end }} / {{ $p->night_start }}–{{ $p->night_end }}</td>
                                      <td class="text-muted">{{ $p->note }} {{ $p->user ? '· ' . $p->user->name : '' }}</td>
                                  </tr>
                              @endforeach
                          </table>
                      @endif
                  </div>
              </div>
          </div>

          {{-- Site and QR --}}
          <div class="col-lg-6">
              <div class="card h-100">
                  <div class="card-header pb-2"><h6 class="mb-0"><i class="bx bx-qr-scan me-1"></i> QR sign-in at the site</h6>
                      <div class="small text-muted">Guards scan the poster, enter their employee number and PIN. Sign-ins far from the site, from a different phone, or outside the guard's shift wait for review.</div></div>
                  <div class="card-body">
                      <form method="post" action="{{ route('attendance.site', $client->id) }}">
                          @csrf
                          <div class="row g-2 align-items-end">
                              <div class="col-4"><label class="form-label small mb-0">Latitude</label><input type="text" name="latitude" id="site-lat" class="form-control form-control-sm" value="{{ old('latitude', $client->latitude) }}" placeholder="5.6037"></div>
                              <div class="col-4"><label class="form-label small mb-0">Longitude</label><input type="text" name="longitude" id="site-lng" class="form-control form-control-sm" value="{{ old('longitude', $client->longitude) }}" placeholder="-0.1870"></div>
                              <div class="col-4"><label class="form-label small mb-0">Radius (m)</label><input type="number" name="attendance_radius_m" min="30" max="5000" class="form-control form-control-sm" value="{{ old('attendance_radius_m', $client->attendance_radius_m ?: 200) }}"></div>
                          </div>
                          <div class="d-flex flex-wrap gap-2 mt-2">
                              <button type="button" class="btn btn-sm btn-outline-secondary" id="site-here"><i class="bx bx-current-location"></i> Use my location (stand at the post)</button>
                              <button class="btn btn-sm btn-primary">Save site</button>
                          </div>
                          <div class="small text-muted mt-1" id="site-here-msg">
                              @if($client->latitude !== null)<a target="_blank" rel="noopener" href="https://www.google.com/maps?q={{ $client->latitude }},{{ $client->longitude }}">View on map</a>@else Not set: distance is not checked until it is. @endif
                          </div>
                      </form>
                      <hr>
                      <div class="d-flex flex-wrap gap-2 align-items-center">
                          <a class="btn btn-sm btn-primary" target="_blank" href="{{ route('attendance.poster', $client->id) }}"><i class="bx bx-printer"></i> Print QR poster</a>
                          @if($client->attendance_token)
                          <form method="post" action="{{ route('attendance.token', $client->id) }}" onsubmit="return confirm('Make a new QR code? The poster at the site stops working until you replace it.');">@csrf
                              <button class="btn btn-sm btn-outline-danger"><i class="bx bx-revision"></i> Replace QR code</button></form>
                          <span class="small text-muted">Replace it if a photo of the poster is being passed around.</span>
                          @endif
                      </div>
                      <hr>
                      <div class="small fw-semibold mb-1"><i class="bx bx-mobile-alt"></i> Guards without a smartphone</div>
                      <div class="small text-muted mb-2">A supervisor opens the kiosk on their own phone at the site (logged in) and taps each guard, or scans the guard's ID card.
                          Their location is recorded; marks made away from the site wait for review.</div>
                      <div class="d-flex flex-wrap gap-2">
                          <a class="btn btn-sm btn-outline-primary" href="{{ route('attendance.kiosk', $client->id) }}"><i class="bx bx-mobile-alt"></i> Open supervisor kiosk</a>
                          <a class="btn btn-sm btn-outline-secondary" target="_blank" href="{{ route('attendance.idCards', $client->id) }}"><i class="bx bx-id-card"></i> Print guard ID cards</a>
                      </div>
                  </div>
              </div>
          </div>
      </div>
  </div>

  {{-- Cell editor --}}
  <div id="att-pop">
      <div class="d-flex justify-content-between align-items-start mb-1">
          <div><div class="pop-date-line"><span id="pop-date"></span> <span id="pop-when" class="badge"></span></div><div class="fw-semibold small" id="pop-name"></div><div id="pop-phone" style="font-size:.72rem"></div></div>
          <button type="button" class="btn-close btn-sm" id="pop-close" aria-label="Close"></button>
      </div>
      <div class="btn-group btn-group-sm w-100 mb-2" role="group">
          <input type="radio" class="btn-check" name="pop-shift" id="pop-day" value="day"><label class="btn btn-outline-secondary" for="pop-day">Day</label>
          <input type="radio" class="btn-check" name="pop-shift" id="pop-night" value="night"><label class="btn btn-outline-secondary" for="pop-night">Night</label>
      </div>
      <div id="pop-info" class="small mb-2"></div>
      <div class="d-flex flex-wrap gap-1" id="pop-buttons">
          <a type="button" class="btn btn-success text-white" data-status="present">P</a>
          <a type="button" class="btn btn-danger text-white" data-status="absent">A</a>
          <a type="button" class="btn btn-outline-primary " data-status="off">Off Duty</a>
          <a type="button" class="btn btn-outline-primary " data-status="sick">Sick</a>
          <a type="button" class="btn btn-outline-primary " data-status="pass">Pass</a>
          <a type="button" class="btn btn-outline-secondary " data-status="terminated">Terminated</a>
          <a type="button" class="btn btn-outline-secondary " data-status="clear">Clear</a>
      </div>
      <div id="pop-move" class="mt-2 pt-2 border-top">
          <div class="small fw-semibold mb-1">Moved to another client for this shift</div>
          <div class="d-flex gap-1">
              <select id="pop-move-to" class="form-select form-select-sm">
                  <option value="">Choose client…</option>
                  @foreach($moveTargets as $t)<option value="{{ $t['id'] }}">{{ $t['name'] }}</option>@endforeach
              </select>
              <button type="button" class="btn btn-sm btn-info text-white" id="pop-move-go">Move</button>
          </div>
          <div class="text-muted" style="font-size:.7rem">Recorded as present there; shows <strong>M</strong> here. No absence, no deduction.</div>
      </div>
      <div id="pop-err" class="text-danger small mt-1"></div>
  </div>
  @endsection

  @section('scripts')
  <script>
  (function () {
      const csrf = @json(csrf_token());
      const markUrl = @json(route('attendance.mark', $client->id));
      const shiftUrl = @json(route('attendance.shift', $client->id));
      const CODES = @json(\App\Models\Attendance::CODES);
      const LABELS = @json(\App\Models\Attendance::LABELS);
      const PENDING_AS = @json(array_filter(\App\Support\Attendance\ShiftReasons::GUARD_STATUS) + ['Present' => 'present']);
      const overtimeUrl = @json(url('overtime'));
      const moveUrl = @json(route('attendance.move', $client->id));
      const sheetUrl = @json(url('attendance'));
      const pop = document.getElementById('att-pop');
      let current = null;   // {td, employee, date}

      // Which date am I on? Hovering a cell lights up its date header and guard row; the cell
      // being edited keeps that until the popup closes.
      const grid = document.getElementById('att-grid');
      const head = date => grid.querySelector('thead th.day-h[data-date="' + date + '"]');
      function mark(td, cls, on) {
          if (!td) return;
          td.classList.toggle(cls, on);
          const th = head(td.dataset.date);
          th && th.classList.toggle(cls, on);
          grid.querySelectorAll('td.cell[data-date="' + td.dataset.date + '"]').forEach(c => c !== td && c.classList.toggle(cls + '-col', on));
          td.closest('tr').classList.toggle(cls + '-row', on);
      }
      let hovered = null, active = null;
      grid.addEventListener('mouseover', ev => {
          const td = ev.target.closest('td.cell');
          if (td === hovered) return;
          mark(hovered, 'hover', false);
          hovered = td;
          mark(td, 'hover', true);
      });
      grid.addEventListener('mouseleave', () => { mark(hovered, 'hover', false); hovered = null; });
      function setActive(td) { mark(active, 'active', false); active = td; mark(td, 'active', true); }

      function post(url, body) {
          return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body) })
              .then(r => r.json().catch(() => ({})).then(j => { if (!r.ok) throw new Error(j.message || 'Could not save (' + r.status + ')'); return j; }));
      }
      function esc(s) { const d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

      function render(td, recs) {
          td.dataset.recs = JSON.stringify(recs);
          const shifts = ['day', 'night'].filter(s => recs[s]);
          // Same codes as the server (MonthSheet::code): overtime in review shows what it will become, e.g. "P?".
          const code = r => r.status === 'pending' && r.overtime_id && PENDING_AS[r.reason] ? CODES[PENDING_AS[r.reason]] + '?' : (CODES[r.status] || '?');
          const left = td.dataset.open && !recs[td.dataset.open] ? td.dataset.open : null;   // own shift still to be marked
          td.textContent = ['day', 'night'].filter(s => recs[s] || s === left).map(s => recs[s] ? code(recs[s]) : '-').join('/');
          if (!td.textContent && td.dataset.moved) td.textContent = 'M';
          td.classList.remove('att-present', 'att-absent', 'att-leave', 'att-pending', 'att-terminated', 'att-own-open', 'att-moved');
          if (!shifts.length && td.dataset.moved) td.classList.add('att-moved');
          if (left) { td.classList.add('att-own-open'); }
          else {
          const st = shifts.map(s => recs[s].status);
          if (st.includes('pending')) td.classList.add('att-pending');
          else if (st.includes('absent')) td.classList.add('att-absent');
          else if (st.includes('terminated')) td.classList.add('att-terminated');
          else if (st.includes('present')) td.classList.add('att-present');
          else if (st.length) td.classList.add('att-leave');
          }
          document.getElementById('att-refresh').classList.remove('d-none');
          document.dispatchEvent(new Event('att:changed'));
      }

      function showInfo() {
          const recs = JSON.parse(current.td.dataset.recs || '{}');
          const shift = document.querySelector('input[name=pop-shift]:checked').value;
          const r = recs[shift];
          let how = 'marked by operations';
          if (r && r.source === 'scan') how = 'scanned' + (r.time ? ' at ' + esc(r.time) : '') + (r.distance != null ? ', ' + esc(r.distance) + ' m from site' : '');
          if (r && r.source === 'kiosk') how = 'marked on the supervisor kiosk';
          if (r && r.overtime_id) how = 'from <a href="' + overtimeUrl + '/' + encodeURIComponent(r.overtime_id) + '/open">overtime entry #' + esc(r.overtime_id) + '</a>' + (r.reason ? ' (' + esc(r.reason) + ')' : '')
              + '<div class="text-muted mt-1">Change it on the overtime entry: approving it confirms this shift, deleting or rejecting it puts the sheet back.</div>';
          const away = JSON.parse(current.td.dataset.away || '{}')[shift];
          const dayOpen = current.td.dataset.open;
          let html = r ? '<span class="badge bg-label-secondary">' + esc(LABELS[r.status] || r.status) + '</span> ' + how
              : '<span class="text-muted">Nothing recorded for this shift.</span>';
          if (!r && away) {
              html = '<span class="badge bg-label-info">' + (away.moved_here ? 'Moved' : 'Elsewhere') + '</span> '
                  + (away.moved_here ? 'Moved to ' : 'At ') + '<a href="' + sheetUrl + '/' + away.client_id + '?month=' + current.date.slice(0, 7) + '">' + esc(away.client) + '</a>: '
                  + esc((LABELS[away.status] || away.status).toLowerCase()) + (away.overtime_id ? ' (overtime #' + esc(away.overtime_id) + ')' : '') + '.'
                  + '<div class="text-muted mt-1">Not an absence here, so no deduction.</div>'
                  + (away.cancellable ? '<button type="button" class="btn btn-sm btn-success mt-1" id="pop-not-moved">He was here: mark P</button> '
                      + '<button type="button" class="btn btn-sm btn-outline-danger mt-1" id="pop-move-cancel">Cancel move</button>' : '')
                  + (away.overtime_id ? '<div class="text-muted mt-1">He can\'t be at two posts on one shift. If he was here for the ' + shift + ' shift, correct '
                      + '<a href="' + overtimeUrl + '/' + encodeURIComponent(away.overtime_id) + '/open">the overtime entry</a>. If he worked here on the '
                      + (shift === 'day' ? 'night' : 'day') + ' shift, choose ' + (shift === 'day' ? 'Night' : 'Day') + ' above, then P.</div>' : '');
          } else if (!r && dayOpen === shift) {
              const all = Object.assign({}, JSON.parse(current.td.dataset.away || '{}'), recs), other = all[shift === 'day' ? 'night' : 'day'];
              html = '<strong>His own ' + shift + ' shift is not marked yet.</strong>'
                  + (other ? ' He covered the ' + (shift === 'day' ? 'night' : 'day') + (other.client ? ' at ' + esc(other.client) : ' here')
                      + (other.overtime_id ? ' on <a href="' + overtimeUrl + '/' + encodeURIComponent(other.overtime_id) + '/open">overtime #' + esc(other.overtime_id) + '</a>' : '') + '.' : '')
                  + '<div class="text-muted mt-1">Press P if he was here. The overtime stays as it is.</div>';
          }
          if (current.virtual && r) {
              html += '<div class="text-muted mt-1">Off duty that shift: his own row keeps OFF. This O.T cover row only changes through the overtime entry.</div>';
          }
          document.getElementById('pop-buttons').style.display = current.virtual ? 'none' : '';
          const canMove = !current.virtual && !r && !away && !current.former && !current.td.classList.contains('future');
          document.getElementById('pop-move').style.display = canMove ? '' : 'none';
          if (r && r.flags && r.flags.length) html += '<div class="text-warning mt-1">' + r.flags.map(esc).join('<br>') + '</div>';
          if (r && r.note) html += '<div class="text-muted mt-1">' + esc(r.note) + '</div>';
          document.getElementById('pop-info').innerHTML = html;
          const cancel = document.getElementById('pop-move-cancel');
          const notMoved = document.getElementById('pop-not-moved');
          notMoved && notMoved.addEventListener('click', () => {
              post(markUrl, { employee_id: current.employee, date: current.date, shift, status: 'present', not_moved: true })
                  .then(() => location.reload()).catch(err => { document.getElementById('pop-err').textContent = err.message; });
          });
          cancel && cancel.addEventListener('click', () => {
              post(moveUrl, { employee_id: current.employee, date: current.date, shift, action: 'cancel' })
                  .then(() => location.reload()).catch(err => { document.getElementById('pop-err').textContent = err.message; });
          });
      }

      document.getElementById('pop-move-go').addEventListener('click', function () {
          const to = document.getElementById('pop-move-to').value;
          if (!to) { document.getElementById('pop-err').textContent = 'Choose the client the guard was moved to.'; return; }
          const shift = document.querySelector('input[name=pop-shift]:checked').value;
          post(moveUrl, { employee_id: current.employee, date: current.date, shift, to_client_id: to })
              .then(() => location.reload()).catch(err => { document.getElementById('pop-err').textContent = err.message; });
      });

      document.getElementById('att-grid').addEventListener('click', function (ev) {
          const td = ev.target.closest('td.cell');
          if (!td || td.classList.contains('off-post')) return;   // not this guard's day here
          const tr = td.closest('tr');
          current = { td, employee: tr.dataset.employee, date: td.dataset.date, former: tr.classList.contains('former'), virtual: tr.dataset.virtual === '1' };
          const recs = JSON.parse(td.dataset.recs || '{}');
          const own = tr.dataset.shift;
          const awayRecs = JSON.parse(td.dataset.away || '{}');
          // Own shift still to be marked: open on it, so P marks the right shift.
          const openShift = td.dataset.open && !recs[td.dataset.open] ? td.dataset.open : null;
          const shift = openShift ? openShift : recs.day && !recs.night ? 'day' : recs.night && !recs.day ? 'night'
              : awayRecs.day && !awayRecs.night ? 'day' : awayRecs.night && !awayRecs.day ? 'night' : (own === 'night' ? 'night' : 'day');
          document.getElementById('pop-' + shift).checked = true;
          document.getElementById('pop-name').textContent = tr.dataset.name;
          const ph = tr.dataset.phone;
          document.getElementById('pop-phone').innerHTML = ph ? '<a class="text-muted" href="tel:' + ph.replace(/\D+/g, '') + '"><i class="bx bx-phone"></i> ' + esc(ph) + '</a>' : '';
          const dd = new Date(td.dataset.date + 'T00:00');
          document.getElementById('pop-date').textContent = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'][dd.getDay()] + ' ' + dd.getDate() + ' '
              + ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][dd.getMonth()] + ' ' + dd.getFullYear();
          const when = document.getElementById('pop-when'), todayStr = @json($today);
          when.textContent = td.dataset.date === todayStr ? 'Today' : (td.dataset.date > todayStr ? 'Future' : '');
          when.className = 'badge ' + (td.dataset.date === todayStr ? 'bg-primary' : td.dataset.date > todayStr ? 'bg-label-secondary' : 'd-none');
          setActive(td);
          document.getElementById('pop-err').textContent = '';
          showInfo();
          const rect = td.getBoundingClientRect();
          pop.style.display = 'block';
          let left = rect.left + window.scrollX - 100;
          left = Math.max(8, Math.min(left, window.scrollX + document.documentElement.clientWidth - pop.offsetWidth - 8));
          pop.style.left = left + 'px';
          pop.style.top = (rect.bottom + window.scrollY + 4) + 'px';
      });
      document.querySelectorAll('input[name=pop-shift]').forEach(i => i.addEventListener('change', showInfo));
      document.getElementById('pop-close').onclick = () => { pop.style.display = 'none'; setActive(null); };
      document.addEventListener('keydown', e => { if (e.key === 'Escape') { pop.style.display = 'none'; setActive(null); } });

      pop.querySelectorAll('[data-status]').forEach(btn => btn.addEventListener('click', function () {
          const status = this.dataset.status;
          const shift = document.querySelector('input[name=pop-shift]:checked').value;
          const td = current.td;
          post(markUrl, { employee_id: current.employee, date: current.date, shift, status })
              .then(() => {
                  const recs = JSON.parse(td.dataset.recs || '{}');
                  if (status === 'clear') delete recs[shift];
                  else recs[shift] = Object.assign({}, recs[shift] || { source: 'manual' }, { status, flags: null });
                  render(td, recs);
                  pop.style.display = 'none';
              })
              .catch(err => { document.getElementById('pop-err').textContent = err.message; });
      }));

      // Shift plan totals follow the Shift column: Day / Night guards are counted into the plan form.
      const planDay = document.getElementById('plan-day'), planNight = document.getElementById('plan-night');
      function rosterCounts() {
          const n = { day: 0, night: 0, rotate: 0, unset: 0 };
          document.querySelectorAll('.att-shift').forEach(s => { n[s.value in n ? s.value : 'unset']++; });
          return n;
      }
      function showRoster(n) {
          document.getElementById('roster-day').textContent = n.day;
          document.getElementById('roster-night').textContent = n.night;
          document.getElementById('roster-rotate').textContent = n.rotate;
          document.getElementById('roster-rotate-wrap').classList.toggle('d-none', !n.rotate);
          const posted = document.getElementById('posted-by-shift');
          if (posted) posted.textContent = n.day + ' day · ' + n.night + ' night · ' + n.rotate + ' rotate';
      }
      function planChanged() {
          const changed = String(planDay.value) !== String(planDay.dataset.saved) || String(planNight.value) !== String(planNight.dataset.saved);
          document.getElementById('plan-was').textContent = planDay.dataset.saved + ' day, ' + planNight.dataset.saved + ' night';
          document.getElementById('plan-unsaved').classList.toggle('d-none', !changed);
          [planDay, planNight].forEach(i => i.classList.toggle('border-warning', String(i.value) !== String(i.dataset.saved)));
      }
      function fillPlan() {
          const n = rosterCounts();
          showRoster(n);
          if (!planDay || !planNight) return;
          planDay.value = n.day;
          planNight.value = n.night;
          planChanged();
      }
      document.getElementById('plan-use-roster').addEventListener('click', fillPlan);
      document.getElementById('plan-undo').addEventListener('click', function (e) {
          e.preventDefault();
          planDay.value = planDay.dataset.saved; planNight.value = planNight.dataset.saved; planChanged();
      });
      [planDay, planNight].forEach(i => i.addEventListener('input', planChanged));

      document.querySelectorAll('.att-shift').forEach(sel => sel.addEventListener('change', function () {
          const tr = this.closest('tr');
          const was = tr.dataset.shift || '';
          post(shiftUrl, { employee_id: this.dataset.employee, shift: this.value || null })
              .then(() => { tr.dataset.shift = this.value; document.dispatchEvent(new Event('att:changed')); this.classList.add('is-valid'); setTimeout(() => this.classList.remove('is-valid'), 1200); fillPlan(); })
              .catch(err => { this.value = was; alert(err.message); });
      }));

      const here = document.getElementById('site-here');
      here && here.addEventListener('click', function () {
          const msg = document.getElementById('site-here-msg');
          if (!navigator.geolocation) { msg.textContent = 'This browser cannot share its location.'; return; }
          msg.textContent = 'Getting location…';
          navigator.geolocation.getCurrentPosition(p => {
              document.getElementById('site-lat').value = p.coords.latitude.toFixed(7);
              document.getElementById('site-lng').value = p.coords.longitude.toFixed(7);
              msg.textContent = 'Location filled in (accuracy about ' + Math.round(p.coords.accuracy) + ' m). Press Save site.';
          }, e => { msg.textContent = 'Could not get location: ' + e.message; }, { enableHighAccuracy: true, timeout: 20000 });
      });
  })();
  </script>
  <script>
  // Find guards, tick them, fill their blanks as present for the chosen days (docs/guard-attendance.md, 3c).
  (function () {
      const grid = document.getElementById('att-grid');
      const q = document.getElementById('att-q');
      if (!grid || !q) return;
      const form = document.getElementById('att-fill');
      const today = @json($today);
      const store = 'att-sheet:' + @json($client->id);
      const rows = Array.from(grid.querySelectorAll('tbody tr[data-employee]'));
      const pick = tr => tr.querySelector('.att-pick');
      const all = document.getElementById('att-tick-all');
      const from = document.getElementById('att-from'), to = document.getElementById('att-to');
      const go = document.getElementById('att-fill-go');
      const FILLABLE = ['day', 'night'];   // Rotate / no shift: Fill does not know which shift, so it skips them.

      const norm = s => String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
      const digits = s => String(s || '').replace(/\D+/g, '');
      rows.forEach(tr => {
          tr._hay = norm(tr.dataset.name + ' ' + tr.dataset.no);
          tr._num = ' ' + digits(tr.dataset.no) + ' ' + digits(tr.dataset.phone);
      });

      // "kofi mensah" = both words; "kofi, ama, 1042" = any of them (paste a list of names).
      function parse(text) {
          return text.split(/[,;\n]+/).map(g => norm(g).trim().split(/\s+/).filter(Boolean)).filter(g => g.length);
      }
      function matches(tr, groups) {
          if (!groups.length) return true;
          return groups.some(terms => terms.every(t => tr._hay.includes(t) || (/^\d{2,}$/.test(t) && tr._num.includes(t))));
      }
      function emptyCell(td) {
          if (td.classList.contains('off-post')) return false;
          if (td.dataset.open) { try { return !JSON.parse(td.dataset.recs || '{}')[td.dataset.open]; } catch (e) { return false; } }
          if (td.dataset.moved) return false;
          try { return Object.keys(JSON.parse(td.dataset.recs || '{}')).length === 0; } catch (e) { return false; }
      }
      function blanks(tr) {
          const a = from ? from.value : '', b = to ? to.value : today;
          let n = 0;
          tr.querySelectorAll('td.cell[data-date]').forEach(td => {
              const d = td.dataset.date;
              if (d <= today && (!a || d >= a) && (!b || d <= b) && emptyCell(td)) n++;
          });
          return n;
      }
      const filter = () => (document.querySelector('input[name=att-f]:checked') || {}).value || 'all';

      function update() {
          const groups = parse(q.value), f = filter();
          let shown = 0, ticked = 0, hiddenTicked = 0, days = 0, skipped = [];
          rows.forEach(tr => {
              const cb = pick(tr), on = !!(cb && cb.checked), shift = tr.dataset.shift;
              const n = (f === 'blank' || on) ? blanks(tr) : 0;
              const ok = matches(tr, groups) && (f === 'all' || (f === 'day' && shift === 'day') || (f === 'night' && shift === 'night')
                  || (f === 'blank' && n > 0) || (f === 'ticked' && on));
              tr.classList.toggle('d-none', !ok);
              tr.classList.toggle('ticked', on);
              if (ok) shown++;
              if (on) {
                  ticked++;
                  if (!ok) hiddenTicked++;
                  if (FILLABLE.includes(shift)) days += n; else skipped.push(tr.dataset.name);
              }
          });
          document.getElementById('att-shown').textContent = (groups.length || f !== 'all') ? 'Showing ' + shown + ' of ' + rows.length + ' guards' : rows.length + ' guards';

          const visible = rows.filter(tr => !tr.classList.contains('d-none') && pick(tr)).map(pick);
          if (all) {
              const c = visible.filter(cb => cb.checked).length;
              all.checked = visible.length > 0 && c === visible.length;
              all.indeterminate = c > 0 && c < visible.length;
          }
          if (!form) return;
          document.getElementById('att-sel-count').innerHTML = ticked
              ? '<strong>' + ticked + '</strong> guard' + (ticked === 1 ? '' : 's') + ' ticked' + (hiddenTicked ? ' <span class="text-muted">(' + hiddenTicked + ' not shown)</span>' : '')
              : 'No guards ticked';
          document.getElementById('att-sel-clear').classList.toggle('d-none', !ticked);
          go.disabled = days === 0;
          go.querySelector('span').textContent = ticked ? 'Fill ' + days + ' blank day' + (days === 1 ? '' : 's') : 'Fill';
          go.dataset.days = days;
          go.dataset.guards = ticked - skipped.length;
          document.getElementById('att-fill-warn').textContent = skipped.length
              ? skipped.length + ' ticked guard' + (skipped.length === 1 ? ' has' : 's have') + ' no Day or Night shift and will be skipped (set it in the Shift column): '
                  + skipped.slice(0, 3).join(', ') + (skipped.length > 3 ? '…' : '')
              : (ticked && !days ? 'No blank days for the ticked guards in these dates.' : '');
      }

      // Ticking: one box, Shift+click for a run of rows, the header box for every guard shown.
      let last = null;
      grid.addEventListener('click', ev => {
          const cb = ev.target.closest('.att-pick');
          if (!cb) return;
          if (ev.shiftKey && last && last !== cb) {
              const vis = rows.filter(tr => !tr.classList.contains('d-none') && pick(tr)).map(pick);
              const i = vis.indexOf(last), j = vis.indexOf(cb);
              if (i > -1 && j > -1) vis.slice(Math.min(i, j), Math.max(i, j) + 1).forEach(x => { x.checked = cb.checked; });
          }
          last = cb;
          update();
      });
      all && all.addEventListener('change', () => {
          rows.forEach(tr => { const cb = pick(tr); if (cb && !tr.classList.contains('d-none')) cb.checked = all.checked; });
          update();
      });
      const clear = document.getElementById('att-sel-clear');
      clear && clear.addEventListener('click', () => { rows.forEach(tr => { const cb = pick(tr); if (cb) cb.checked = false; }); update(); });

      // Search: Enter ticks the first unticked match and clears the box for the next name; Esc clears.
      q.addEventListener('input', update);
      q.addEventListener('keydown', ev => {
          if (ev.key === 'Escape') { q.value = ''; update(); return; }
          if (ev.key !== 'Enter') return;
          ev.preventDefault();
          const hit = rows.find(tr => !tr.classList.contains('d-none') && pick(tr) && !pick(tr).checked);
          if (!hit) { q.classList.add('is-invalid'); setTimeout(() => q.classList.remove('is-invalid'), 900); return; }
          pick(hit).checked = true;
          last = pick(hit);
          q.value = '';
          update();
          hit.animate([{ backgroundColor: '#d9f2e1' }, { backgroundColor: 'transparent' }], { duration: 900 });
      });
      document.addEventListener('keydown', ev => {
          if (ev.key === '/' && !/^(INPUT|SELECT|TEXTAREA)$/.test(document.activeElement.tagName)) { ev.preventDefault(); q.focus(); }
      });
      document.querySelectorAll('input[name=att-f]').forEach(r => r.addEventListener('change', update));

      // Dates and the up-to buttons.
      function dates(changed) {
          if (from.value && to.value && from.value > to.value) { (changed === from ? to : from).value = changed.value; }
          update();
      }
      from && from.addEventListener('change', () => dates(from));
      to && to.addEventListener('change', () => dates(to));
      form && form.querySelectorAll('[data-to]').forEach(b => b.addEventListener('click', () => { to.value = b.dataset.to; dates(to); }));

      // A mark or shift change on the sheet changes the counts.
      document.addEventListener('att:changed', update);

      form && form.addEventListener('submit', ev => {
          const ids = rows.filter(tr => pick(tr) && pick(tr).checked && FILLABLE.includes(tr.dataset.shift)).map(tr => pick(tr).value);
          const fmt = s => new Date(s + 'T00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
          const span = from.value === to.value ? fmt(from.value) : fmt(from.value) + ' to ' + fmt(to.value);
          if (!ids.length || !confirm('Mark ' + go.dataset.days + ' blank day(s) as Present for ' + ids.length + ' guard(s), ' + span + '?\n\nDays already marked (A, Off, Sick, scans…) are left as they are.')) {
              ev.preventDefault();
              return;
          }
          form.querySelectorAll('input[name="employee_ids[]"]').forEach(i => i.remove());
          ids.forEach(id => { const i = document.createElement('input'); i.type = 'hidden'; i.name = 'employee_ids[]'; i.value = id; form.appendChild(i); });
          try { sessionStorage.setItem(store, JSON.stringify({ q: q.value, f: filter() })); } catch (e) {}
          go.disabled = true;
      });

      // Back from a fill: keep the search and filter that were on.
      try {
          const s = JSON.parse(sessionStorage.getItem(store) || 'null');
          sessionStorage.removeItem(store);
          if (s) {
              q.value = s.q || '';
              const r = document.getElementById('att-f-' + (s.f === 'ticked' ? 'all' : s.f));
              if (r) r.checked = true;
          }
      } catch (e) {}
      update();
  })();
  </script>
  @include('partials.staffing_panel')
  <script>
  document.querySelectorAll('input[name=plan_reason]').forEach(function (r) {
      r.addEventListener('change', function () {
          var on = document.getElementById('pr-agreed').checked;
          document.querySelectorAll('.pr-until').forEach(function (el) { el.classList.toggle('d-none', !on); });
          document.querySelector('input[name=until_month]').required = on;
      });
  });
  // Open on today's column (from the overview, the work is usually today's).
  (function () {
      var jump = document.getElementById('att-jump');
      jump && jump.addEventListener('click', function () {
          var th = document.querySelector('#att-grid thead th.today'), box = th && th.closest('.table-responsive');
          var name = document.querySelector('#att-grid thead .sticky-col');
          if (box) { box.scrollTo({ left: Math.max(0, th.offsetLeft - (name ? name.offsetWidth : 0) - th.offsetWidth * 3), behavior: 'smooth' }); }
          th && th.animate([{ transform: 'scale(1)' }, { transform: 'scale(1.25)' }, { transform: 'scale(1)' }], { duration: 600 });
      });
      var th = document.querySelector('#att-grid thead th.today');
      var box = th && th.closest('.table-responsive');
      var name = document.querySelector('#att-grid thead .sticky-col');
      if (box && th.offsetLeft > box.clientWidth) {
          box.scrollLeft = th.offsetLeft - (name ? name.offsetWidth : 0) - th.offsetWidth * 3;
      }
  })();
  </script>
  @endsection
</x-hr-dashboard>

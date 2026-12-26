<x-hr-dashboard>

  @section('css')
  <style>
      .pl-metric { border-radius: 10px; padding: .7rem .9rem; background: #fff; border: 1px solid #e5e7eb; height: 100%; }
      .pl-metric .k { font-size: .75rem; color: #6b7280; }
      .pl-metric .v { font-size: 1.2rem; font-weight: 700; font-variant-numeric: tabular-nums; }
      .pl-chip { border: 1px solid #d0d5dd; border-radius: 999px; padding: .2rem .75rem; background: #fff; font-size: .85rem; cursor: pointer; }
      .pl-chip.active { background: #111827; color: #fff; border-color: #111827; }
      .pl-st { font-size: .72rem; font-weight: 600; border-radius: 999px; padding: .1rem .55rem; white-space: nowrap; }
      .pl-st.saved { background: #e0e7ff; color: #3730a3; }
      .pl-st.confirmed { background: #dcfce7; color: #166534; }
      .pl-st.paid { background: #166534; color: #fff; }
      #plTable td { vertical-align: middle; font-size: .875rem; }
      #plTable tr.pl-flag td { background: #fff7ed; }
      .pl-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
      .pl-bar { position: sticky; bottom: 0; background: #fff; border-top: 1px solid #e5e7eb; padding: .75rem 1rem; z-index: 5; }
      /* Saved and confirmed by bank and MoMo (same look as the payment cards' breakdowns) */
      .pl-bd .table td, .pl-bd .table th { font-size: .82rem; }
      .pl-bd .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
      .pl-bd .pl-sub { font-size: .68rem; font-weight: 400; color: #6b7280; }
      .pl-bd tr.pl-g { cursor: pointer; }
      .pl-bd tr.pl-g:hover td { background: #f5f7ff; }
      .pl-bd tr.pl-g.active td { background: #e0e7ff; font-weight: 600; }
      .pl-n { display: inline-block; min-width: 1.6rem; text-align: right; color: #6b7280; }
      .pl-ch { font-size: .75rem; border-radius: 999px; padding: .05rem .5rem; white-space: nowrap; }
      .pl-ch-bank { background: #eef4ff; color: #1d4ed8; }
      .pl-ch-momo { background: #fff4e5; color: #9a5b00; }
      #plTable_wrapper .dt-layout-row { padding: 0 .75rem; }
  </style>
  <link rel="stylesheet" href="{{ asset('libs/datatables/2.3.5/css/dataTables.dataTables.css') }}" />
  @endsection

  @section('side_nav')
    @include('partials.payroll_side_nav')
  @endsection

  @section('content')
  @php
      $money = fn ($v) => number_format((float) $v, 2);
      $saved = $rows->where('status', 'saved');
      $confirmed = $rows->where('status', 'confirmed');
      $everyone = $rows->concat($paidRows);
      $offices = $everyone->map(fn ($r) => $r->salary?->field?->name)->filter()->unique()->sort()->values();
      $clients = $everyone->map(fn ($r) => $r->salary?->client?->business_name ?: $r->salary?->client?->name)->filter()->unique()->sort()->values();
      $open = $run->status === 'open';
  @endphp
  <div class="container-xxl flex-grow-1 container-p-y">
      <x-back-link :href="route('salary-payments.index', ['month' => \App\Support\PaymentRuns::month($run->salary_month)->format('Y-m')])" label="Salary payments" />
      <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mt-1 mb-3">
          <h4 class="mb-0">Pay list · {{ $label }} @if(! $open)<span class="badge bg-secondary">Closed</span>@endif</h4>
          <span class="small text-muted">Save on Salary payments → Confirm → Approve (Finance Manager or Director). Approved staff stay on the list as Paid.</span>
      </div>

      @include('flash-messages')
      @if($errors->any())<div class="alert alert-danger">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

      {{-- Closed with guards still listed: where they can go (PayList::moveTargets). --}}
      @if($targets)
          <div class="alert alert-warning">
              <strong>This payment is closed, and {{ collect($targets)->sum('n') }} guard(s) on its list were not paid.</strong>
              Tick them below and move them to the open payment; they arrive as Saved, to be confirmed there.
              @foreach($targets as $c => $t)
                  <div class="small mt-1">
                      {{ \App\Support\SalaryFunding::CHANNELS[$c] }}: {{ $t['n'] }} · GH₵ {{ $money($t['amount']) }} →
                      @if($t['run'])
                          <a href="{{ route('pay-list.show', $t['run']->id) }}">{{ $t['label'] }}</a> (GH₵ {{ $money($t['free']) }} free)
                      @else
                          no open payment is funded for {{ \App\Support\SalaryFunding::CHANNELS[$c] }} yet:
                          <a href="{{ route('salary-funding.create', ['month' => \App\Support\PaymentRuns::month($run->salary_month)->format('Y-m'), 'channel' => $c]) }}">fund it first</a>
                      @endif
                  </div>
              @endforeach
          </div>
      @endif

      <div class="row g-2 mb-3">
          <div class="col-6 col-md-2"><div class="pl-metric"><div class="k">Funded</div><div class="v">{{ $isFunded ? $money($funded) : '—' }}</div></div></div>
          <div class="col-6 col-md-2"><div class="pl-metric"><div class="k">Paid · {{ $paidRows->count() }}</div><div class="v">{{ $money($paid) }}</div></div></div>
          <div class="col-6 col-md-2"><div class="pl-metric"><div class="k">Confirmed · {{ $confirmed->count() }}</div><div class="v" style="color:#166534">{{ $money($confirmed->sum('net')) }}</div></div></div>
          <div class="col-6 col-md-2"><div class="pl-metric"><div class="k">Saved · {{ $saved->count() }}</div><div class="v" style="color:#3730a3">{{ $money($saved->sum('net')) }}</div></div></div>
          <div class="col-12 col-md-4"><div class="pl-metric"><div class="k">Left after the whole list</div>
              @php $after = $left - $rows->sum('net'); @endphp
              <div class="v {{ $after < 0 ? 'text-danger' : '' }}">{{ $isFunded ? $money($after) : 'Not funded' }}</div>
              @if($isFunded && $funded > 0)
                  <div class="progress mt-1" style="height:7px">
                      <div class="progress-bar bg-secondary" style="width:{{ min(100, $paid / $funded * 100) }}%"></div>
                      <div class="progress-bar bg-success" style="width:{{ min(100, $confirmed->sum('net') / $funded * 100) }}%"></div>
                      <div class="progress-bar" style="background:#818cf8;width:{{ min(100, $saved->sum('net') / $funded * 100) }}%"></div>
                  </div>
              @endif
          </div></div>
      </div>

      {{-- Saved, confirmed and paid, by where they are paid: each bank (Bank staff) and MoMo by field office. Click one to list only its staff. --}}
      @if($everyone->isNotEmpty())
      @php
          $bdSections = ['bank' => ['Bank · by bank', 'Bank staff only'], 'momo' => ['MoMo · by field office', 'MoMo staff only']];
          $bdParts = array_filter($bdSections, fn ($k) => ! empty($groups[$k]), ARRAY_FILTER_USE_KEY);
          $sa = fn ($n, $amt) => '<span class="pl-n">' . $n . '</span> · ' . $money($amt);
      @endphp
      <div class="card mb-3">
          <div class="card-header py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
              <strong>Saved, confirmed and paid, by bank and MoMo</strong>
              <span class="small text-muted">Click a bank or an office to list only its staff below; click it again for everyone.</span>
          </div>
          <div class="card-body pb-1">
              <div class="row g-3">
              @foreach($bdParts as $ch => [$bdTitle, $bdNote])
                  @php $list = $groups[$ch]; @endphp
                  <div class="col-xl-{{ count($bdParts) > 1 ? 6 : 12 }} pl-bd">
                      <div class="fw-semibold mb-1">{{ $bdTitle }} <span class="small text-muted fw-normal">· {{ $bdNote }}</span></div>
                      <div class="table-responsive"><table class="table table-sm mb-2">
                          <thead><tr><th>{{ $ch === 'bank' ? 'Bank' : 'Field office' }}</th><th class="num">Staff</th>
                              <th class="num">Saved<div class="pl-sub">staff · amount</div></th>
                              <th class="num">Confirmed<div class="pl-sub">staff · amount</div></th>
                              <th class="num">Paid<div class="pl-sub">staff · amount</div></th>
                              <th class="num">Total</th></tr></thead>
                          <tbody>
                          @foreach($list as $g)
                              <tr class="pl-g" data-group="{{ $g['key'] }}" data-name="{{ $ch === 'bank' ? $g['name'] : 'MoMo · ' . $g['name'] }}">
                                  <td>{{ $g['name'] }}</td><td class="num">{{ $g['staff'] }}</td>
                                  <td class="num" style="color:#3730a3">{!! $sa($g['saved_n'], $g['saved']) !!}</td>
                                  <td class="num" style="color:#166534">{!! $sa($g['confirmed_n'], $g['confirmed']) !!}</td>
                                  <td class="num">{!! $sa($g['paid_n'], $g['paid']) !!}</td>
                                  <td class="num fw-semibold">{{ $money($g['amount']) }}</td>
                              </tr>
                          @endforeach
                          @if(count($list) > 1)
                              <tr class="table-light fw-semibold"><td>All {{ $ch === 'bank' ? 'banks' : 'MoMo' }}</td><td class="num">{{ collect($list)->sum('staff') }}</td>
                                  <td class="num">{!! $sa(collect($list)->sum('saved_n'), collect($list)->sum('saved')) !!}</td>
                                  <td class="num">{!! $sa(collect($list)->sum('confirmed_n'), collect($list)->sum('confirmed')) !!}</td>
                                  <td class="num">{!! $sa(collect($list)->sum('paid_n'), collect($list)->sum('paid')) !!}</td>
                                  <td class="num">{{ $money(collect($list)->sum('amount')) }}</td></tr>
                          @endif
                          </tbody>
                      </table></div>
                  </div>
              @endforeach
              </div>
          </div>
      </div>
      @endif

      <form method="POST" action="{{ route('pay-list.act', $run->id) }}" id="plForm" class="card">
          @csrf
          <input type="hidden" name="act" id="plAct">
          <div class="card-header d-flex flex-wrap align-items-center gap-2 py-2">
              <button type="button" class="pl-chip active" data-f="all">All {{ $everyone->count() }}</button>
              <button type="button" class="pl-chip" data-f="saved" title="Show and tick every Saved guard">Saved {{ $saved->count() }}</button>
              <button type="button" class="pl-chip" data-f="confirmed" title="Show and tick every Confirmed guard">Confirmed {{ $confirmed->count() }}</button>
              <button type="button" class="pl-chip" data-f="paid" title="Everyone this payment has paid">Paid {{ $paidRows->count() }}</button>
              <select class="form-select form-select-sm ms-md-3" style="max-width:11rem" id="plOffice"><option value="">All offices</option>@foreach($offices as $o)<option>{{ $o }}</option>@endforeach</select>
              <select class="form-select form-select-sm" style="max-width:14rem" id="plClient"><option value="">All clients</option>@foreach($clients as $c)<option>{{ $c }}</option>@endforeach</select>
              <span class="pl-chip active d-none" id="plGroupChip" title="Show everyone again"></span>
              <input type="search" class="form-control form-control-sm ms-auto" style="max-width:14rem" id="plSearch" placeholder="Search name or ID">
              @if(Auth::user()?->canDo('payroll.print') && $everyone->isNotEmpty())
                  <a class="btn btn-sm btn-outline-success" id="plExcel" href="{{ route('pay-list.export', $run->id) }}" title="Download this list as Excel, as filtered"><i class="bx bx-spreadsheet"></i> Excel</a>
              @endif
          </div>
          <div class="px-3" data-kept-ticks></div>
          <div class="table-responsive">
              <table class="table table-sm table-hover mb-0 w-100" id="plTable">
                  <thead><tr>
                      <th style="width:2rem"><input type="checkbox" class="form-check-input" id="plAll" title="Tick all matching, on every page"></th>
                      <th>Guard</th><th>Office</th><th>Client</th><th>Bank / MoMo</th><th>Shift</th><th class="pl-num">Net</th><th>Status</th><th>By</th>
                  </tr></thead>
                  {{-- Rows come from the server a page at a time (PayListController@data): ticks are kept across pages and searches. --}}
                  <tbody></tbody>
              </table>
          </div>

          @if($rows->isNotEmpty() && $open)
              <div class="pl-bar d-flex flex-wrap align-items-center gap-2">
                  <span class="small"><strong id="plN">0</strong> ticked · GH₵ <strong id="plSum">0.00</strong></span>
                  <input type="text" name="reason" id="plReason" class="form-control form-control-sm" style="max-width:360px;display:none" placeholder="Reason to approve beyond the funds" value="{{ old('reason') }}">
                  <button type="button" class="btn btn-sm btn-outline-danger ms-auto" id="plRemove" disabled>Remove from list</button>
                  @if($canDecide)
                      <button type="button" class="btn btn-sm btn-secondary" id="plGo" disabled>Tick Saved or Confirmed guards</button>
                  @else
                      <span class="small text-muted">A Finance Manager or Director confirms and approves.</span>
                  @endif
              </div>
          @elseif($rows->isNotEmpty())
              <div class="pl-bar d-flex flex-wrap align-items-center gap-2">
                  <span class="small"><strong id="plN">0</strong> ticked · GH₵ <strong id="plSum">0.00</strong></span>
                  @if($canDecide)
                      <input type="text" name="reason" id="plReason" class="form-control form-control-sm" style="max-width:360px;display:none" maxlength="255" placeholder="Reason to move beyond the funds" value="{{ old('reason') }}">
                  @endif
                  <button type="button" class="btn btn-sm btn-outline-danger ms-auto" id="plRemove" disabled>Remove from list</button>
                  <button type="button" class="btn btn-sm btn-primary" id="plMove" disabled>Move to the open payment</button>
              </div>
          @endif
      </form>

      @if($removed->isNotEmpty() && $open)
          <form method="POST" action="{{ route('pay-list.act', $run->id) }}" class="small text-muted mt-2">
              @csrf <input type="hidden" name="act" value="add_back">
              Removed today ({{ $removed->count() }}):
              @foreach($removed as $x)
                  <label class="me-2"><input type="checkbox" name="ids[]" value="{{ $x->salary_id }}" checked> {{ $x->name }} ({{ $money($x->net_salary) }})</label>
              @endforeach
              <button class="btn btn-sm btn-link p-0">Add back</button>
          </form>
      @endif
  </div>
  @endsection

  @section('scripts')
  <script src="{{ asset('libs/jquery/3.7.1/jquery.js') }}"></script>
  <script src="{{ asset('libs/datatables/2.3.5/js/dataTables.js') }}"></script>
  <script>
  var plFilter = { status: '', office: '', client: '', group: '' };
  var plTickAfterLoad = false;
  var plTable = new DataTable('#plTable', {
      serverSide: true,
      processing: true,
      ajax: { url: @json(route('pay-list.data', $run->id)), type: 'GET', data: function (d) { return $.extend(d, plFilter); } },
      order: [],                       // as the list comes: Saved, Confirmed, then Paid; each by office, then name
      pageLength: 50,
      lengthMenu: [[25, 50, 100, 250, -1], [25, 50, 100, 250, 'All']],
      searchDelay: 300,
      columnDefs: [{ targets: [0, 2, 3, 4, 5, 7], orderable: false }, { targets: 0, searchable: false }, { targets: 6, className: 'pl-num' }],
      layout: { topStart: 'pageLength', topEnd: null, bottomStart: 'info', bottomEnd: 'paging' },
      language: { processing: 'Loading…', emptyTable: 'Nobody here. Tick guards on Salary payments (Choose guards to pay) and press Save to pay list.' },
      createdRow: function (tr) { if (tr.querySelector('.pl-flag-mark')) { tr.classList.add('pl-flag'); } }
  });
  </script>
  @include('salaries._kept_ticks', ['table' => '#plTable', 'form' => '#plForm', 'box' => '.pl-pick', 'name' => 'ids[]', 'allId' => 'plAll'])
  <script>
  (function () {
      var form = document.getElementById('plForm');
      if (!form) { return; }
      var T = window.SalaryTicks;
      var go = document.getElementById('plGo'), rem = document.getElementById('plRemove'), reason = document.getElementById('plReason');
      var left = {{ $isFunded ? round($left, 2) : 0 }}, funded = {{ $isFunded ? 'true' : 'false' }};
      var fmt = function (n) { return n.toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };

      // Closed payment: move the ticked guards to the open payment of their channel.
      var mv = document.getElementById('plMove');
      var room = @json(collect($targets)->map(fn ($t) => $t['run'] ? $t['free'] : null));   // free per channel, null = not funded
      function updateMove(picked, sum) {
          var need = {}, ready = false, over = 0;
          picked.forEach(function (r) { need[r.channel] = (need[r.channel] || 0) + parseFloat(r.net || 0); });
          Object.keys(need).forEach(function (c) {
              if (room[c] === null || room[c] === undefined) { return; }
              ready = true;
              over += Math.max(0, need[c] - room[c]);
          });
          over = over > 0.004 ? over : 0;
          mv.disabled = !ready;
          mv.textContent = !picked.length ? 'Move to the open payment' : (ready ? 'Move ' + picked.length + ' · GH₵ ' + fmt(sum) + ' to the open payment' : 'Fund a new payment first');
          mv.title = over ? 'Over the free funds by ' + fmt(over) : '';
          mv.classList.toggle('btn-danger', over > 0);
          mv.classList.toggle('btn-primary', !over);
          if (reason) { reason.style.display = over ? '' : 'none'; }
      }

      // Excel downloads what is on screen: the same filters and search.
      function excel() {
          var a = document.getElementById('plExcel');
          if (!a) { return; }
          var qs = new URLSearchParams();
          Object.keys(plFilter).forEach(function (k) { if (plFilter[k]) { qs.set(k, plFilter[k]); } });
          if (plTable.search()) { qs.set('q', plTable.search()); }
          a.href = a.href.split('?')[0] + (qs.toString() ? '?' + qs.toString() : '');
      }
      function reload() { excel(); plTable.ajax.reload(); }
      // Saved / Confirmed chips: show them, and tick all of them (every page): one click to select all.
      plTable.on('xhr.dt', function () {
          if (plTickAfterLoad) { plTickAfterLoad = false; setTimeout(function () { T.set(T.all()); }, 0); }
      });

      // The one button: Confirm when only Saved are ticked, Approve when only Confirmed.
      function update() {
          var picked = T.list();
          var sum = picked.reduce(function (t, r) { return t + parseFloat(r.net || 0); }, 0);
          var kinds = picked.map(function (r) { return r.status; }).filter(function (v, i, a) { return a.indexOf(v) === i; });
          document.getElementById('plN') && (document.getElementById('plN').textContent = picked.length);
          document.getElementById('plSum') && (document.getElementById('plSum').textContent = fmt(sum));
          if (rem) { rem.disabled = !picked.length; }
          if (mv) { updateMove(picked, sum); }
          if (!go) { return; }
          go.className = 'btn btn-sm';
          if (!picked.length) { go.disabled = true; go.textContent = 'Tick Saved or Confirmed guards'; go.classList.add('btn-secondary'); go.dataset.act = ''; }
          else if (kinds.length > 1) { go.disabled = true; go.textContent = 'Tick only Saved, or only Confirmed'; go.classList.add('btn-secondary'); go.dataset.act = ''; }
          else if (kinds[0] === 'saved') { go.disabled = false; go.textContent = 'Confirm ' + picked.length + ' · GH₵ ' + fmt(sum); go.classList.add('btn-primary'); go.dataset.act = 'confirm'; }
          else { go.disabled = false; go.textContent = 'Approve ' + picked.length + ' · GH₵ ' + fmt(sum); go.classList.add('btn-success'); go.dataset.act = 'approve'; }
          var over = go.dataset.act === 'approve' && (!funded || sum - left > 0.004);
          if (reason) { reason.style.display = over ? '' : 'none'; }
          if (over) { go.classList.replace('btn-success', 'btn-danger'); go.title = funded ? 'Over the funds left by ' + fmt(sum - left) : 'Not funded'; } else { go.title = ''; }
      }
      document.addEventListener('salaryticks:change', update);

      form.querySelectorAll('.pl-chip[data-f]').forEach(function (chip) {
          chip.addEventListener('click', function () {
              plFilter.status = chip.dataset.f === 'all' ? '' : chip.dataset.f;
              form.querySelectorAll('.pl-chip[data-f]').forEach(function (c) { c.classList.toggle('active', c === chip); });
              plTickAfterLoad = chip.dataset.f === 'saved' || chip.dataset.f === 'confirmed';   // paid ones are only to read
              reload();
          });
      });
      document.getElementById('plOffice').addEventListener('change', function () { plFilter.office = this.value; reload(); });
      document.getElementById('plClient').addEventListener('change', function () { plFilter.client = this.value; reload(); });
      document.getElementById('plSearch').addEventListener('input', function () { plTable.search(this.value).draw(); excel(); });

      // A bank or an office in the summary above: list only its staff.
      var groupChip = document.getElementById('plGroupChip');
      function setGroup(key, name) {
          plFilter.group = key || '';
          document.querySelectorAll('tr.pl-g').forEach(function (tr) { tr.classList.toggle('active', tr.dataset.group === plFilter.group); });
          groupChip.classList.toggle('d-none', !plFilter.group);
          groupChip.textContent = plFilter.group ? name + ' ×' : '';
          reload();
          if (plFilter.group) { form.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
      }
      document.querySelectorAll('tr.pl-g').forEach(function (tr) {
          tr.addEventListener('click', function () { setGroup(plFilter.group === tr.dataset.group ? '' : tr.dataset.group, tr.dataset.name); });
      });
      groupChip.addEventListener('click', function () { setGroup(''); });

      function submit(act, question) {
          if (!confirm(question)) { return; }
          document.getElementById('plAct').value = act;
          // Every ticked guard, whatever page he is on (the boxes on screen send nothing themselves).
          form.querySelectorAll('input.kept-tick').forEach(function (i) { i.remove(); });
          // One field for all of them: PHP drops form fields after the 1,000th (ServerTable::ids).
          var i = document.createElement('input'); i.type = 'hidden'; i.name = 'ids[]'; i.className = 'kept-tick';
          i.value = T.list().map(function (r) { return r.id; }).join(','); form.appendChild(i);
          try { sessionStorage.removeItem('salary-ticks:' + location.pathname); } catch (e) {}
          form.submit();
      }
      if (go) {
          go.addEventListener('click', function () {
              if (go.dataset.act === 'approve' && reason && reason.style.display !== 'none' && reason.value.trim().length < 5) { reason.focus(); return; }
              submit(go.dataset.act, go.textContent + '?' + (go.dataset.act === 'approve' ? ' They are paid and recorded in this payment.' : ''));
          });
      }
      if (mv) {
          mv.addEventListener('click', function () {
              if (reason && reason.style.display !== 'none' && reason.value.trim().length < 5) { reason.focus(); return; }
              submit('move', mv.textContent + '? They arrive as Saved and are confirmed again there.');
          });
      }
      if (rem) { rem.addEventListener('click', function () { submit('remove', 'Take ' + T.list().length + ' guard(s) off the pay list? They go back to pending.'); }); }
      update();
  })();
  </script>
  @endsection
</x-hr-dashboard>

<x-hr-dashboard>

  @section('css')
  <style>
      .sb-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
      .sb-big { font-size: 1.6rem; font-weight: 700; color: #111827; font-variant-numeric: tabular-nums; }
      .sb-card { border-top: 4px solid #6366f1; height: 100%; }
      .sb-card.sb-momo { border-top-color: #f59e0b; }
      .sb-line { display: flex; justify-content: space-between; gap: 1rem; padding: .3rem 0; border-top: 1px dashed #e5e7eb; }
      #sbGuards td { vertical-align: middle; }
      #sbGuards th { white-space: nowrap; }
      .sb-status { border-radius: 999px; padding: .05rem .5rem; font-size: .7rem; font-weight: 600; background: #fef3c7; color: #92400e; }
      #sbGuards .sb-no { width: 2.5rem; color: #6b7280; font-variant-numeric: tabular-nums; }
      /* A bank or an office: click to list only its staff (as on the pay list) */
      tr.sb-g { cursor: pointer; }
      tr.sb-g:hover td, tr.sb-g:focus-visible td { background: #f5f7ff; }
      tr.sb-g.active td { background: #e0e7ff; }
      .sb-chip { border: 1px solid #111827; border-radius: 999px; padding: .2rem .75rem; background: #111827; color: #fff; font-size: .85rem; }
      .sb-sort { border: 0; background: none; padding: 0; font: inherit; color: inherit; text-transform: inherit; letter-spacing: inherit; }
      .sb-sort::after { content: '↕'; opacity: .35; margin-left: .3rem; }
      th[aria-sort="ascending"] .sb-sort::after { content: '↑'; opacity: 1; }
      th[aria-sort="descending"] .sb-sort::after { content: '↓'; opacity: 1; }
      @media print { #layout-menu, .layout-navbar, .no-print, footer { display: none !important; } .layout-page { padding: 0 !important; } }
  </style>
  @endsection

  @section('side_nav')
    @include('partials.payroll_side_nav')
  @endsection

  @section('content')
  @php
      $money = fn ($v) => number_format((float) $v, 2);
      $ym = $month->format('Y-m');
      $total = $plans['bank']['amount'] + $plans['momo']['amount'];
  @endphp
  <div class="container-xxl flex-grow-1 container-p-y">
      @include('salaries._month_nav', ['navMonth' => $month, 'navActive' => 'budget'])

      <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">
          <div>
              <h4 class="mb-1">Salary budget · {{ $month->format('F Y') }}</h4>
              <div class="text-muted small">Guards chosen for the next payment and how much to fund. Nothing here is reserved or paid.</div>
          </div>
          <form method="get" class="d-flex gap-2 align-items-end no-print">
              <div><label class="form-label small mb-0" for="sbMonth">Payroll month</label>
                  <input type="month" id="sbMonth" name="month" class="form-control form-control-sm" value="{{ $ym }}" onchange="this.form.submit()"></div>
              @if($canExcel)@include('salaries._excel_button', ['href' => route('salary-budget.export', ['month' => $ym])])@endif
          </form>
      </div>

      @include('flash-messages')
      @if($errors->any())<div class="alert alert-danger">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

      <div class="card mb-3"><div class="card-body py-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
          <div><div class="small text-muted">Total budget</div><div class="sb-big">GH₵ {{ $money($total) }}</div></div>
          <div class="small text-muted">{{ $salaries->count() }} {{ $salaries->count() === 1 ? 'guard' : 'guards' }}</div>
      </div></div>

      <div class="row g-3 mb-3">
          @foreach(\App\Support\SalaryFunding::CHANNELS as $ck => $label)
              @php $p = $plans[$ck]; @endphp
              <div class="col-lg-6"><div class="card sb-card sb-{{ $ck }}"><div class="card-body">
                  <div class="d-flex justify-content-between align-items-baseline">
                      <h5 class="mb-0">{{ $label }}</h5><span class="small text-muted">{{ $p['n'] }} {{ $p['n'] === 1 ? 'guard' : 'guards' }}</span>
                  </div>
                  <div class="sb-big mb-2">GH₵ {{ $money($p['amount']) }}</div>
                  @if($p['funded'])
                      <div class="sb-line small"><span>Free in {{ \App\Support\PaymentRuns::label($p['run']) }}</span><span>{{ $money($p['free']) }}</span></div>
                  @endif
                  <div class="sb-line"><strong>Still to fund</strong><strong class="{{ $p['to_fund'] > 0 ? 'text-danger' : 'text-success' }}">{{ $money($p['to_fund']) }}</strong></div>

                  @if($groups[$ck]->isNotEmpty())
                  <div class="small text-muted mt-2 no-print">Click {{ $ck === 'bank' ? 'a bank' : 'an office' }} to list only its staff below; click it again for everyone.</div>
                  <div class="table-responsive"><table class="table table-sm mt-1 mb-2">
                      <thead><tr><th>{{ $ck === 'bank' ? 'Bank' : 'Field office' }}</th><th class="sb-num">Staff</th><th class="sb-num">Budget</th>
                          @if($ck === 'bank')<th class="sb-num">Free in account</th>@endif</tr></thead>
                      <tbody>
                      @foreach($groups[$ck] as $g)
                          <tr class="sb-g" data-group="{{ $g->key }}" data-name="{{ $ck === 'bank' ? $g->name : 'MoMo · ' . $g->name }}" tabindex="0" role="button" aria-pressed="false"><td>{{ $g->name }}@if(! $g->own)<div class="small text-warning">not one of our accounts: choose the bank that pays them when funding</div>@endif</td>
                              <td class="sb-num">{{ $g->staff }}</td><td class="sb-num fw-semibold">{{ $money($g->amount) }}</td>
                              @if($ck === 'bank')<td class="sb-num">{{ $g->free === null ? '–' : $money($g->free) }}@if($g->short > 0)<div class="small text-danger">short by {{ $money($g->short) }}</div>@endif</td>@endif</tr>
                      @endforeach
                      </tbody>
                  </table></div>
                  @endif
                  @if($ck === 'momo')
                      @foreach($wallets as $w)<div class="small text-muted">{{ $w->name }} has GH₵ {{ $money($w->free) }} free.</div>@endforeach
                  @endif

                  @if($p['n'])
                  <div class="d-flex flex-wrap gap-2 mt-3 no-print">
                      @if($p['to_fund'] > 0 && $canFund)
                          <a href="{{ route('salary-funding.create', ['month' => $ym, 'channel' => $ck, 'budget' => 1]) }}" class="btn btn-sm btn-primary"><i class="bx bx-wallet"></i> Fund {{ $label }} · GH₵ {{ $money($p['to_fund']) }}</a>
                      @endif
                      @if($p['funded'] && $canSave && ($p['to_fund'] <= 0 || $canDecide))
                          <form method="POST" action="{{ route('salary-budget.act') }}" class="d-flex flex-wrap gap-2">
                              @csrf <input type="hidden" name="act" value="pay_list"><input type="hidden" name="month" value="{{ $ym }}"><input type="hidden" name="channel" value="{{ $ck }}">
                              @if($p['to_fund'] > 0)<input type="text" name="reason" class="form-control form-control-sm" style="max-width:16rem" maxlength="255" minlength="5" required placeholder="Reason to go beyond the funds" value="{{ old('channel') === $ck ? old('reason') : '' }}">@endif
                              <button class="btn btn-sm {{ $p['to_fund'] > 0 ? 'btn-outline-danger' : 'btn-success' }}"><i class="bx bx-list-plus"></i> Move {{ $p['n'] }} to the pay list</button>
                          </form>
                      @endif
                  </div>
                  @endif
              </div></div></div>
          @endforeach
      </div>

      <form method="POST" action="{{ route('salary-budget.act') }}" class="card" id="sbForm">
          @csrf <input type="hidden" name="act" value="remove"><input type="hidden" name="month" value="{{ $ym }}">
          <div class="card-header py-2 d-flex flex-wrap align-items-center gap-2">
              <strong>Guards in the budget</strong>
              @if($salaries->isNotEmpty())
                  <button type="button" class="sb-chip d-none" id="sbChip" title="Show everyone again"></button>
                  <input type="search" id="sbSearch" class="form-control form-control-sm ms-auto no-print" style="max-width:15rem" placeholder="Search name, ID, role, client, bank">
                  @if($canExcel)<span class="no-print">@include('salaries._excel_button', ['href' => route('salary-budget.export', ['month' => $ym])])</span>@endif
                  @if($canSave)<button class="btn btn-sm btn-outline-danger no-print" id="sbRemove" disabled>Take off the budget</button>@endif
              @endif
          </div>
          <div class="table-responsive">
              <table class="table table-sm mb-0" id="sbGuards">
                  <thead><tr>@if($canSave)<th class="no-print" style="width:2rem"><input type="checkbox" class="form-check-input" id="sbAll" title="Tick everyone shown"></th>@endif
                      <th class="sb-no">#</th>
                      {{-- The same columns as the staff lists of Salary payments (Total salaries, Paid, Outstanding). --}}
                      @foreach(['ID', 'Name', 'Role', 'Status', 'Client', 'Category', 'Shift', 'Worked', 'Office', 'Bank / MoMo', 'Total salaries', 'Paid', 'Outstanding'] as $h)
                          <th @class(['sb-num' => $loop->iteration > 10]) @if($h !== 'Worked') data-col="{{ $loop->iteration }}" @endif>@if($h === 'Worked'){{ $h }}@else<button type="button" class="sb-sort">{{ $h }}</button>@endif</th>
                      @endforeach</tr></thead>
                  <tbody>
                  @forelse($salaries as $s)
                      @php $x = $info[$s->id]; @endphp
                      <tr data-group="{{ $x['group'] }}" data-base="{{ (float) $s->net_salary }}" data-paid="{{ $s->paidByOthers() }}" data-net="{{ $s->toPay() }}" data-search="{{ $x['search'] }}">
                          @if($canSave)<td class="no-print"><input type="checkbox" class="form-check-input sb-pick" name="ids[]" value="{{ $s->id }}"></td>@endif
                          <td class="sb-no">{{ $loop->iteration }}</td>
                          <td class="text-nowrap" data-sort="{{ (int) $s->employee_id }}">{{ employee_no($s->employee_id) }}</td>
                          <td data-sort="{{ $s->employee?->name }}"><a href="{{ url('salaries', $s->id) }}" target="_blank" rel="noopener" title="Open his salary">{{ $s->employee?->name ?? 'Unknown' }}</a>@if($canEdit) <a href="{{ url('salaries/' . $s->id . '/edit') }}" target="_blank" rel="noopener" class="text-muted no-print" title="Edit his salary" aria-label="Edit his salary"><i class="bx bx-edit-alt"></i></a>@endif
                              @if($s->pay_priority)<div>{!! \App\Support\PayPriority::badge($s->pay_priority, $s->pay_priority_reason) !!}</div>@endif</td>
                          <td>{{ $x['role'] ?: '–' }}</td>
                          <td><span class="sb-status">In budget</span>@if($s->net_salary === null)<div class="small text-danger">net pay not worked out</div>@endif</td>
                          <td data-sort="{{ $x['client'] }}">{{ $x['client'] ?: '–' }}<div class="text-nowrap" data-invoice="{{ $s->client_id }}"></div></td>
                          <td class="text-nowrap">{{ $x['category'] ?: '–' }}</td>
                          <td>{!! $x['badge'] !!}</td>
                          <td data-worked="{{ $s->id }}"></td>
                          <td>{{ $s->field?->name ?: 'No field office' }}</td>
                          <td>{{ $x['paid_by'] }}</td>
                          <td class="sb-num" data-sort="{{ (float) $s->net_salary }}">{{ $money($s->net_salary) }}</td>
                          <td class="sb-num" data-sort="{{ $s->paidByOthers() }}">{{ $money($s->paidByOthers()) }}</td>
                          <td class="sb-num fw-semibold" data-sort="{{ $s->toPay() }}">{{ $money($s->toPay()) }}{!! \App\Support\SalaryBalance::note($s) !!}</td>
                      </tr>
                  @empty
                      <tr><td colspan="15" class="text-center text-muted py-4">No guard in the {{ $month->format('F Y') }} budget. Open <a href="{{ route('salaries.salariesMonth', ['month' => $ym]) }}">the month's salaries</a>, go to a bank, an office's MoMo staff or a client, tick guards and press <strong>Save to budget</strong>.</td></tr>
                  @endforelse
                  </tbody>
                  @if($salaries->isNotEmpty())
                  <tfoot><tr class="fw-bold table-light">@if($canSave)<td class="no-print"></td>@endif<td colspan="11" id="sbCount">{{ $salaries->count() }} {{ $salaries->count() === 1 ? 'guard' : 'guards' }}</td><td class="sb-num" id="sbBase"></td><td class="sb-num" id="sbPaid"></td><td class="sb-num" id="sbShown">{{ $money($total) }}</td></tr></tfoot>
                  @endif
              </table>
          </div>
      </form>
  </div>
  @endsection

  @section('scripts')
  @include('salaries._shift_detail_modal')
  <script>
  (function () {
      var body = document.querySelector('#sbGuards tbody');
      var rows = Array.prototype.slice.call(body.querySelectorAll('tr[data-group]'));
      var search = document.getElementById('sbSearch'), all = document.getElementById('sbAll'), btn = document.getElementById('sbRemove'), chip = document.getElementById('sbChip');
      if (!rows.length) { return; }
      var group = '', name = '', month = @json($ym);
      var visible = function () { return rows.filter(function (r) { return !r.hidden; }); };
      var box = function (r) { return r.querySelector('.sb-pick'); };

      function sync() {
          var picked = rows.filter(function (r) { return box(r) && box(r).checked; });
          var away = picked.filter(function (r) { return r.hidden; }).length, s = visible();
          if (btn) {
              btn.disabled = !picked.length;
              // Ticks are kept while another bank or office is shown: say so before they are taken off.
              btn.textContent = picked.length ? 'Take ' + picked.length + ' off the budget' + (away ? ' (' + away + ' not shown)' : '') : 'Take off the budget';
          }
          if (all) {
              var on = s.filter(function (r) { return box(r).checked; }).length;
              all.checked = s.length > 0 && on === s.length; all.indeterminate = on > 0 && on < s.length;
          }
      }
      function show() {
          var q = search.value.trim().toLowerCase(), n = 0;
          rows.forEach(function (r) {
              r.hidden = !((!group || r.dataset.group === group) && r.dataset.search.indexOf(q) >= 0);
              if (!r.hidden) { r.querySelector('.sb-no').textContent = ++n; }   // 1, 2, 3 of what is listed
          });
          if (window.ExcelButtons) { ExcelButtons.set({ month: month, group: group, q: search.value.trim() }, group); }
          var s = visible(), amount = function (k) {
              return s.reduce(function (t, r) { return t + Number(r.dataset[k]); }, 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
          };
          document.getElementById('sbCount').textContent = s.length + (s.length === 1 ? ' guard' : ' guards');
          document.getElementById('sbBase').textContent = amount('base');
          document.getElementById('sbPaid').textContent = amount('paid');
          document.getElementById('sbShown').textContent = amount('net');
          sync();
      }

      // A bank or an office in the cards above: list only its staff.
      function setGroup(key, label) {
          group = key; name = label;
          document.querySelectorAll('tr.sb-g').forEach(function (tr) {
              var on = tr.dataset.group === group;
              tr.classList.toggle('active', on); tr.setAttribute('aria-pressed', on);
          });
          chip.classList.toggle('d-none', !group);
          chip.textContent = group ? name + ' ×' : '';
          show();
          if (group) { document.getElementById('sbForm').scrollIntoView({ behavior: 'smooth', block: 'start' }); }
      }
      document.querySelectorAll('tr.sb-g').forEach(function (tr) {
          var pick = function () { setGroup(group === tr.dataset.group ? '' : tr.dataset.group, tr.dataset.name); };
          tr.addEventListener('click', pick);
          tr.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pick(); } });
      });
      chip.addEventListener('click', function () { setGroup('', ''); });

      // Column headings sort the list: once A to Z, again Z to A.
      document.querySelectorAll('#sbGuards th[data-col]').forEach(function (th) {
          th.querySelector('button').addEventListener('click', function () {
              var col = Number(th.dataset.col), num = col === 1 || col > 10, down = th.getAttribute('aria-sort') === 'ascending' ? -1 : 1;
              var skip = all ? 1 : 0;   // the tick column
              var val = function (r) {
                  var c = r.cells[col + skip], v = c.dataset.sort === undefined ? c.textContent.trim() : c.dataset.sort;
                  return num ? Number(v) : v;
              };
              document.querySelectorAll('#sbGuards th[data-col]').forEach(function (x) { x.removeAttribute('aria-sort'); });
              th.setAttribute('aria-sort', down === 1 ? 'ascending' : 'descending');
              rows.map(function (r, i) { return [val(r), i, r]; }).sort(function (a, b) {
                  var d = num ? a[0] - b[0] : a[0].localeCompare(b[0], undefined, { numeric: true, sensitivity: 'base' });
                  return d * down || a[1] - b[1];
              }).forEach(function (x, i) { rows[i] = x[2]; body.appendChild(x[2]); });
              show();   // numbered again in the new order
          });
      });

      search.addEventListener('input', show);
      search.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); } });
      if (all) { all.addEventListener('change', function () { visible().forEach(function (r) { box(r).checked = all.checked; }); sync(); }); }
      document.addEventListener('change', function (e) { if (e.target.matches('.sb-pick')) { sync(); } });

      // Loaded after the page, as in the Salary payments lists: has the client paid its invoice, and what each guard worked.
      function details(q) {
          return fetch(@json(route('salary-payments.people.details')) + '?month=' + month + '&' + q, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
              .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); });
      }
      details('clients=1').then(function (d) {
          body.querySelectorAll('[data-invoice]').forEach(function (c) { var i = (d.invoices || {})[c.dataset.invoice]; c.innerHTML = i ? i.html : ''; });
      }).catch(function () {});
      var cells = Array.prototype.slice.call(body.querySelectorAll('[data-worked]'));
      (function next() {
          var part = cells.splice(0, 100);   // the server answers for 100 guards at a time
          if (!part.length) { return; }
          details('ids=' + part.map(function (c) { return c.dataset.worked; }).join(',')).then(function (d) {
              part.forEach(function (c) { c.innerHTML = d.worked[c.dataset.worked] || ''; });
          }).catch(function () {}).then(next);
      })();
      show();   // the browser may have kept a search or ticks from before
  })();
  </script>
  @endsection
</x-hr-dashboard>

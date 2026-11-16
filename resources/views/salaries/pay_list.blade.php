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
      #plTable td { vertical-align: middle; font-size: .875rem; }
      #plTable tr.pl-flag td { background: #fff7ed; }
      .pl-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
      .pl-bar { position: sticky; bottom: 0; background: #fff; border-top: 1px solid #e5e7eb; padding: .75rem 1rem; z-index: 5; }
  </style>
  @endsection

  @section('side_nav')
    @include('partials.payroll_side_nav')
  @endsection

  @section('content')
  @php
      $money = fn ($v) => number_format((float) $v, 2);
      $saved = $rows->where('status', 'saved');
      $confirmed = $rows->where('status', 'confirmed');
      $offices = $rows->map(fn ($r) => $r->salary?->field?->name)->filter()->unique()->sort()->values();
      $clients = $rows->map(fn ($r) => $r->salary?->client?->business_name ?: $r->salary?->client?->name)->filter()->unique()->sort()->values();
      $shiftInfo = \App\Support\SalaryShifts::forSalaries($rows->pluck('salary')->filter());
      $open = $run->status === 'open';
  @endphp
  <div class="container-xxl flex-grow-1 container-p-y">
      <a href="{{ route('salary-payments.index', ['month' => \App\Support\PaymentRuns::month($run->salary_month)->format('Y-m')]) }}" class="small"><i class="bx bx-arrow-back"></i> Salary payments</a>
      <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mt-1 mb-3">
          <h4 class="mb-0">Pay list · {{ $label }} @if(! $open)<span class="badge bg-secondary">Closed</span>@endif</h4>
          <span class="small text-muted">Save on the Bank / MoMo pages → Confirm → Approve (Finance Manager or Director).</span>
      </div>

      @include('flash-messages')
      @if($errors->any())<div class="alert alert-danger">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

      <div class="row g-2 mb-3">
          <div class="col-6 col-md-2"><div class="pl-metric"><div class="k">Funded</div><div class="v">{{ $isFunded ? $money($funded) : '—' }}</div></div></div>
          <div class="col-6 col-md-2"><div class="pl-metric"><div class="k">Approved (paid)</div><div class="v">{{ $money($paid) }}</div></div></div>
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

      <form method="POST" action="{{ route('pay-list.act', $run->id) }}" id="plForm" class="card">
          @csrf
          <input type="hidden" name="act" id="plAct">
          <div class="card-header d-flex flex-wrap align-items-center gap-2 py-2">
              <button type="button" class="pl-chip active" data-f="all">All {{ $rows->count() }}</button>
              <button type="button" class="pl-chip" data-f="saved" title="Show and tick every Saved guard">Saved {{ $saved->count() }}</button>
              <button type="button" class="pl-chip" data-f="confirmed" title="Show and tick every Confirmed guard">Confirmed {{ $confirmed->count() }}</button>
              <select class="form-select form-select-sm ms-md-3" style="max-width:11rem" id="plOffice"><option value="">All offices</option>@foreach($offices as $o)<option>{{ $o }}</option>@endforeach</select>
              <select class="form-select form-select-sm" style="max-width:14rem" id="plClient"><option value="">All clients</option>@foreach($clients as $c)<option>{{ $c }}</option>@endforeach</select>
              <input type="search" class="form-control form-control-sm ms-auto" style="max-width:14rem" id="plSearch" placeholder="Search name or ID">
          </div>
          <div class="table-responsive">
              <table class="table table-sm table-hover mb-0" id="plTable">
                  <thead><tr>
                      <th style="width:2rem"><input type="checkbox" class="form-check-input" id="plAll" title="Tick all shown"></th>
                      <th>Guard</th><th>Office</th><th>Client</th><th>Shift</th><th class="pl-num">Net</th><th>Status</th><th>By</th>
                  </tr></thead>
                  <tbody>
                  @forelse($rows as $r)
                      @php $s = $r->salary; $si = $shiftInfo[$r->id] ?? null; $client = $s?->client?->business_name ?: $s?->client?->name; @endphp
                      <tr class="{{ $r->changed !== null ? 'pl-flag' : '' }}" data-status="{{ $r->status }}" data-net="{{ $r->net }}"
                          data-office="{{ $s?->field?->name }}" data-client="{{ $client }}" data-text="{{ strtolower(($s?->employee?->name ?? '') . ' ' . $s?->employee_id . ' ' . $s?->id) }}">
                          <td><input type="checkbox" class="form-check-input pl-pick" name="ids[]" value="{{ $r->id }}"></td>
                          <td><strong>{{ $s?->employee?->name }}</strong> <span class="text-muted small">FWSS {{ $s?->employee_id }}</span>
                              @if($r->changed !== null)<div class="small text-warning-emphasis"><i class="bx bx-error"></i> Changed {{ $money($r->changed) }} → {{ $money($r->net) }}: confirm again</div>@endif
                              @if($r->not_pending)<div class="small text-danger">Now {{ $r->not_pending }}: will be skipped</div>@endif
                          </td>
                          <td>{{ $s?->field?->name }}</td>
                          <td>{{ $client }}</td>
                          <td>{!! \App\Support\SalaryShifts::badge($si['shift'] ?? null, $si['snapshot'] ?? true, $si['now'] ?? null) !!}</td>
                          <td class="pl-num fw-semibold">{{ $money($r->net) }}</td>
                          <td><span class="pl-st {{ $r->status }}">{{ ucfirst($r->status) }}</span></td>
                          <td class="small text-muted">{{ $r->by }}<br>{{ $r->at ? \Carbon\Carbon::parse($r->at)->format('d M H:i') : '' }}</td>
                      </tr>
                  @empty
                      <tr><td colspan="8" class="text-center text-muted py-4">Nothing on the pay list. Tick guards on the Bank / MoMo / Client salary pages and press <strong>Save to pay list</strong>.</td></tr>
                  @endforelse
                  </tbody>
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
  <script>
  (function () {
      var form = document.getElementById('plForm');
      if (!form) { return; }
      var rows = Array.prototype.slice.call(form.querySelectorAll('#plTable tbody tr[data-status]'));
      var go = document.getElementById('plGo'), rem = document.getElementById('plRemove'), reason = document.getElementById('plReason');
      var left = {{ $isFunded ? round($left, 2) : 0 }}, funded = {{ $isFunded ? 'true' : 'false' }};
      var fmt = function (n) { return n.toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
      var filter = 'all';

      function visible(tr) { return tr.style.display !== 'none'; }
      function apply() {
          var office = document.getElementById('plOffice').value, client = document.getElementById('plClient').value;
          var q = document.getElementById('plSearch').value.trim().toLowerCase();
          rows.forEach(function (tr) {
              var show = (filter === 'all' || tr.dataset.status === filter) && (!office || tr.dataset.office === office)
                  && (!client || tr.dataset.client === client) && (!q || tr.dataset.text.indexOf(q) !== -1);
              tr.style.display = show ? '' : 'none';
              if (!show) { tr.querySelector('.pl-pick').checked = false; }
          });
          update();
      }
      // The one button: Confirm when only Saved are ticked, Approve when only Confirmed.
      function update() {
          var picked = rows.filter(function (tr) { return tr.querySelector('.pl-pick').checked; });
          var sum = picked.reduce(function (t, tr) { return t + parseFloat(tr.dataset.net); }, 0);
          var kinds = picked.map(function (tr) { return tr.dataset.status; }).filter(function (v, i, a) { return a.indexOf(v) === i; });
          document.getElementById('plN').textContent = picked.length;
          document.getElementById('plSum').textContent = fmt(sum);
          if (rem) { rem.disabled = !picked.length; }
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
      form.querySelectorAll('.pl-chip').forEach(function (chip) {
          chip.addEventListener('click', function () {
              filter = chip.dataset.f;
              form.querySelectorAll('.pl-chip').forEach(function (c) { c.classList.toggle('active', c === chip); });
              apply();
              // Saved / Confirmed chips tick everything they show: one click to select all.
              if (filter !== 'all') { rows.forEach(function (tr) { if (visible(tr)) { tr.querySelector('.pl-pick').checked = true; } }); update(); }
          });
      });
      ['plOffice', 'plClient'].forEach(function (id) { document.getElementById(id).addEventListener('change', apply); });
      document.getElementById('plSearch').addEventListener('input', apply);
      document.getElementById('plAll').addEventListener('change', function (e) {
          rows.forEach(function (tr) { if (visible(tr)) { tr.querySelector('.pl-pick').checked = e.target.checked; } }); update();
      });
      form.addEventListener('change', function (e) { if (e.target.classList.contains('pl-pick')) { update(); } });
      function submit(act, question) {
          if (!confirm(question)) { return; }
          document.getElementById('plAct').value = act;
          form.submit();
      }
      if (go) {
          go.addEventListener('click', function () {
              if (go.dataset.act === 'approve' && reason && reason.style.display !== 'none' && reason.value.trim().length < 5) { reason.focus(); return; }
              submit(go.dataset.act, go.textContent + '?' + (go.dataset.act === 'approve' ? ' They are paid and recorded in this payment.' : ''));
          });
      }
      if (rem) { rem.addEventListener('click', function () { submit('remove', 'Take ' + document.getElementById('plN').textContent + ' guard(s) off the pay list? They go back to pending.'); }); }
      update();
  })();
  </script>
  @endsection
</x-hr-dashboard>

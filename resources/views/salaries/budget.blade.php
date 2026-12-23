<x-hr-dashboard>

  @section('css')
  <style>
      .sb-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
      .sb-big { font-size: 1.6rem; font-weight: 700; color: #111827; font-variant-numeric: tabular-nums; }
      .sb-card { border-top: 4px solid #6366f1; height: 100%; }
      .sb-card.sb-momo { border-top-color: #f59e0b; }
      .sb-line { display: flex; justify-content: space-between; gap: 1rem; padding: .3rem 0; border-top: 1px dashed #e5e7eb; }
      #sbGuards td { vertical-align: middle; }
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
              <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()"><i class="bx bx-printer"></i> Print</button>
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
                  <div class="table-responsive"><table class="table table-sm mt-2 mb-2">
                      <thead><tr><th>{{ $ck === 'bank' ? 'Bank' : 'Field office' }}</th><th class="sb-num">Staff</th><th class="sb-num">Budget</th>
                          @if($ck === 'bank')<th class="sb-num">Free in account</th>@endif</tr></thead>
                      <tbody>
                      @foreach($groups[$ck] as $g)
                          <tr><td>{{ $g->name }}@if(! $g->own)<div class="small text-warning">not one of our accounts: choose the bank that pays them when funding</div>@endif</td>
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
                  <input type="search" id="sbSearch" class="form-control form-control-sm ms-auto no-print" style="max-width:15rem" placeholder="Search name, ID, client, bank">
                  @if($canSave)<button class="btn btn-sm btn-outline-danger no-print" id="sbRemove" disabled>Take off the budget</button>@endif
              @endif
          </div>
          <div class="table-responsive">
              <table class="table table-sm mb-0" id="sbGuards">
                  <thead><tr>@if($canSave)<th class="no-print" style="width:2rem"><input type="checkbox" class="form-check-input" id="sbAll" title="Tick everyone shown"></th>@endif
                      <th>Guard</th><th>Client</th><th>Office</th><th>Paid by</th><th class="sb-num">To pay (GH₵)</th></tr></thead>
                  <tbody>
                  @php $banks = \App\Models\Bank::whereIn('id', $salaries->pluck('bank_id')->filter()->unique()->all() ?: [0])->pluck('name', 'id'); @endphp
                  @forelse($salaries as $s)
                      <tr>
                          @if($canSave)<td class="no-print"><input type="checkbox" class="form-check-input sb-pick" name="ids[]" value="{{ $s->id }}"></td>@endif
                          <td><strong>{{ $s->employee?->name }}</strong> <span class="small text-muted">{{ employee_no($s->employee_id) }}</span></td>
                          <td>{{ $s->client?->business_name ?: $s->client?->name }}</td>
                          <td>{{ $s->field?->name }}</td>
                          <td>{{ \App\Support\SalaryFunding::channelOf($s) === 'bank' ? ($banks[$s->bank_id] ?? 'Bank not set') : 'MoMo' }}</td>
                          <td class="sb-num fw-semibold">@if($s->net_salary === null)<span class="text-danger fw-normal">net pay not worked out</span>@else{{ $money($s->toPay()) }}{!! \App\Support\SalaryBalance::note($s) !!}@endif</td>
                      </tr>
                  @empty
                      <tr><td colspan="6" class="text-center text-muted py-4">No guard in the {{ $month->format('F Y') }} budget. Open <a href="{{ route('salaries.salariesMonth', ['month' => $ym]) }}">the month's salaries</a>, go to a bank, an office's MoMo staff or a client, tick guards and press <strong>Save to budget</strong>.</td></tr>
                  @endforelse
                  </tbody>
              </table>
          </div>
      </form>
  </div>
  @endsection

  @section('scripts')
  <script>
  (function () {
      var rows = Array.prototype.slice.call(document.querySelectorAll('#sbGuards tbody tr'));
      var search = document.getElementById('sbSearch'), all = document.getElementById('sbAll'), btn = document.getElementById('sbRemove');
      var shown = function () { return rows.filter(function (r) { return r.style.display !== 'none' && r.querySelector('.sb-pick'); }); };
      function sync() {
          var n = document.querySelectorAll('.sb-pick:checked').length, s = shown();
          if (btn) { btn.disabled = !n; btn.textContent = n ? 'Take ' + n + ' off the budget' : 'Take off the budget'; }
          if (all) { all.checked = s.length > 0 && s.every(function (r) { return r.querySelector('.sb-pick').checked; }); }
      }
      if (search) { search.addEventListener('input', function () {
          var q = search.value.trim().toLowerCase();
          rows.forEach(function (r) { r.style.display = r.textContent.toLowerCase().indexOf(q) >= 0 ? '' : 'none'; });
          sync();
      });
      search.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); } }); }
      if (all) { all.addEventListener('change', function () { shown().forEach(function (r) { r.querySelector('.sb-pick').checked = all.checked; }); sync(); }); }
      document.addEventListener('change', function (e) { if (e.target.matches('.sb-pick')) { sync(); } });
  })();
  </script>
  @endsection
</x-hr-dashboard>

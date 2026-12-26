<x-hr-dashboard>

  @section('css')
  <style>
      .sp-metric { border-radius: 10px; padding: .9rem 1rem; background: #fff; border: 1px solid #e5e7eb; height: 100%; }
      .sp-metric .label { font-size: .8rem; color: #6b7280; }
      .sp-metric .v { font-size: 1.3rem; font-weight: 700; color: #111827; line-height: 1.3; }
      .sp-card { border-radius: 12px; border: 1px solid #e5e7eb; }
      .sp-card .card-header { background: #f9fafb; border-bottom: 1px solid #e5e7eb; font-weight: 600; }
      .sp-run { border: 1px solid #e5e7eb; border-radius: 10px; padding: .7rem .85rem; min-width: 13rem; background: #fff; }
      .sp-run.open { border-color: #16a34a; box-shadow: 0 0 0 2px rgba(22,163,74,.15); }
      .sp-table td, .sp-table th { white-space: nowrap; font-size: .84rem; }
      .sp-table td.num, .sp-table th.num { text-align: right; font-variant-numeric: tabular-nums; }
      .sp-table th.paycol { background: #eef2ff; }
      .sp-table td.bal, .sp-table th.bal { color: #6b7280; }
      .sp-table tr.r-hold td:first-child { padding-left: 1.4rem; color: #b45309; }
      .sp-table tr.r-topup td:first-child { padding-left: 1.4rem; color: #1d4ed8; }
      .sp-table tr.r-main td:first-child { font-weight: 600; }
      .sp-table tfoot td { font-weight: 700; background: #f9fafb; }
      .sp-table a.cell { color: inherit; text-decoration: underline dotted; cursor: pointer; }
      .neg { color: #b91c1c; }
      .pos-owed { color: #b45309; }
      .sticky-col { position: sticky; left: 0; background: #fff; z-index: 1; }
      tfoot .sticky-col { background: #f9fafb; }
      /* the pinned first column must hide what scrolls under it */
      #spReport .sticky-col { position: sticky; left: 0; z-index: 2; background: #fff; box-shadow: 1px 0 0 #e5e7eb; }
      #spReport thead .sticky-col { z-index: 3; background: #f9fafb; }
      #spReport tr.sec td.sticky-col { background: #eef2ff; }
      #spReport tr.sub td.sticky-col, #spReport tfoot td.sticky-col { background: #f8fafc; }
      .sp-table .sp-st { color: #6b7280; font-size: .78rem; min-width: 3.4rem; }
      .sp-table th.pay-grp { border-left: 2px solid #c7d2fe; border-right: 2px solid #c7d2fe; white-space: nowrap; }
      .sp-table tr.sub-head th { font-size: .68rem; }
      .sp-table th.pay-grp-first { border-left: 2px solid #c7d2fe; }
      .sp-table tr.sub .sp-st, .sp-table tfoot .sp-st { color: #374151; font-weight: 700; }
      .sp-table tbody.sp-gap td { height: 1.75rem; padding: 0; border-left: 0; border-right: 0; background: #fff; }
      .sp-table tr.sec td { background: #eef2ff; color: #3730a3; font-weight: 700; text-transform: uppercase; font-size: .72rem; letter-spacing: .04em; }
      .sp-table tr.sec td .small { text-transform: none; letter-spacing: 0; font-weight: 400; color: #6366f1; }
      .sp-table tr.sub td { background: #f8fafc; font-weight: 700; border-top: 2px solid #c7d2fe; }
      .sp-table tr.sub td.sticky-col { background: #f8fafc; }
      .sp-table tfoot tr.grand td { font-weight: 800; border-top: 3px double #6366f1; }
      /* payment cards */
      .pc-list { display: grid; gap: .5rem; }
      .pc { border: 1px solid #e5e7eb; border-radius: .75rem; background: #fff; overflow: hidden; }
      .pc-body { padding: .25rem 1.1rem 1rem; border-top: 1px solid #f1f5f9; }
      .pc-body .pc-title { display: none; }   /* the summary line above already says it */
      .pc-sum, .sp-fold-head { width: 100%; display: flex; align-items: center; flex-wrap: wrap; gap: .45rem .6rem; border: 0; background: transparent; text-align: left; cursor: pointer; }
      .pc-sum { padding: .65rem 1rem; font-size: .9rem; }
      .pc-sum:hover, .sp-fold-head:hover { background: #f8fafc; }
      .pc-chev { font-size: 1.25rem; color: #6b7280; transition: transform .15s; }
      .pc-sum:not(.collapsed) .pc-chev, .sp-fold-head:not(.collapsed) .pc-chev { transform: rotate(90deg); }
      .pc-sum-name { font-weight: 700; color: #1f2937; }
      .pc-sum-date { color: #6b7280; font-size: .8rem; }
      .pc-sum-figs { margin-left: auto; display: flex; flex-wrap: wrap; gap: .25rem 1.1rem; font-variant-numeric: tabular-nums; font-weight: 600; }
      .pc-sum-figs em { font-style: normal; font-weight: 400; color: #6b7280; font-size: .75rem; margin-right: .2rem; }
      .pc-sum-bar { flex-basis: 100%; height: 4px; background: #e5e7eb; border-radius: 999px; overflow: hidden; }
      .pc-sum-bar span { display: block; height: 100%; background: #22c55e; }
      .pc-sum:not(.collapsed) .pc-sum-bar { display: none; }
      .sp-fold-head { padding: .75rem 1rem; font-weight: 600; }
      .sp-fold-figs { margin-left: auto; font-weight: 400; font-size: .8rem; color: #4b5563; }
      .pc-open { border-color: #86efac; box-shadow: 0 0 0 3px rgba(34,197,94,.08); }
      .pc-closed { background: #fcfcfd; }
      .pc-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; }
      .pc-title { font-size: 1.15rem; font-weight: 700; color: #1f2937; display: flex; align-items: center; flex-wrap: wrap; gap: .35rem; }
      .pc-title .badge { font-size: .68rem; padding: .3em .6em; }
      .pc-released .amt small { font-size: .8rem; font-weight: 600; color: #6b7280; margin-right: .2rem; }
      .pc-chip { font-size: .7rem; font-weight: 700; padding: .15rem .55rem; border-radius: 999px; letter-spacing: .02em; }
      .pc-chip.pc-bank { background: #e0e7ff; color: #3730a3; }
      .pc-chip.pc-momo { background: #fef3c7; color: #92400e; }
      .pc-released { text-align: right; }
      .pc-released .lbl, .pc-stats .lbl { font-size: .7rem; text-transform: uppercase; letter-spacing: .05em; color: #6b7280; }
      .pc-released .amt { font-size: 1.6rem; font-weight: 800; color: #111827; font-variant-numeric: tabular-nums; line-height: 1.1; }
      .pc-stats { display: flex; flex-wrap: wrap; gap: .5rem 2rem; margin-top: .75rem; }
      .pc-stats .val { font-size: 1.1rem; font-weight: 700; font-variant-numeric: tabular-nums; }
      .pc-stats .sub { font-size: .75rem; color: #6b7280; }
      .pc-bar { height: 8px; background: #e5e7eb; border-radius: 999px; overflow: hidden; margin: .6rem 0 .2rem; }
      .pc-bar span { display: block; height: 100%; background: linear-gradient(90deg, #22c55e, #16a34a); }
      .pc-channels { display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: .75rem; margin-top: .75rem; }
      .pc-ch { border-radius: .6rem; padding: .6rem .75rem; border-left: 4px solid; }
      .pc-ch.pc-bank { background: #f5f7ff; border-color: #6366f1; }
      .pc-ch.pc-momo { background: #fffbeb; border-color: #f59e0b; }
      .pc-ch-head { display: flex; align-items: baseline; gap: .5rem; font-size: .85rem; margin-bottom: .35rem; }
      .pc-src { width: 100%; font-size: .8rem; }
      .pc-src th { font-weight: 600; color: #6b7280; font-size: .7rem; text-transform: uppercase; letter-spacing: .04em; padding: .2rem .3rem; border-bottom: 1px solid rgba(0,0,0,.08); }
      .pc-src td { padding: .3rem; border-bottom: 1px dashed rgba(0,0,0,.06); vertical-align: top; }
      .pc-src tfoot td { font-weight: 700; border-bottom: 0; border-top: 1px solid rgba(0,0,0,.1); }
      .pc-src .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
      .pc-src .nm { display: block; font-weight: 600; color: #1f2937; }
      .pc-src .how { display: block; color: #6b7280; font-size: .72rem; }
      .pc-src .how a { margin-left: .3rem; }
      .pc-actions { display: flex; flex-wrap: wrap; gap: .4rem; margin-top: .8rem; }
      .pc-form { max-width: 420px; }
      a.sp-metric { display: block; color: inherit; cursor: pointer; transition: border-color .15s, box-shadow .15s; }
      a.sp-metric:hover { border-color: #696cff; box-shadow: 0 0 0 3px rgba(105,108,255,.12); }
      a.sp-metric .go { float: right; color: #9ca3af; font-size: .8rem; }
      .sp-metric .split { font-size: .78rem; color: #4b5563; border-top: 1px dashed #e5e7eb; margin-top: .35rem; padding-top: .3rem; }
      .sp-metric .split span { white-space: nowrap; }
      .sp-metric.hold .v { color: #b45309; }
      .sp-table a.ppl { color: inherit; text-decoration: underline dotted; cursor: pointer; }
      #spPeopleModal tr.sp-pick { cursor: pointer; }
      #spPeopleModal tr.sp-pick:hover td { background: #f8fafc; }
      #spPeopleModal tr.sp-pick.active td { background: #eef2ff; font-weight: 600; }
      #spPeopleModal .sp-sub { font-size: .65rem; font-weight: 400; color: #9ca3af; text-transform: none; letter-spacing: 0; }
      #spPeopleModal .sp-n { font-weight: 700; color: #374151; }
      #spPeopleModal .modal-xl { max-width: min(1480px, 96vw); }
      #spPeopleModal .sp-bd { border-left: 4px solid; padding-left: .6rem; }
      #spPeopleModal .sp-bd table { font-size: .82rem; }
      #spPeopleModal .sp-bd th, #spPeopleModal .sp-bd td { padding: .3rem .45rem; white-space: nowrap; }
      #spPeopleModal .sp-bd-bank { border-color: #6366f1; }
      #spPeopleModal .sp-bd-momo { border-color: #f59e0b; }
      #spPeopleModal .sp-bd-all { border-color: #10b981; }
      /* Breakdown tables (by bank, by office) scroll inside a fixed height, so a long list of banks
         never pushes into or over the staff list; header and "All" row stay in view. */
      #spPeopleModal .sp-bds { margin-bottom: .75rem; }
      #spPeopleModal .sp-bd { margin-bottom: .75rem; }
      #spPeopleModal .sp-bd .sp-bd-scroll { max-height: 15.5rem; overflow: auto; }
      #spPeopleModal .sp-bd table { margin-bottom: 0; }
      #spPeopleModal .sp-bd thead th { position: sticky; top: 0; z-index: 1; background: var(--bs-body-bg, #fff); }
      #spPeopleModal .sp-bd tr.sp-total td { position: sticky; bottom: 0; z-index: 1; background: var(--bs-light, #f8f9fa); box-shadow: inset 0 1px 0 #d1d5db; }
      /* The staff list's filters and Excel button: their own strip, above anything before them. */
      #spPeopleModal .sp-toolbar { position: relative; z-index: 3; clear: both; background: var(--bs-body-bg, #fff);
          border-top: 1px solid #e5e7eb; padding-top: .75rem; margin-bottom: .5rem; }
      #spPeopleModal td.num, #spPeopleModal th.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
  </style>
  @endsection

  @section('side_nav')
      @include('partials.payroll_side_nav')
  @endsection

  @section('content')
  @php
      $money = fn ($v) => number_format((float) $v, 2);
      $r = $report;
      $cols = $r['columns'];
      $t = $r['totals'];
      $b = $r['breakdown'];
      $open = $r['open'];
      $nextNumber = ((int) $r['runs']->max('number')) + 1;
      $ym = $month->format('Y-m');
      $rowName = fn ($row) => $row['row'] === 'hold' ? 'Hold' : ($row['row'] === 'topup' ? 'Top-ups' : $row['office']);
      $owedChanges = $r['changed']->where('payment_status', 'approved')->where('difference', '>', 0);
  @endphp
  <div class="container-xxl flex-grow-1 container-p-y">

      @foreach(['success' => 'success', 'primary' => 'primary', 'warning' => 'warning', 'error' => 'danger'] as $key => $color)
          @if(session($key))
              <div class="alert alert-{{ $color }} alert-dismissible" role="alert">{{ session($key) }}
                  <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>
          @endif
      @endforeach
      @if($errors->any())
          <div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
      @endif

      @include('salaries._month_nav', ['navMonth' => $month, 'navActive' => 'payments'])

      <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
          <div>
              <h3 class="mb-1"><i class="bx bx-list-check"></i> Salary payments · {{ $month->format('F Y') }}</h3>
          </div>
          <form method="GET" action="{{ route('salary-payments.index') }}" class="d-flex gap-2 align-items-end">
              <div>
                  <label class="form-label small mb-0" for="spMonth">Payroll month</label>
                  <select name="month" id="spMonth" class="form-select form-select-sm" onchange="this.form.submit()">
                      @if(! $months->contains($ym))
                          <option value="{{ $ym }}" selected>{{ $month->format('F Y') }}</option>
                      @endif
                      @foreach($months as $m)
                          <option value="{{ $m }}" @selected($m === $ym)>{{ \Carbon\Carbon::parse($m . '-01')->format('F Y') }}</option>
                      @endforeach
                  </select>
              </div>
              <a class="btn btn-sm btn-outline-success" href="{{ route('salary-payments.export', ['month' => $ym]) }}"><i class="bx bx-spreadsheet"></i> Excel</a>
          </form>
      </div>


      {{-- Where approvals go right now: one open payment per channel --}}
      <div class="d-flex flex-wrap gap-2 mb-3" id="spOpenBanner">
          @foreach(\App\Support\SalaryFunding::CHANNELS as $ck => $cl)
              @php $oRun = \App\Support\SalaryFunding::openRun($month, $ck); $oFunded = \App\Support\SalaryFunding::isFunded($oRun, $ck); @endphp
              <div class="alert {{ $oFunded ? 'alert-success' : 'alert-secondary' }} py-2 small mb-0 flex-fill">
                  <i class="bx {{ $oFunded ? 'bx-radio-circle-marked' : 'bx-radio-circle' }}"></i> <strong>{{ $cl }}:</strong>
                  @if($oFunded)
                      approvals go into <strong>{{ \App\Support\PaymentRuns::label($oRun) }}</strong> · GH₵ {{ number_format(\App\Support\SalaryFunding::left($oRun, $ck), 2) }} left to approve for {{ $cl }}.
                  @else
                      no funded payment open for {{ $month->format('F') }}: approving is blocked until {{ $cl }} salaries are funded (or a Finance Manager gives a reason).
                  @endif
              </div>
          @endforeach
      </div>

      @php $budget = collect(\App\Support\SalaryFunding::CHANNELS)->map(fn ($l, $c) => ['label' => $l] + \App\Support\SalaryBudget::plan($month, $c))->filter(fn ($b) => $b['n'] > 0); @endphp
      @if($budget->isNotEmpty())
          <div class="alert alert-info py-2 small" id="spBudget"><i class="bx bx-calculator"></i> <strong>Salary budget:</strong>
              @foreach($budget as $bg){{ $bg['label'] }} {{ $bg['n'] }} guard(s), GH₵ {{ $money($bg['amount']) }} (still to fund {{ $money($bg['to_fund']) }}){{ $loop->last ? '.' : ' · ' }}@endforeach
              <a href="{{ route('salary-budget.index', ['month' => $month->format('Y-m')]) }}">Open the budget</a></div>
      @endif

      @php $sp = $r['split']; @endphp
      <div class="row g-3 mb-3" id="spMetrics">
          <div class="col-xl col-md-4 col-6">
              <a class="sp-metric sp-open" data-title="Total salaries · {{ $month->format('F Y') }}" data-q="">
                  <span class="go"><i class="bx bx-list-ul"></i></span>
                  <div class="label">Total salaries</div>
                  <div class="v">{{ $money($t['owed']) }}</div>
                  <div class="small text-muted">{{ number_format($sp['main']['staff'] + $sp['hold']['staff']) }} salaries · {{ number_format($sp['topup']['staff']) }} top-ups</div>
                  <div class="split">
                      <span>Main salaries <strong>{{ $money($sp['main']['owed'] + $sp['hold']['owed']) }}</strong></span>
                      @if($sp['hold']['owed'] > 0)<span class="text-muted">(incl. {{ $money($sp['hold']['owed']) }} on hold)</span>@endif<br>
                      <span>Top-ups <strong>{{ $money($sp['topup']['owed']) }}</strong></span><br>
                      <span>Bank <strong>{{ $money($t['channels']['bank']['owed']) }}</strong></span> · <span>MoMo <strong>{{ $money($t['channels']['momo']['owed']) }}</strong></span>
                  </div>
              </a>
          </div>
          <div class="col-xl col-md-4 col-6">
              <a class="sp-metric sp-open" data-title="Paid · {{ $month->format('F Y') }}" data-q="filter=paid">
                  <span class="go"><i class="bx bx-list-ul"></i></span>
                  <div class="label">Paid</div><div class="v">{{ $money($t['paid_total']) }}</div>
                  <div class="small text-muted">in {{ $r['runs']->count() }} {{ $r['runs']->count() === 1 ? 'payment' : 'payments' }}{{ collect($cols)->firstWhere('key', 'before') ? ' + before runs' : '' }}{{ collect($cols)->firstWhere('key', 'receipt') ? ' + paid with receipts' : '' }}{{ collect($cols)->firstWhere('key', 'creditor') ? ' + paid by creditors' : '' }}</div>
                  <div class="split"><span>Main salaries <strong>{{ $money($sp['main']['paid'] + $sp['hold']['paid']) }}</strong></span><br><span>Top-ups <strong>{{ $money($sp['topup']['paid']) }}</strong></span></div>
              </a>
          </div>
          <div class="col-xl col-md-4 col-6">
              <a class="sp-metric sp-open" data-title="Outstanding · {{ $month->format('F Y') }}" data-q="filter=outstanding">
                  <span class="go"><i class="bx bx-list-ul"></i></span>
                  <div class="label">Outstanding</div><div class="v {{ $t['outstanding'] < 0 ? 'neg' : '' }}">{{ $money($t['outstanding']) }}</div>
                  <div class="small text-muted">not yet paid {{ $money($b['not_paid']) }}</div>
                  <div class="split"><span>Main <strong>{{ $money($sp['main']['outstanding']) }}</strong></span> · <span>Hold <strong>{{ $money($sp['hold']['outstanding']) }}</strong></span> · <span>Top-ups <strong>{{ $money($sp['topup']['outstanding']) }}</strong></span></div>
              </a>
          </div>
          <div class="col-xl col-md-4 col-6">
              <a class="sp-metric hold sp-open" data-title="Salaries on hold · {{ $month->format('F Y') }}" data-q="row=hold" id="spHoldCard">
                  <span class="go"><i class="bx bx-list-ul"></i></span>
                  <div class="label">Salaries on hold</div><div class="v">{{ $money($sp['hold']['owed']) }}</div>
                  <div class="small text-muted">{{ number_format($sp['hold']['staff']) }} {{ $sp['hold']['staff'] === 1 ? 'salary' : 'salaries' }} held or rejected</div>
                  <div class="split"><span>Still owed <strong>{{ $money($sp['hold']['outstanding']) }}</strong></span></div>
              </a>
          </div>
          @php $rc = $r['by_receipt'] ?? ['paid' => 0, 'staff' => 0]; $byReceipt = $byReceipt ?? collect(); @endphp
          @if($rc['paid'] > 0 || $byReceipt->isNotEmpty())
          <div class="col-xl col-md-4 col-6">
              <a class="sp-metric sp-open" data-title="Paid with receipts · {{ $month->format('F Y') }}" data-q="run=receipt" title="The client paid these guards and deducted it from our invoice: no bank or MoMo money went out">
                  <span class="go"><i class="bx bx-list-ul"></i></span>
                  <div class="label">Paid with receipts</div><div class="v">{{ $money($rc['paid']) }}</div>
                  <div class="small text-muted">{{ number_format($rc['staff']) }} {{ $rc['staff'] === 1 ? 'guard' : 'guards' }} paid by clients</div>
                  <div class="split"><span>No funding, no pay list</span>@if($byReceipt->where('status', 'awaiting')->count())<br><span class="text-warning">{{ $byReceipt->where('status', 'awaiting')->count() }} awaiting salary</span>@endif</div>
              </a>
          </div>
          @endif
          @if($byCreditor->isNotEmpty())
          <div class="col-xl col-md-4 col-6">
              <a class="sp-metric sp-open" data-title="Paid by creditors · {{ $month->format('F Y') }}" data-q="run=creditor" title="{{ \App\Support\PaymentRuns::OTHERS['creditor'][2] }}">
                  <span class="go"><i class="bx bx-list-ul"></i></span>
                  <div class="label">Paid by creditors</div><div class="v">{{ $money($r['by_creditor']['paid']) }}</div>
                  <div class="small text-muted">{{ number_format($r['by_creditor']['staff']) }} {{ $r['by_creditor']['staff'] === 1 ? 'guard' : 'guards' }}, owed to {{ $byCreditor->pluck('creditor')->unique()->implode(', ') }}</div>
                  <div class="split"><span>No funding, no pay list</span></div>
              </a>
          </div>
          @endif
          <div class="col-xl col-md-4 col-6"><div class="sp-metric"><div class="label">Changed after payment</div><div class="v">{{ $r['changed']->count() }}</div><div class="small text-muted">{{ $money($b['owed_after_change']) }} owed · {{ $money(abs($b['overpaid_after_change'])) }} overpaid</div></div></div>
      </div>

      {{-- Payments of the month --}}
      <div class="card sp-card mb-3">
          <div class="card-header d-flex justify-content-between align-items-center">
              <span>Payments</span>
              <div class="d-flex flex-wrap gap-1">
              @if($can['save'])
                  <button type="button" class="btn btn-sm btn-success sp-open" data-title="Guards to pay · {{ $month->format('F Y') }}" data-q="filter=outstanding" data-state="pay"><i class="bx bx-list-plus"></i> Choose guards to pay</button>
              @endif
              @if(Auth::user()?->canDo('banking.create'))
                      @foreach(\App\Support\SalaryFunding::CHANNELS as $ck => $cl)
                          <a href="{{ route('salary-funding.create', ['month' => $month->format('Y-m'), 'channel' => $ck]) }}" class="btn btn-sm btn-primary"><i class="bx bx-wallet"></i> Fund {{ $cl }} salaries</a>
                      @endforeach
              @endif
              </div>
          </div>
          <div class="card-body">
              <div class="small text-muted mb-3">Money is released into a payment when salaries are funded: reserved in the salary bank(s), and for MoMo in the wallet (already there, or moved in from a bank). It leaves the account as salaries are approved on the pay list; what is not used is released back at close. Open payments first; click a payment to see its card.</div>
              @if($r['runs']->isEmpty())
                  <div class="text-muted small">No payments yet for {{ $month->format('F Y') }}.{{ collect($cols)->firstWhere('key', 'before') ? ' Salaries approved before payments were tracked are shown as "Before payment runs".' : '' }}</div>
              @else
                  @php
                      $pcRuns = $r['runs']->sortByDesc(fn ($x) => [$x->status === 'open' ? 1 : 0, $x->number])->values();
                      // One payment open at a time: the newest open one to start with (or the newest, if all are closed).
                      $pcShow = optional($pcRuns->firstWhere('status', 'open') ?? $pcRuns->first())->id;
                  @endphp
                  <div class="pc-list" id="pcList">
                      @foreach($pcRuns as $run)
                          @php
                              $paid = $t['paid'][(string) $run->id] ?? 0; $f = $r['funds'][(string) $run->id] ?? null;
                              $funded = \App\Support\SalaryFunding::isFunded($run);
                              $fLeft = $funded ? \App\Support\SalaryFunding::left($run) : 0;
                              $fLines = $funded ? \App\Support\SalaryFunding::lines($run) : collect();
                              $reserve = $funded && \App\Support\SalaryFunding::isReserve($run);
                              $runChannels = \App\Support\SalaryFunding::channelsOf($run);
                              $cd = \App\Support\SalaryFunding::card($run);
                          @endphp
                          <div class="pc {{ $cd['open'] ? 'pc-open' : 'pc-closed' }}" data-run="{{ $run->id }}" id="payment-{{ $run->number }}">
                              {{-- Always visible: one line that says it all; click to open the card (and close the other) --}}
                              <button type="button" class="pc-sum {{ $run->id === $pcShow ? '' : 'collapsed' }}" data-bs-toggle="collapse" data-bs-target="#pcBody{{ $run->id }}"
                                      aria-expanded="{{ $run->id === $pcShow ? 'true' : 'false' }}" aria-controls="pcBody{{ $run->id }}" data-hash="payment-{{ $run->number }}">
                                  <i class="bx bx-chevron-right pc-chev"></i>
                                  <span class="pc-sum-name">Payment {{ $run->number }}</span>
                                  @foreach($cd['channels'] as $ck => $c)<span class="pc-chip pc-{{ $ck }}">{{ $c['label'] }}</span>@endforeach
                                  <span class="badge {{ $cd['open'] ? 'bg-success' : 'bg-label-secondary' }}">{{ $cd['open'] ? 'Open' : 'Closed' }}</span>
                                  <span class="pc-sum-date">{{ \Carbon\Carbon::parse($run->run_date)->format('d M') }}</span>
                                  <span class="pc-sum-figs">
                                      <span><em>Released</em> {{ $funded ? $money($cd['released']) : '—' }}</span>
                                      <span><em>Paid</em> {{ $money($cd['paid']) }}</span>
                                      @if($cd['open'])
                                          <span class="{{ $cd['left'] < 0 ? 'neg' : '' }}"><em>Left</em> {{ $money($cd['left']) }}</span>
                                      @else
                                          <span><em>Back</em> {{ $money($cd['back'] + $cd['carried_out']) }}</span>
                                      @endif
                                      @if($cd['bank_reported'] !== null)
                                          @if(abs($cd['bank_diff']) < 0.005)<span class="text-success" title="Bank statement agrees"><i class="bx bx-check-circle"></i></span>
                                          @else<span class="neg" title="Bank statement differs by {{ $money($cd['bank_diff']) }}"><i class="bx bx-error-circle"></i></span>@endif
                                      @endif
                                  </span>
                                  @if($funded)<span class="pc-sum-bar" title="{{ $cd['pct'] }}% paid out"><span style="width:{{ $cd['pct'] }}%"></span></span>@endif
                              </button>
                              <div class="collapse {{ $run->id === $pcShow ? 'show' : '' }}" id="pcBody{{ $run->id }}" data-bs-parent="#pcList">
                              <div class="pc-body">
                              {{-- 1 · Which payment, what is in it, open or closed --}}
                              <div class="pc-head">
                                  <div>
                                      <div class="pc-title">Payment {{ $run->number }}
                                          @foreach($cd['channels'] as $ck => $c)<span class="pc-chip pc-{{ $ck }}">{{ $c['label'] }}</span>@endforeach
                                          <span class="badge {{ $cd['open'] ? 'bg-success' : 'bg-secondary' }} ms-1">{{ $cd['open'] ? 'Open' : 'Closed' }}</span>
                                      </div>
                                      <div class="small text-muted">{{ \Carbon\Carbon::parse($run->run_date)->format('d M Y') }}{{ $run->auto_opened ? ' · started by an approval' : '' }}{{ $run->reference ? ' · Ref ' . $run->reference : '' }}</div>
                                  </div>
                                  <div class="pc-released">
                                      <div class="lbl">Money released</div>
                                      <div class="amt">@if($funded)<small>GH₵</small>{{ $money($cd['released']) }}@else — @endif</div>
                                      @if(! $funded)<div class="small text-danger">not funded</div>@endif
                                  </div>
                              </div>

                              {{-- 2 · Paid out, left, bank statement --}}
                              <div class="pc-stats">
                                  <div><div class="lbl">Paid out</div><div class="val">{{ $money($cd['paid']) }}</div><div class="sub">{{ number_format($cd['staff']) }} staff</div></div>
                                  @if($cd['open'])
                                      <div><div class="lbl">Left to pay from</div><div class="val {{ $cd['left'] < 0 ? 'neg' : '' }}">{{ $money($cd['left']) }}</div><div class="sub">{{ $cd['left'] < 0 ? 'approved beyond the funds' : 'still reserved' }}</div></div>
                                  @else
                                      <div><div class="lbl">{{ $cd['reserve'] ? 'Released back' : 'Returned' }}</div><div class="val">{{ $money($cd['back']) }}</div><div class="sub">{{ $cd['unapproved_after_close'] > 0 ? 'incl. ' . $money($cd['unapproved_after_close']) . ' unapproved after closing' : ($cd['reserve'] ? 'never left the account' : 'to the accounts') }}</div></div>
                                  @endif
                                  @if($cd['carried_out'] > 0)
                                      <div><div class="lbl">Carried on</div><div class="val">{{ $money($cd['carried_out']) }}</div><div class="sub">to the next payment</div></div>
                                  @endif
                                  @if($cd['bank_reported'] !== null)
                                      <div><div class="lbl">Bank statement</div><div class="val">{{ $money($cd['bank_reported']) }}</div>
                                          <div class="sub">@if(abs($cd['bank_diff']) < 0.005)<span class="text-success"><i class="bx bx-check"></i> agrees</span>@else<span class="neg">differs by {{ $money($cd['bank_diff']) }}</span>@endif</div></div>
                                  @endif
                              </div>
                              @if($funded)
                                  <div class="pc-bar" title="{{ $cd['pct'] }}% paid out"><span style="width:{{ $cd['pct'] }}%"></span></div>
                              @endif

                              {{-- 3 · Per channel: what makes up the money --}}
                              @if($cd['channels'])
                                  <div class="pc-channels">
                                      @foreach($cd['channels'] as $ck => $c)
                                          <div class="pc-ch pc-{{ $ck }}">
                                              <div class="pc-ch-head">
                                                  <strong>{{ $c['label'] }}</strong>
                                                  <span class="ms-auto">released <strong>{{ $money($c['released']) }}</strong> · paid <strong>{{ $money($c['paid']) }}</strong>
                                                      @if($cd['open']) · left <strong class="{{ $c['left'] < 0 ? 'neg' : '' }}">{{ $money($c['left']) }}</strong>@elseif($c['back'] > 0) · back {{ $money($c['back']) }}@endif</span>
                                              </div>
                                              @if($c['sources']->isNotEmpty())
                                                  <table class="pc-src">
                                                      <thead><tr><th>Funding</th><th class="num">Amount</th>@if($cd['reserve'])<th class="num">Paid out</th><th class="num">{{ $cd['open'] ? 'Left' : 'Back' }}</th>@endif</tr></thead>
                                                      <tbody>
                                                          @foreach($c['sources'] as $src)
                                                              <tr>
                                                                  <td><span class="nm">{{ $src->name }}</span>
                                                                      <span class="how">{{ $src->how }}{{ $src->reference ? ' · #' . $src->reference : '' }}
                                                                          @if($src->transfer_id)<a href="{{ route('money.transfers.show', $src->transfer_id) }}">transfer</a>@endif
                                                                          @if($src->payment_id)<a href="{{ route('money.payments.show', $src->payment_id) }}">payment</a>@endif</span></td>
                                                                  <td class="num">{{ $money($src->amount) }}</td>
                                                                  @if($cd['reserve'])
                                                                      <td class="num">{{ $src->used !== null ? $money($src->used) : '' }}</td>
                                                                      <td class="num {{ ($src->left ?? 0) < 0 ? 'neg' : '' }}">{{ $cd['open'] ? ($src->left !== null ? $money($src->left) : '') : ($src->back > 0 ? $money($src->back) : '–') }}</td>
                                                                  @endif
                                                              </tr>
                                                          @endforeach
                                                      </tbody>
                                                      @if($c['sources']->count() > 1)
                                                          <tfoot><tr><td>{{ $c['sources']->count() }} fundings</td><td class="num">{{ $money($c['released']) }}</td>@if($cd['reserve'])<td class="num">{{ $money($c['sources']->sum('used')) }}</td><td class="num">{{ $cd['open'] ? $money($c['sources']->sum('left')) : $money($c['back']) }}</td>@endif</tr></tfoot>
                                                      @endif
                                                  </table>
                                              @else
                                                  <div class="small text-muted">Paid without funding.</div>
                                              @endif
                                          </div>
                                      @endforeach
                                  </div>
                              @endif

                              @if($f && ! $funded)
                                  <div class="small">Released {{ $money($f['released']) }} · <span class="{{ $f['difference'] < 0 ? 'neg' : '' }}">variance {{ $money($f['difference']) }}</span></div>
                              @endif
                              @if($run->notes || $run->bank_note)
                                  <div class="small text-muted mt-2"><i class="bx bx-note"></i> {{ $run->notes }}{{ $run->notes && $run->bank_note ? ' · ' : '' }}{{ $run->bank_note }}</div>
                              @endif
                              {{-- Guards a Finance Manager unapproved from this payment (App\Support\SalaryUnapproval) --}}
                              @if($cd['unapproved']->isNotEmpty())
                                  <details class="small mt-2">
                                      <summary>Unapproved: {{ $cd['unapproved']->count() }} · GH₵ {{ $money($cd['unapproved']->sum('amount')) }}</summary>
                                      <div class="table-responsive"><table class="table table-sm mb-0">
                                          <thead><tr><th>Guard</th><th class="num">Amount</th><th>Note</th><th>Unapproved by</th><th>Was approved by</th></tr></thead>
                                          <tbody>
                                          @foreach($cd['unapproved'] as $u)
                                              <tr>
                                                  <td>{{ $u->employee_name ?? 'Salary ' . $u->salary_id }} <span class="text-muted">{{ employee_no($u->employee_id) }}</span>
                                                      @if($u->replaced_by)<div class="text-muted">replaced by {{ $u->replaced_name }} {{ employee_no($u->replaced_employee_id) }} ({{ $money($u->replaced_amount) }})</div>@endif</td>
                                                  <td class="num">{{ $money($u->amount) }}</td>
                                                  <td class="text-wrap">{{ $u->note }}</td>
                                                  <td>{{ $u->by_name }} · {{ \Carbon\Carbon::parse($u->created_at)->format('d M Y H:i') }}{{ $u->after_close ? ' · after closing' : '' }}</td>
                                                  <td>{{ $u->approver_name }}{{ $u->approved_on ? ' · ' . \Carbon\Carbon::parse($u->approved_on)->format('d M Y') : '' }}</td>
                                              </tr>
                                          @endforeach
                                          </tbody>
                                      </table></div>
                                  </details>
                              @endif
                              <div class="pc-actions">
                              @php $plN = \App\Support\PayList::listed($run); @endphp
                              <a href="{{ route('pay-list.show', $run->id) }}" class="btn btn-sm btn-outline-primary"><i class="bx bx-list-ul"></i> Pay list · {{ $plN['saved']['n'] }} saved · {{ $plN['confirmed']['n'] }} confirmed · {{ \App\Support\PayList::paidCount($run) }} paid</a>
                              @if($canManage)
                                      <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#spEdit{{ $run->id }}"><i class="bx bx-edit"></i> Edit</button>
                                      @if($run->status !== 'open' && $cd['reserve'] && \App\Support\SalaryReplacement::allowed(Auth::user()))
                                          <a href="{{ route('salary-payments.replace', $run->id) }}" class="btn btn-sm btn-outline-warning"><i class="bx bx-transfer"></i> Replace a guard</a>
                                      @endif
                                      @if($run->status === 'open')
                                          <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#spClose{{ $run->id }}"><i class="bx bx-lock"></i> Close payment</button>
                                      @endif
                              @endif
                              </div>
                              @if($canManage)
                                  @if($run->status === 'open')
                                      <form method="POST" action="{{ route('salary-payments.close', $run->id) }}" class="collapse mt-2 border rounded p-2 pc-form" id="spClose{{ $run->id }}"
                                            onsubmit="return confirm('Close Payment {{ $run->number }}?')">
                                          @csrf
                                          @if($reserve)
                                              @if($fLeft > 0.004)
                                                  <div class="small mb-1"><strong>{{ $money($fLeft) }}</strong> still reserved is released. It never left {{ $fLines->where('reserve', true)->pluck('bank_name')->unique()->implode(', ') }}.</div>
                                              @else
                                                  <div class="small mb-1">Nothing is left reserved.</div>
                                              @endif
                                              @if(in_array('bank', $runChannels, true))
                                                  <label class="small mb-0">Total the bank statement shows paid (optional)</label>
                                                  <input type="number" step="0.01" min="0" name="bank_reported" class="form-control form-control-sm mb-1" placeholder="Approved: {{ $money($paid) }}">
                                                  <input type="text" name="bank_note" maxlength="255" class="form-control form-control-sm mb-1" placeholder="Note (if it differs)">
                                              @endif
                                          @elseif($funded && $fLeft > 0.004)
                                              <div class="small mb-1"><strong>{{ $money($fLeft) }}</strong> is left. What happens to it?</div>
                                              <div class="form-check small"><input class="form-check-input" type="radio" name="close_choice" value="return" id="cr{{ $run->id }}" required>
                                                  <label class="form-check-label" for="cr{{ $run->id }}">Return it to the account(s) it came from</label></div>
                                              <div class="form-check small mb-1"><input class="form-check-input" type="radio" name="close_choice" value="carry" id="cc{{ $run->id }}">
                                                  <label class="form-check-label" for="cc{{ $run->id }}">Carry it to the next {{ \App\Support\SalaryFunding::CHANNELS[$run->channel] ?? '' }} payment</label></div>
                                              <input type="text" name="close_reason" maxlength="200" class="form-control form-control-sm mb-1" placeholder="Note (optional)">
                                          @else
                                              <div class="small mb-1">Nothing is left over.</div>
                                          @endif
                                          <button class="btn btn-sm btn-danger w-100" type="submit">Close Payment {{ $run->number }}</button>
                                      </form>
                                  @endif
                                  <form method="POST" action="{{ route('salary-payments.update', $run->id) }}" class="collapse mt-2 pc-form" id="spEdit{{ $run->id }}">
                                      @csrf @method('PUT')
                                      <input type="date" name="run_date" class="form-control form-control-sm mb-1" value="{{ \Carbon\Carbon::parse($run->run_date)->toDateString() }}" required>
                                      <input type="number" step="0.01" min="0" name="funds_released" class="form-control form-control-sm mb-1" value="{{ $run->funds_released }}" placeholder="Funds released">
                                      <input type="text" name="reference" maxlength="120" class="form-control form-control-sm mb-1" value="{{ $run->reference }}" placeholder="Reference">
                                      <input type="text" name="notes" maxlength="255" class="form-control form-control-sm mb-1" value="{{ $run->notes }}" placeholder="Notes">
                                      <button class="btn btn-sm btn-primary w-100" type="submit">Save</button>
                                  </form>
                              @endif
                              </div>
                              </div>
                          </div>
                      @endforeach
                  </div>
              @endif
          </div>
      </div>

      {{-- The report, in the layout of the old sheet --}}
      <div class="card sp-card mb-3">
          <div class="d-flex align-items-center pe-3">
          <button type="button" class="card-header sp-fold-head collapsed" data-bs-toggle="collapse" data-bs-target="#foldReport" aria-expanded="false">
              <i class="bx bx-chevron-right pc-chev"></i> Payment report
              <span class="sp-fold-figs">Total salaries <strong>{{ $money($t['owed']) }}</strong> · Outstanding: Bank <strong>{{ $money($t['channels']['bank']['outstanding']) }}</strong> · MoMo <strong>{{ $money($t['channels']['momo']['outstanding']) }}</strong> · All <strong>{{ $money($t['outstanding']) }}</strong></span>
          </button>
          <a class="btn btn-sm btn-outline-success flex-shrink-0" id="spReportExcel" href="{{ route('salary-payments.export', ['month' => $ym, 'table' => 'report']) }}" title="Download this table as Excel"><i class="bx bx-download"></i> Excel</a>
          </div>
          <div class="collapse sp-fold" id="foldReport">
          <div class="small text-muted px-3 pt-2">Bank salaries by bank, MoMo salaries by field office. Click a staff count for who is in it, a payment or paid amount for that payment carried on from the ones before (brought forward, paid, outstanding).</div>
          <div class="table-responsive">
              <table class="table table-sm table-bordered sp-table mb-0" id="spReport">
                  <thead>
                      <tr>
                          <th class="sticky-col" rowspan="2">Bank / office</th>
                          <th class="num" rowspan="2">Staff</th>
                          <th class="num" rowspan="2">Total salaries</th>
                          @foreach($cols as $c)
                              <th class="text-center paycol pay-grp" colspan="4"><a class="ppl sp-open" data-title="{{ $c['run'] ? \App\Support\PaymentRuns::label($c['run']) : (\App\Support\PaymentRuns::OTHERS[$c['key']][1] ?? 'Approved before payment runs') }} · all offices" data-q="run={{ $c['key'] }}" @if(isset(\App\Support\PaymentRuns::OTHERS[$c['key']])) title="{{ \App\Support\PaymentRuns::OTHERS[$c['key']][2] }}" @endif>{{ $c['label'] }}{{ $c['run'] && \App\Support\SalaryFunding::channelLabel($c['run']) !== '' ? ' · ' . \App\Support\SalaryFunding::channelLabel($c['run']) : '' }}</a>@if(! empty($c['date']))<span class="small fw-normal ms-1">{{ $c['date'] }}</span>@endif</th>
                          @endforeach
                          <th class="num" rowspan="2">Total paid</th>
                          <th class="num" rowspan="2">Outstanding</th>
                      </tr>
                      <tr class="sub-head">
                          @foreach($cols as $c)
                              <th class="num paycol sp-st pay-grp-first" title="Staff paid in this payment">Staff paid</th>
                              <th class="num paycol">Paid</th>
                              <th class="num bal">Balance</th>
                              <th class="num bal sp-st" title="Staff that make up the balance">Staff left</th>
                          @endforeach
                      </tr>
                  </thead>
                  @php
                      $sections = ['bank' => ['Bank salaries', 'by the staff\'s bank'], 'momo' => ['MoMo salaries', 'by field office']];
                      // The drill-down for a row: Bank rows are one bank, MoMo rows one field office.
                      $rowQ = fn ($row) => $row['channel'] === 'bank'
                          ? 'channel=bank&bank=' . ($row['bank_id'] ?? 'none') . '&row=' . $row['row']
                          : 'channel=momo&field=' . ($row['field_id'] ?? 'none') . '&row=' . $row['row'];
                      $rowTitle = fn ($row) => ($row['channel'] === 'bank' ? 'Bank · ' : 'MoMo · ') . $row['office'] . ' · ' . ($rowName($row) === $row['office'] ? 'Main' : $rowName($row));
                      $nCols = 5 + 4 * count($cols);
                  @endphp
                  @if(! $r['rows'])
                      <tbody><tr><td colspan="{{ $nCols }}" class="text-muted">No salaries for {{ $month->format('F Y') }}.</td></tr></tbody>
                  @endif
                  @php $secShown = 0; @endphp
                  @foreach($sections as $ch => [$secName, $secBy])
                      @php $secRows = collect($r['rows'])->where('channel', $ch); $ct = $t['channels'][$ch]; @endphp
                      @continue($secRows->isEmpty())
                      @if($secShown++ > 0)
                          {{-- Space between Bank salaries and MoMo salaries --}}
                          <tbody class="sp-gap" aria-hidden="true"><tr><td colspan="{{ $nCols }}"></td></tr></tbody>
                      @endif
                      <tbody>
                          <tr class="sec"><td class="sticky-col" colspan="3">{{ $secName }} <span class="small">· {{ $secBy }}</span></td><td colspan="{{ $nCols - 3 }}"></td></tr>
                          @foreach($secRows as $row)
                              <tr class="r-{{ $row['row'] }}">
                                  <td class="sticky-col">{{ $rowName($row) }}</td>
                                  <td class="num">@if($row['staff'])<a class="ppl sp-open" data-title="{{ $rowTitle($row) }}" data-q="{{ $rowQ($row) }}">{{ number_format($row['staff']) }}</a>@else 0 @endif</td>
                                  <td class="num">{{ $money($row['owed']) }}</td>
                                  @foreach($cols as $c)
                                      @php $p = $row['paid'][$c['key']] ?? 0; $ps = $row['paid_staff'][$c['key']] ?? 0; $bs = $row['balance_staff'][$c['key']] ?? 0; @endphp
                                      <td class="num sp-st">{{ $ps ?: '–' }}</td>
                                      <td class="num">
                                          @if(abs($p) >= 0.005)
                                              <a class="ppl sp-open" data-q="run={{ $c['key'] }}&{{ $rowQ($row) }}" data-title="{{ $rowTitle($row) }} · {{ $c['label'] }}">{{ $money($p) }}</a>
                                          @else
                                              <span class="text-muted">–</span>
                                          @endif
                                      </td>
                                      <td class="num bal {{ $row['balance'][$c['key']] < 0 ? 'neg' : '' }}">{{ $money($row['balance'][$c['key']]) }}</td>
                                      <td class="num bal sp-st">{{ $bs ?: '–' }}</td>
                                  @endforeach
                                  <td class="num">{{ $money($row['paid_total']) }}</td>
                                  <td class="num {{ $row['outstanding'] < 0 ? 'neg' : ($row['outstanding'] > 0 ? 'pos-owed' : '') }}">{{ $money($row['outstanding']) }}</td>
                              </tr>
                          @endforeach
                          <tr class="sub">
                              <td class="sticky-col">Total {{ \App\Support\SalaryFunding::CHANNELS[$ch] }}</td>
                              <td class="num"><a class="ppl sp-open" data-title="{{ $secName }} · all" data-q="channel={{ $ch }}">{{ number_format($ct['staff']) }}</a></td>
                              <td class="num">{{ $money($ct['owed']) }}</td>
                              @foreach($cols as $c)
                                  <td class="num sp-st">{{ $ct['paid_staff'][$c['key']] ?? 0 }}</td>
                                  <td class="num"><a class="ppl sp-open" data-title="{{ $secName }} · {{ $c['label'] }}" data-q="run={{ $c['key'] }}&channel={{ $ch }}">{{ $money($ct['paid'][$c['key']] ?? 0) }}</a></td>
                                  <td class="num bal {{ ($ct['balance'][$c['key']] ?? 0) < 0 ? 'neg' : '' }}">{{ $money($ct['balance'][$c['key']] ?? 0) }}</td>
                                  <td class="num bal sp-st">{{ $ct['balance_staff'][$c['key']] ?? 0 }}</td>
                              @endforeach
                              <td class="num">{{ $money($ct['paid_total']) }}</td>
                              <td class="num {{ $ct['outstanding'] > 0 ? 'pos-owed' : '' }}">{{ $money($ct['outstanding']) }}</td>
                          </tr>
                      </tbody>
                  @endforeach
                  <tfoot>
                      <tr class="grand">
                          <td class="sticky-col">Total</td>
                          <td class="num">{{ number_format($t['staff']) }}</td>
                          <td class="num">{{ $money($t['owed']) }}</td>
                          @foreach($cols as $c)
                              <td class="num sp-st">{{ $t['paid_staff'][$c['key']] ?? 0 }}</td>
                              <td class="num"><a class="ppl sp-open" data-title="{{ $c['label'] }} · Bank and MoMo" data-q="run={{ $c['key'] }}">{{ $money($t['paid'][$c['key']] ?? 0) }}</a></td>
                              <td class="num bal">{{ $money($t['balance'][$c['key']] ?? 0) }}</td>
                              <td class="num bal sp-st">{{ $t['balance_staff'][$c['key']] ?? 0 }}</td>
                          @endforeach
                          <td class="num">{{ $money($t['paid_total']) }}</td>
                          <td class="num">{{ $money($t['outstanding']) }}</td>
                      </tr>
                      @if($r['funds'])
                          <tr>
                              <td class="sticky-col">Funds released</td><td></td><td></td>
                              @foreach($cols as $c)
                                  <td></td><td class="num">{{ isset($r['funds'][$c['key']]) ? $money($r['funds'][$c['key']]['released']) : '' }}</td><td></td><td></td>
                              @endforeach
                              <td></td><td></td>
                          </tr>
                          <tr>
                              <td class="sticky-col">Variance (released − paid)</td><td></td><td></td>
                              @foreach($cols as $c)
                                  @php $f = $r['funds'][$c['key']] ?? null; @endphp
                                  <td></td><td class="num {{ $f && $f['difference'] < 0 ? 'neg' : '' }}">{{ $f ? $money($f['difference']) : '' }}</td><td></td><td></td>
                              @endforeach
                              <td></td><td></td>
                          </tr>
                      @endif
                  </tfoot>
              </table>
          </div>
          </div>
      </div>

      {{-- Salaries paid with receipts: the client paid the guards and deducted it (App\Services\Receipts\ReceiptSalaries) --}}
      @if($byReceipt->isNotEmpty())
      <div class="card sp-card mb-3">
          <button type="button" class="card-header sp-fold-head collapsed" data-bs-toggle="collapse" data-bs-target="#foldByReceipt" aria-expanded="false">
              <i class="bx bx-chevron-right pc-chev"></i> Paid with receipts
              <span class="sp-fold-figs">{{ $byReceipt->count() }} {{ $byReceipt->count() === 1 ? 'guard' : 'guards' }} · <strong>{{ $money($byReceipt->sum('amount')) }}</strong> paid by {{ $byReceipt->pluck('client_id')->unique()->count() }} {{ $byReceipt->pluck('client_id')->unique()->count() === 1 ? 'client' : 'clients' }}
                  @if($byReceipt->where('status', '!=', 'paid')->count())<span class="badge bg-warning text-dark ms-1"><i class="bx bx-error"></i> {{ $byReceipt->where('status', '!=', 'paid')->count() }} to check</span>@endif</span>
          </button>
          <div class="collapse sp-fold" id="foldByReceipt">
              <div class="small text-muted px-3 pt-2">The client paid these guards their salary, or its part of it, and deducted it from what it paid on our invoice. They are counted in total salaries and paid in the "Paid with receipts" column; no money left a bank or wallet, so they are not in any payment's funding. To change one, open its receipt.</div>
              <div class="table-responsive" style="max-height: 24rem">
                  <table class="table table-sm sp-table mb-0">
                      <thead><tr><th>#</th><th>Client</th><th>Category</th><th>Guard</th><th>Role</th><th>Office</th><th>Shift</th><th>Receipt</th><th>Status</th><th class="num">Net salary</th><th class="num">Paid by client</th></tr></thead>
                      <tbody>
                      @foreach($byReceipt as $l)
                          <tr>
                              <td class="text-muted">{{ $loop->iteration }}</td>
                              <td>{{ $l->business_name ?: $l->client_contact }}</td>
                              <td>{{ $categories[$l->client_id] ?? '—' }}</td>
                              <td>{{ $l->name }} <span class="text-muted small">{{ employee_no($l->employee_id) }}</span></td>
                              <td>{{ $l->role ?? '—' }}</td>
                              <td>{{ $l->office ?? '—' }}</td>
                              <td>{{ $l->shift ?: '—' }}</td>
                              <td><a href="{{ route('receipt.show', $l->receipt_id) }}">{{ receipt_no($l->receipt_id) }}</a>
                                  <span class="small text-muted">{{ $l->receipt_month ? \Carbon\Carbon::parse($l->receipt_month)->format('d M') : '' }}</span></td>
                              <td>
                                  @if($l->status === 'paid')<span class="badge {{ $l->payment_status === 'approved' ? 'bg-label-success' : 'bg-label-info' }}">{{ $l->payment_status === 'approved' ? 'paid' : 'paid in part' }}</span>
                                      @if($bal = \App\Services\Receipts\ReceiptSalaries::balanceText($l))<div class="small text-muted">{{ $bal }}</div>@endif
                                  @elseif($l->status === 'awaiting')<span class="badge bg-label-warning" title="Matched when his salary for the month is generated">awaiting salary</span>
                                  @else<span class="badge bg-label-danger" title="{{ $l->note }}">paid twice — recover</span>@endif
                              </td>
                              <td class="num">{{ $l->net_salary !== null ? $money($l->net_salary) : '—' }}</td>
                              <td class="num">{{ $money($l->amount) }}</td>
                          </tr>
                      @endforeach
                      </tbody>
                      <tfoot><tr><th colspan="10">Total</th><th class="num">{{ $money($byReceipt->sum('amount')) }}</th></tr></tfoot>
                  </table>
              </div>
          </div>
      </div>
      @endif

      {{-- Salaries creditors paid from their own money (App\Services\Banking\CreditorBook::paySalary) --}}
      @if($byCreditor->isNotEmpty())
      <div class="card sp-card mb-3">
          <button type="button" class="card-header sp-fold-head collapsed" data-bs-toggle="collapse" data-bs-target="#foldByCreditor" aria-expanded="false">
              <i class="bx bx-chevron-right pc-chev"></i> Paid by creditors
              <span class="sp-fold-figs">{{ $byCreditor->pluck('salary_id')->unique()->count() }} {{ $byCreditor->pluck('salary_id')->unique()->count() === 1 ? 'guard' : 'guards' }} · <strong>{{ $money($byCreditor->sum('amount')) }}</strong></span>
          </button>
          <div class="collapse sp-fold" id="foldByCreditor">
              <div class="small text-muted px-3 pt-2">A creditor paid these guards from their own money and the company owes them for it. No money left a bank or wallet. To change one, reverse the entry on the creditor's statement.</div>
              <div class="table-responsive" style="max-height: 24rem">
                  <table class="table table-sm sp-table mb-0">
                      <thead><tr><th>#</th><th>Creditor</th><th>Guard</th><th>Role</th><th>Category</th><th>Office</th><th>Shift</th><th>Entry</th><th>Status</th><th class="num">Net salary</th><th class="num">Paid by creditor</th></tr></thead>
                      <tbody>
                      @foreach($byCreditor as $l)
                          <tr>
                              <td class="text-muted">{{ $loop->iteration }}</td>
                              <td>{{ $l->creditor }}</td>
                              <td>{{ $l->name }} <span class="text-muted small">{{ employee_no($l->employee_id) }}</span></td>
                              <td>{{ $l->role ?? '—' }}</td>
                              <td>{{ $categories[$l->client_id] ?? '—' }}</td>
                              <td>{{ $l->office ?? '—' }}</td>
                              <td>{{ $l->shift ?: '—' }}</td>
                              <td>@if(Auth::user()->canDo('creditors.view'))<a href="{{ route('creditors.entry', $l->creditor_entry_id) }}">#{{ $l->creditor_entry_id }}</a>@else #{{ $l->creditor_entry_id }}@endif <span class="small text-muted">{{ \Carbon\Carbon::parse($l->entry_date)->format('d M') }}</span></td>
                              <td><span class="badge {{ $l->payment_status === 'approved' ? 'bg-label-success' : 'bg-label-info' }}">{{ $l->payment_status === 'approved' ? 'paid' : 'paid in part' }}</span></td>
                              <td class="num">{{ $money($l->net_salary) }}</td>
                              <td class="num">{{ $money($l->amount) }}</td>
                          </tr>
                      @endforeach
                      </tbody>
                      <tfoot><tr><th colspan="10">Total</th><th class="num">{{ $money($byCreditor->sum('amount')) }}</th></tr></tfoot>
                  </table>
              </div>
          </div>
      </div>
      @endif

      <div class="row g-3 mb-3">
          <div class="col-12">
              <div class="card sp-card">
                  <button type="button" class="card-header sp-fold-head collapsed" data-bs-toggle="collapse" data-bs-target="#foldChanged" aria-expanded="false">
                      <i class="bx bx-chevron-right pc-chev"></i> Changed after payment
                      <span class="sp-fold-figs">
                          @if($r['changed']->isEmpty()) none
                          @else {{ $r['changed']->count() }} {{ $r['changed']->count() === 1 ? 'salary' : 'salaries' }} · owed {{ $money($b['owed_after_change']) }} · overpaid {{ $money(abs($b['overpaid_after_change'])) }}
                              @if($owedChanges->isNotEmpty())<span class="badge bg-warning text-dark ms-1"><i class="bx bx-error"></i> {{ $owedChanges->count() }} to pay</span>@endif
                          @endif
                      </span>
                  </button>
                  <div class="collapse sp-fold" id="foldChanged">
                  <div class="small text-muted px-3 pt-2">Net now vs what was paid.</div>
                  @if($r['changed']->isEmpty())
                      <div class="card-body text-muted small">No salary changed after it was paid.</div>
                  @else
                      <form method="POST" action="{{ route('salary-payments.differences') }}" id="spDiffForm"
                            data-confirm="Record the selected differences as paid in {{ $open ? 'Payment ' . $open->number : 'a new Payment ' . $nextNumber }}?">
                          @csrf
                          <input type="hidden" name="month" value="{{ $month->toDateString() }}">
                          <div class="table-responsive" style="max-height: 22rem">
                              <table class="table table-sm sp-table mb-0">
                                  <thead><tr>
                                      <th class="{{ $canManage ? '' : 'd-none' }}"><input type="checkbox" id="spDiffAll" aria-label="Select all owed"></th>
                                      <th>#</th><th>Employee</th><th>Role</th><th>Category</th><th>Office</th><th>Shift</th><th>Status</th><th class="num">Paid</th><th class="num">Net now</th><th class="num">Difference</th>
                                  </tr></thead>
                                  <tbody>
                                      @foreach($r['changed'] as $c)
                                          @php $payable = $c->difference > 0 && $c->payment_status === 'approved'; @endphp
                                          <tr>
                                              <td class="{{ $canManage ? '' : 'd-none' }}">
                                                  @if($payable && $canManage)
                                                      <input type="checkbox" class="sp-diff" name="salary[]" value="{{ $c->id }}">
                                                  @endif
                                              </td>
                                              <td class="text-muted">{{ $loop->iteration }}</td>
                                              <td>{{ $c->employee_name ?? 'Unknown' }} <span class="text-muted small">{{ employee_no($c->employee_id) }}</span></td>
                                              <td>{{ $c->role ?? '—' }}</td>
                                              <td>{{ $categories[$c->client_id] ?? '—' }}</td>
                                              <td>{{ $c->field_name }}</td>
                                              <td>{{ $c->shift ?: '—' }}</td>
                                              <td>{{ ucfirst($c->payment_status) }}</td>
                                              <td class="num">{{ $money($c->paid) }}</td>
                                              <td class="num">{{ $money($c->net_salary) }}</td>
                                              <td class="num {{ $c->difference < 0 ? 'neg' : 'pos-owed' }}">{{ $c->difference > 0 ? '+' : '' }}{{ $money($c->difference) }}
                                                  <div class="small text-muted">{{ $c->difference > 0 ? 'owed to staff' : 'overpaid' }}</div></td>
                                          </tr>
                                      @endforeach
                                  </tbody>
                              </table>
                          </div>
                          @if($canManage && $owedChanges->isNotEmpty())
                              <div class="card-body py-2 d-flex justify-content-between align-items-center">
                                  <span class="small text-muted">Overpaid amounts are not taken back here; recover them through a deduction.</span>
                                  <button class="btn btn-sm btn-warning" type="submit" id="spDiffPay">Pay selected differences into {{ $open ? 'Payment ' . $open->number : 'Payment ' . $nextNumber }}</button>
                              </div>
                          @endif
                      </form>
                  @endif
                  </div>
              </div>
          </div>
      </div>
  </div>

  <div class="modal fade" id="spPeopleModal" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-xl modal-dialog-scrollable">
          <div class="modal-content">
              <div class="modal-header"><h5 class="modal-title" id="spPeopleTitle">Staff</h5>
                  <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
              <div class="modal-body" id="spPeopleBody">Loading…</div>
              <div id="spActBar" aria-live="polite"></div>
          </div>
      </div>
  </div>
  @endsection

  @section('scripts')
  @include('salaries._shift_detail_modal')
  @include('salaries._people_actions')
  <script>
  (function () {
      var month = {!! json_encode($ym) !!};
      var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
      var fmt = function (n) { return Number(n).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}); };

      // ---- People behind a number: cards, staff counts, field offices.
      var peopleUrl = {!! json_encode(route('salary-payments.people')) !!};
      var peopleExportUrl = {!! json_encode(route('salary-payments.people.export')) !!};
      var pModal = document.getElementById('spPeopleModal');
      var pBody = document.getElementById('spPeopleBody');
      var rowNames = {main: 'Main', hold: 'Hold', topup: 'Top-ups'};
      var state = null, asked = 0;
      var A = window.SpActions, PER_PAGE = 50;
      var detailsUrl = {!! json_encode(route('salary-payments.people.details')) !!};
      var salaryUrl = {!! json_encode(url('salaries/__ID__')) !!}, canEdit = {!! json_encode((bool) Auth::user()?->canDo('payroll.edit')) !!};
      var canPrint = {!! json_encode((bool) Auth::user()?->canDo('payroll.print')) !!};
      var masterUrl = {!! json_encode(route('salaries.salariesMonthExport')) !!};
      var invoices = null, worked = {};   // loaded after the list (peopleDetails)

      function getJson(url, qs) {
          qs.set('month', month);
          return fetch(url + '?' + qs.toString(), {headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
              .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); });
      }
      function rowTabs(d) { return ['main', 'hold', 'topup'].filter(function (k) { return d.totals.rows[k].staff > 0; }); }

      function openPeople(title, q, only) {
          document.getElementById('spPeopleTitle').textContent = title;
          pBody.textContent = 'Loading…';
          A.open();
          if (window.bootstrap && bootstrap.Modal) { bootstrap.Modal.getOrCreateInstance(pModal).show(); }
          var mine = ++asked;
          getJson(peopleUrl, new URLSearchParams(q || ''))
              .then(function (d) {
                  if (mine !== asked) { return; }   // another list was opened meanwhile
                  var tabs = rowTabs(d);
                  state = {d: d, q: q || '', title: title, tab: tabs.length > 1 ? 'all' : (tabs[0] || 'all'), tabs: tabs, pick: null, search: '', page: 1,
                      f: {state: only || '', priority: '', category: '', invoice: ''}, more: false, groups: !only,
                      show: d.scope.filter === 'paid' ? 'paid' : (d.scope.filter === 'outstanding' ? 'left' : 'all')};
                  A.loaded(d);
                  renderPeople();
                  if (!invoices) { loadInvoices(); }
              })
              .catch(function () { if (mine === asked) { pBody.textContent = 'Could not load the list.'; } });
      }
      // The same list again after an action: the filters, page and scroll stay as they are.
      function reloadPeople() {
          var mine = ++asked;
          getJson(peopleUrl, new URLSearchParams(state.q)).then(function (d) {
              if (mine !== asked) { return; }
              var only = state.tabs.length < 2;   // there was one tab, not one chosen: the guards just held show too
              state.d = d; state.tabs = rowTabs(d);
              if (only || (state.tab !== 'all' && state.tabs.indexOf(state.tab) < 0)) { state.tab = state.tabs.length > 1 ? 'all' : (state.tabs[0] || 'all'); }
              A.loaded(d);
              renderPeople();
          }).catch(function () {});
      }
      function loadInvoices() {
          getJson(detailsUrl, new URLSearchParams('clients=1')).then(function (d) { invoices = d.invoices || {}; if (state) { renderPeople(); } }).catch(function () {});
      }
      // What the guards on screen worked: asked for one page at a time.
      function loadWorked(rows) {
          var ids = rows.filter(function (p) { return p.kind === 'salary' && worked[p.id] === undefined; }).map(function (p) { return p.id; });
          if (!ids.length) { return; }
          ids.forEach(function (id) { worked[id] = null; });
          getJson(detailsUrl, new URLSearchParams({ids: ids.join(',')})).then(function (d) {
              ids.forEach(function (id) {
                  worked[id] = d.worked[id] || '';
                  var c = pBody.querySelector('[data-worked="' + id + '"]');
                  if (c) { c.innerHTML = worked[id]; }
              });
          }).catch(function () { ids.forEach(function (id) { delete worked[id]; }); });
      }
      function invOf(p) { return p.kind === 'topup' ? null : (p.client_id ? ((invoices || {})[p.client_id] || {key: 'inv-none', html: ''}) : {key: 'inv-noclient', html: ''}); }
      // The "Filters" row (SalaryActions::filter does the same for Excel).
      function extra(p) {
          var f = state.f, s = f.state;
          if (s && !(s === 'budget' ? p.budget : (s === 'saved' || s === 'confirmed' ? p.list === s : (s === 'paid' ? p.state === 'paid' || p.state === 'topup_paid' : p.state === s)))) { return false; }
          if (f.priority && !(f.priority === 'flagged' ? p.priority > 0 : p.priority === (f.priority === 'urgent' ? 2 : 1))) { return false; }
          if (f.category && !(f.category === 'none' ? !p.category : p.category === f.category)) { return false; }
          if (f.invoice && (invOf(p) || {key: 'inv-noclient'}).key !== f.invoice) { return false; }
          return true;
      }
      // Pay-first and pay-early guards who are not paid yet come first, as on the Bank and MoMo pages.
      function listed() {
          var rank = function (p) { return p.state === 'paid' || p.kind === 'topup' ? 0 : p.priority; };
          return state.d.people.filter(function (p) { return keep(p); }).map(function (p, i) { return [p, i]; })
              .sort(function (a, b) { return rank(b[0]) - rank(a[0]) || a[1] - b[1]; }).map(function (x) { return x[0]; });
      }

      // ---- One way to show every list: base / paid / outstanding, each with staff and amount.
      function chanKey(p) { return p.channel === 'momo' ? 'momo' : 'b' + (p.bank_id || 0); }
      // A clicked line in a breakdown: a bank, or a field office of Bank or of MoMo staff.
      function picked(p, pk) {
          if (pk.type === 'bank') { return chanKey(p) === pk.key; }
          var office = 'f' + (p.field_id || 0) === pk.key;
          if (pk.type === 'momoOffice') { return office && p.channel === 'momo'; }
          if (pk.type === 'bankOffice') { return office && p.channel === 'bank'; }
          return office;
      }
      function keep(p, ignore) {
          if (ignore !== 'tab' && state.tab !== 'all' && p.row !== state.tab) { return false; }
          if (state.pick && !picked(p, state.pick)) { return false; }
          if (ignore !== 'show' && state.show === 'paid' && Math.abs(p.paid) < 0.005) { return false; }
          if (ignore !== 'show' && state.show === 'left' && Math.abs(p.left) < 0.005) { return false; }
          if (!extra(p)) { return false; }
          if (state.search) {
              var s = state.search.toLowerCase();
              if ((p.name + ' ' + (p.employee_id || '') + ' ' + (p.client || '')).toLowerCase().indexOf(s) < 0) { return false; }
          }
          return true;
      }
      function staffAmt(n, amt) { return '<span class="sp-n">' + n + '</span> · ' + fmt(amt); }
      function rowsLine(t, key) {
          return ['main', 'hold', 'topup'].filter(function (k) { return t.rows[k].staff; })
              .map(function (k) { return rowNames[k] + ' ' + fmt(t.rows[k][key]); }).join(' · ');
      }
      // A breakdown table, the same columns everywhere: Staff, base, Paid (staff · amount), Outstanding (staff · amount).
      function breakdown(cls, title, note, groups, type, all) {
          var L = state.d.labels, pk = state.pick, firstCol = type === 'bank' ? 'Bank' : 'Field office';
          var h = '<div class="sp-bd sp-bd-' + cls + '"><div class="fw-semibold mb-1">' + title + ' <span class="small text-muted fw-normal">· ' + note + '</span></div>'
              + '<div class="table-responsive sp-bd-scroll"><table class="table table-sm"><thead><tr><th>' + firstCol + '</th>'
              + '<th class="num">Staff</th><th class="num">' + L.base + '</th><th class="num">' + L.paid + '<div class="sp-sub">staff · amount</div></th>'
              + '<th class="num">' + L.left + '<div class="sp-sub">staff · amount</div></th>'
              + (all ? '<th class="num">All offices<div class="sp-sub">staff · ' + L.base.toLowerCase() + '</div></th>' : '') + '</tr></thead><tbody>';
          groups.forEach(function (g) {
              var a = all ? all[g.key] : null, on = pk && pk.type === type && pk.key === g.key;
              h += '<tr class="sp-pick' + (on ? ' active' : '') + '" data-type="' + type + '" data-key="' + g.key + '"><td>' + esc(g.name) + '</td>'
                  + '<td class="num">' + g.staff + '</td><td class="num">' + fmt(g.base) + '</td>'
                  + '<td class="num">' + staffAmt(g.paid_staff, g.paid) + '</td>'
                  + '<td class="num ' + (g.left > 0.004 ? 'pos-owed' : '') + '">' + staffAmt(g.left_staff, g.left) + '</td>'
                  + (all ? '<td class="num text-muted">' + (a ? a.staff + ' · ' + fmt(a.base) : '–') + '</td>' : '') + '</tr>';
          });
          if (groups.length > 1) {
              var t = groups.reduce(function (x, g) {
                  ['staff', 'base', 'paid_staff', 'paid', 'left_staff', 'left'].forEach(function (k) { x[k] = (x[k] || 0) + Number(g[k]); }); return x;
              }, {});
              h += '<tr class="table-light fw-semibold sp-total"><td>All</td><td class="num">' + t.staff + '</td><td class="num">' + fmt(t.base) + '</td>'
                  + '<td class="num">' + staffAmt(t.paid_staff, t.paid) + '</td><td class="num">' + staffAmt(t.left_staff, t.left) + '</td>' + (all ? '<td></td>' : '') + '</tr>';
          }
          h += '</tbody></table></div>';
          if (pk && pk.type === type) { h += '<a href="#" class="small d-inline-block mt-1 sp-clear">Show everyone again</a>'; }
          return h + '</div>';
      }

      // The list as it is filtered now, as Excel: the card's own query plus the tab, paid / outstanding, a clicked line and the search.
      function excelUrl() {
          var qs = new URLSearchParams(state.q);
          qs.set('month', month);
          qs.set('title', state.title);
          if (state.tab !== 'all') { qs.set('tab', state.tab); }
          if (state.show !== 'all') { qs.set('show', state.show); }
          if (state.pick) { qs.set('pick_type', state.pick.type); qs.set('pick_key', state.pick.key); }
          if (state.search) { qs.set('search', state.search); }
          Object.keys(state.f).forEach(function (k) { if (state.f[k]) { qs.set(k, state.f[k]); } });
          return peopleExportUrl + '?' + qs.toString();
      }
      // The Master sheet (every pay and deduction column), of this list's channel, office and filters.
      function masterExcelUrl() {
          var qs = new URLSearchParams({month: month}), sc = state.d.scope, pk = state.pick || {};
          var ch = sc.channel || (pk.type === 'momoOffice' || pk.key === 'momo' ? 'momo' : (pk.type === 'bank' || pk.type === 'bankOffice' ? 'bank' : ''));
          var office = pk.type && pk.type !== 'bank' ? pk.key.slice(1) : sc.field;
          if (ch) { qs.set('payment_type', ch === 'momo' ? 'cash' : 'bank'); }
          if (office && office !== 'none' && office !== '0') { qs.set('field_id', office); }
          if (state.f.priority) { qs.set('priority', state.f.priority); }
          if (state.f.category) { qs.set('category', state.f.category); }
          return masterUrl + '?' + qs.toString();
      }
      // The bank's own salary file, of the guards listed now: when the list is one bank (opened from its row, or clicked in "By bank").
      // Not for salaries that clients or creditors paid themselves: no bank pays those.
      function bankFile() {
          var sc = state.d.scope, id = state.pick && state.pick.type === 'bank' ? state.pick.key.slice(1) : sc.bank;
          return id && /^[1-9]\d*$/.test(String(id)) && ['receipt', 'creditor'].indexOf(state.d.run ? state.d.run.key : '') < 0 ? excelUrl() + '&file=bank' : null;
      }
      function select(name, label, options, off) {
          return '<div><label class="form-label small mb-0" for="spF_' + name + '">' + label + '</label><select class="form-select form-select-sm" id="spF_' + name + '" data-f="' + name + '"' + (off ? ' disabled' : '') + '>'
              + options.map(function (o) { return '<option value="' + o[0] + '"' + (state.f[name] === o[0] ? ' selected' : '') + '>' + o[1] + '</option>'; }).join('') + '</select></div>';
      }

      function renderPeople() {
          var d = state.d, run = d.run, L = d.labels, t = d.totals;
          var h = run ? '<div class="small text-muted mb-2">' + esc(run.label) + (run.number > 1 ? ' · carries on from what Payment ' + (run.number - 1) + ' and the ones before left outstanding' : '') + '</div>' : '';

          // Summary: the same three boxes in every list.
          h += '<div class="row g-2 mb-3">'
              + '<div class="col"><div class="border rounded p-2"><div class="small text-muted">' + L.base + '</div><div class="fw-bold">GH₵ ' + fmt(t.base) + '</div><div class="small text-muted"><span class="sp-n">' + t.staff + '</span> staff · ' + rowsLine(t, 'base') + '</div></div></div>'
              + '<div class="col"><div class="border rounded p-2 border-success"><div class="small text-muted">' + L.paid + '</div><div class="fw-bold">GH₵ ' + fmt(t.paid) + '</div><div class="small text-muted"><span class="sp-n">' + t.paid_staff + '</span> staff · ' + rowsLine(t, 'paid') + '</div></div></div>'
              + '<div class="col"><div class="border rounded p-2 bg-light"><div class="small text-muted">' + L.left + '</div><div class="fw-bold">GH₵ ' + fmt(t.left) + '</div><div class="small text-muted"><span class="sp-n">' + t.left_staff + '</span> staff · ' + rowsLine(t, 'left') + '</div></div></div>'
              + '</div>';

          // Breakdowns side by side: Bank staff (by bank, or for one bank by field office) and MoMo staff by field office.
          var parts = [], sc = d.scope, momoAll = d.by_channel_all && d.by_channel_all.momo ? {} : null;
          if (momoAll) { d.by_office_momo.forEach(function (o) { momoAll[o.key] = d.by_channel_all.momo; }); }
          if (d.by_bank.length) {
              parts.push(sc.bank !== null && sc.bank !== undefined
                  ? breakdown('bank', 'Bank · by field office', 'this bank\'s staff in each office; click one to list only them', d.by_office_bank, 'bankOffice', null)
                  : breakdown('bank', 'By bank', 'Bank staff only; click one to list only its staff', d.by_bank, 'bank', null));
          }
          if (d.by_office_momo.length) {
              parts.push(breakdown('momo', 'MoMo · by field office', 'MoMo staff only; click one to list only its staff'
                  + (momoAll ? '; last column: MoMo across all offices' : ''), d.by_office_momo, 'momoOffice', momoAll));
          }
          // The overall view first: every member of staff in the list by field office (Bank and MoMo together).
          // Skipped where it would repeat a table below: a MoMo-only list, or one bank's own offices.
          var oneBank = sc.bank !== null && sc.bank !== undefined, momoOnly = !d.by_bank.length;
          h += '<details class="sp-bds"' + (state.groups ? ' open' : '') + '><summary class="small fw-semibold mb-2">By bank and field office</summary>';
          if (d.by_office.length && !momoOnly && !oneBank) {
              h += breakdown('all', 'By field office', 'everyone, Bank and MoMo; click one to list only its staff', d.by_office, 'office', null);
          }
          if (parts.length) { h += '<div class="row g-3">' + parts.map(function (x) { return '<div class="col-xl-' + (parts.length > 1 ? 6 : 12) + '">' + x + '</div>'; }).join('') + '</div>'; }
          h += '</details>';

          // Filters: main / hold / top-ups, paid / outstanding, search.
          h += '<div class="sp-toolbar d-flex flex-wrap gap-2 align-items-center"><ul class="nav nav-pills nav-sm">';
          (state.tabs.length > 1 ? ['all'].concat(state.tabs) : state.tabs).forEach(function (k) {
              var n = d.people.filter(function (p) { return (k === 'all' || p.row === k) && keep(p, 'tab'); }).length;
              h += '<li class="nav-item"><a href="#" class="nav-link py-1 px-2' + (state.tab === k ? ' active' : '') + '" data-tab="' + k + '">' + (k === 'all' ? 'All' : rowNames[k]) + ' <span class="badge bg-label-secondary">' + n + '</span></a></li>';
          });
          var nf = Object.keys(state.f).filter(function (k) { return state.f[k]; }).length;
          h += '</ul><div class="btn-group btn-group-sm" role="group">'
              + [['all', 'All'], ['paid', L.paid], ['left', L.left]].map(function (o) {
                  return '<button type="button" class="btn ' + (state.show === o[0] ? 'btn-primary' : 'btn-outline-primary') + '" data-show="' + o[0] + '">' + o[1] + '</button>';
              }).join('') + '</div>'
+ '<button type="button" class="btn btn-sm ' + (nf ? 'btn-primary' : 'btn-outline-secondary') + '" id="spMore" aria-expanded="' + state.more + '"><i class="bx bx-filter-alt"></i> Filters' + (nf ? ' (' + nf + ')' : '') + '</button>'
              + '<div class="btn-group btn-group-sm"><a class="btn btn-outline-success" id="spPeopleExcel" href="' + esc(excelUrl()) + '" title="Download this list as Excel, as filtered"><i class="bx bx-spreadsheet"></i> Excel</a>'
              + (canPrint ? '<button type="button" class="btn btn-outline-success dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More downloads"></button><ul class="dropdown-menu">'
                  + (bankFile() ? '<li><a class="dropdown-item" href="' + esc(bankFile()) + '">Salary file for this bank</a></li>' : '')
                  + '<li><a class="dropdown-item" id="spMasterExcel" href="' + esc(masterExcelUrl()) + '">Master sheet, all pay columns</a></li></ul>' : '') + '</div>'
              + '<input type="search" class="form-control form-control-sm ms-auto" style="max-width:14rem" placeholder="Search name, ID, client" id="spPeopleSearch" value="' + esc(state.search) + '"></div>';
          if (state.more) {
              h += '<div class="d-flex flex-wrap gap-2 align-items-end mb-2" id="spFilters">'
                  + select('state', 'Status', [['', 'All'], ['pay', 'To pay'], ['budget', 'In the budget'], ['saved', 'Pay list, saved'], ['confirmed', 'Pay list, confirmed'], ['held', 'On hold'], ['paid', 'Paid']])
                  + select('priority', 'Pay priority', [['', 'All'], ['flagged', 'Pay first and early'], ['urgent', 'Pay first'], ['priority', 'Pay early']])
                  + select('category', 'Client category', [['', 'All'], ['Category A', 'A'], ['Category B', 'B'], ['Category C', 'C'], ['Category D', 'D'], ['none', 'No category']])
                  + select('invoice', 'Client\'s invoice', [['', invoices ? 'All' : 'Loading…'], ['inv-paid', 'Paid'], ['inv-paid_late', 'Paid late'], ['inv-part', 'Part paid'], ['inv-unpaid', 'Unpaid'], ['inv-overdue', 'Overdue'], ['inv-none', 'No invoice'], ['inv-noclient', 'No client']], !invoices)
                  + (nf ? '<a href="#" class="small mb-1" id="spNoFilters">Clear filters</a>' : '') + '</div>';
          }

          // The staff: the same columns in every list, a page at a time. Ticks stay across pages, searches and filters.
          var list = listed();
          var pages = Math.max(1, Math.ceil(list.length / PER_PAGE));
          state.page = Math.min(Math.max(1, state.page), pages);
          var from = (state.page - 1) * PER_PAGE, rows = list.slice(from, from + PER_PAGE);
          var sum = function (k) { return list.reduce(function (a, p) { return a + Number(p[k] || 0); }, 0); };
          var cnt = function (k) { return list.filter(function (p) { return Math.abs(p[k]) >= 0.005; }).length; };
          var nCols = A.any ? 15 : 14;
          if (A.any) { h += '<div class="form-check small mb-1"><input class="form-check-input" type="checkbox" id="spTickAll"><label class="form-check-label" for="spTickAll">Tick all ' + list.filter(A.usable).length + ' in this list</label></div>'; }
          h += '<div class="table-responsive" style="max-height:28rem"><table class="table table-sm mb-0" id="spPeopleTable"><thead><tr>' + (A.any ? '<th></th>' : '')
              + '<th>#</th><th>ID</th><th>Name</th><th>Role</th><th>Status</th><th>Client</th><th>Category</th><th>Shift</th><th>Worked</th><th>Office</th><th>Bank / MoMo</th>'
              + '<th class="num">' + L.base + '</th><th class="num">' + L.paid + '</th><th class="num">' + L.left + '</th></tr></thead><tbody>';
          rows.forEach(function (p, i) {
              var inv = invOf(p), link = p.kind === 'salary' ? salaryUrl.replace('__ID__', p.id) : null;
              h += '<tr>' + (A.any ? '<td>' + (A.usable(p) ? '<input type="checkbox" class="form-check-input sp-tick" value="' + A.key(p) + '" aria-label="Tick ' + esc(p.name) + '">' : '') + '</td>' : '')
                  + '<td class="text-muted">' + (from + i + 1) + '</td><td>' + esc(p.employee_id) + '</td><td>' + (link ? '<a href="' + link + '" target="_blank" rel="noopener" title="Open his salary">' + esc(p.name) + '</a>' : esc(p.name))
                  + (link && canEdit ? ' <a href="' + link + '/edit" target="_blank" rel="noopener" class="text-muted" title="Edit his salary" aria-label="Edit his salary"><i class="bx bx-edit-alt"></i></a>' : '')
                  + (p.priority_html && p.state !== 'paid' ? '<div>' + p.priority_html + '</div>' : '') + '</td>'
                  + '<td>' + esc(p.role || '–') + '</td><td>' + A.chip(p) + (p.no_net ? '<div class="small text-danger">net pay not worked out</div>' : '') + (p.note ? '<div class="small text-muted text-wrap" style="max-width:14rem">' + esc(p.note) + '</div>' : '') + '</td>'
                  + '<td>' + esc(p.client || '–') + (inv && inv.html ? '<div class="text-nowrap">' + inv.html + '</div>' : '') + '</td><td class="text-nowrap">' + esc(p.category || '–') + '</td><td>' + esc(p.shift || '–') + '</td>'
                  + '<td data-worked="' + (p.kind === 'salary' ? p.id : '') + '">' + (p.kind === 'salary' ? (worked[p.id] || '') : '–') + '</td><td>' + esc(p.office) + '</td><td>' + esc(p.bank) + '</td>'
                  + '<td class="num">' + fmt(p.base) + '</td><td class="num">' + fmt(p.paid) + '</td><td class="num ' + (p.left > 0.004 ? 'pos-owed' : '') + '">' + fmt(p.left) + '</td></tr>';
          });
          if (!list.length) { h += '<tr><td colspan="' + nCols + '" class="text-muted">Nobody here.' + (nf ? ' Clear the filters to see everyone.' : '') + '</td></tr>'; }
          h += '</tbody><tfoot><tr class="fw-bold"><td colspan="' + (nCols - 3) + '">' + list.length + ' staff</td><td class="num">' + fmt(sum('base')) + '</td>'
              + '<td class="num">' + staffAmt(cnt('paid'), sum('paid')) + '</td><td class="num">' + staffAmt(cnt('left'), sum('left')) + '</td></tr></tfoot></table></div>';
          if (pages > 1) {
              h += '<div class="d-flex justify-content-end align-items-center gap-2 small mt-2" id="spPager"><span>' + (from + 1) + '–' + (from + rows.length) + ' of ' + list.length + '</span>'
                  + '<button type="button" class="btn btn-sm btn-outline-secondary" data-page="' + (state.page - 1) + '"' + (state.page === 1 ? ' disabled' : '') + '>Previous</button>'
                  + '<button type="button" class="btn btn-sm btn-outline-secondary" data-page="' + (state.page + 1) + '"' + (state.page === pages ? ' disabled' : '') + '>Next</button></div>';
          }
          pBody.innerHTML = h;
          loadWorked(rows);
          A.painted();

          var go = function (change) { change(); state.page = 1; renderPeople(); };
          pBody.querySelector('details.sp-bds').addEventListener('toggle', function (e) { state.groups = e.target.open; });
          pBody.querySelectorAll('[data-page]').forEach(function (b) { b.addEventListener('click', function () { state.page = Number(b.dataset.page); renderPeople(); }); });
          pBody.querySelectorAll('[data-f]').forEach(function (x) { x.addEventListener('change', function () { go(function () { state.f[x.dataset.f] = x.value; }); }); });
          document.getElementById('spMore').addEventListener('click', function () { state.more = !state.more; renderPeople(); });
          var no = document.getElementById('spNoFilters');
          if (no) { no.addEventListener('click', function (e) { e.preventDefault(); go(function () { Object.keys(state.f).forEach(function (k) { state.f[k] = ''; }); }); }); }

          pBody.querySelectorAll('[data-tab]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); go(function () { state.tab = a.dataset.tab; }); }); });
          pBody.querySelectorAll('[data-show]').forEach(function (a) { a.addEventListener('click', function () { go(function () { state.show = a.dataset.show; }); }); });
          pBody.querySelectorAll('tr.sp-pick').forEach(function (tr) {
              tr.addEventListener('click', function () {
                  var same = state.pick && state.pick.type === tr.dataset.type && state.pick.key === tr.dataset.key;
                  state.pick = same ? null : {type: tr.dataset.type, key: tr.dataset.key}; state.page = 1; renderPeople();
              });
          });
          pBody.querySelectorAll('.sp-clear').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); go(function () { state.pick = null; }); }); });
          var se = document.getElementById('spPeopleSearch');
          se.addEventListener('input', function () { state.search = se.value; state.page = 1; var pos = se.selectionStart; renderPeople(); var n = document.getElementById('spPeopleSearch'); n.focus(); n.setSelectionRange(pos, pos); });
      }

      A.setup({body: pBody, reload: reloadPeople, list: listed, shown: function (p) { return keep(p); },
          listUrl: {!! json_encode(url('salary-payments/__RUN__/pay-list')) !!}, canDecide: {!! json_encode(\App\Support\PayList::canDecide(Auth::user())) !!}});
      // The cards and the report behind the list show the new figures once it is closed.
      pModal.addEventListener('hidden.bs.modal', function () { if (A.changed()) { location.reload(); } });

      // ---- Payments: one open at a time; #payment-N opens that one; the address follows the open payment.
      (function () {
          var m = location.hash.match(/^#payment-(\d+)$/);
          if (m) {
              var btn = document.querySelector('.pc-sum[data-hash="payment-' + m[1] + '"]');
              if (btn && window.bootstrap) {
                  bootstrap.Collapse.getOrCreateInstance(document.querySelector(btn.dataset.bsTarget), {parent: '#pcList', toggle: false}).show();
                  setTimeout(function () { btn.scrollIntoView({block: 'start', behavior: 'smooth'}); }, 250);
              }
          }
          document.querySelectorAll('#pcList .collapse').forEach(function (c) {
              c.addEventListener('shown.bs.collapse', function () {
                  var b = document.querySelector('.pc-sum[data-bs-target="#' + c.id + '"]');
                  if (b && history.replaceState) { history.replaceState(null, '', '#' + b.dataset.hash); }
              });
          });
      })();

      // ---- Report tables: closed until clicked; each remembers being left open (this browser only).
      document.querySelectorAll('.sp-fold').forEach(function (c) {
          var key = 'sp-fold-' + c.id;
          try {
              if (localStorage.getItem(key) === '1' && window.bootstrap) {
                  bootstrap.Collapse.getOrCreateInstance(c, {toggle: false}).show();
              }
          } catch (e) {}
          c.addEventListener('shown.bs.collapse', function () { try { localStorage.setItem(key, '1'); } catch (e) {} });
          c.addEventListener('hidden.bs.collapse', function () { try { localStorage.removeItem(key); } catch (e) {} });
      });

      document.querySelectorAll('.sp-open').forEach(function (a) {
          a.addEventListener('click', function (e) { e.preventDefault(); openPeople(a.dataset.title, a.dataset.q, a.dataset.state); });
      });

      var start = document.getElementById('spStart');
      if (start) {
          start.addEventListener('submit', function (e) {
              if (start.dataset.confirm && !confirm(start.dataset.confirm)) { e.preventDefault(); }
          });
      }

      var all = document.getElementById('spDiffAll');
      if (all) {
          all.addEventListener('change', function () {
              document.querySelectorAll('.sp-diff').forEach(function (c) { c.checked = all.checked; });
          });
      }
      var form = document.getElementById('spDiffForm');
      if (form) {
          form.addEventListener('submit', function (e) {
              if (!form.querySelector('.sp-diff:checked')) { e.preventDefault(); alert('Select the salaries whose difference you are paying.'); return; }
              if (!confirm(form.dataset.confirm)) { e.preventDefault(); }
          });
      }
  })();
  </script>
  @endsection
</x-hr-dashboard>

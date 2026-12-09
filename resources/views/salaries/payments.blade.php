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
      #spPeopleModal .chan { cursor: pointer; }
      #spPeopleModal .chan.active td { background: #eef2ff; font-weight: 600; }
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
              <div class="text-muted small" style="max-width:56rem">
                  What each payment paid, per office, and what is still owed. Paid amounts are fixed when paid;
                  total salaries are always the <strong>current</strong> nets (top-ups included), so a salary changed after it was paid shows below as a difference.
              </div>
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

      @include('salaries._balance_alerts')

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
                  <div class="small text-muted">in {{ $r['runs']->count() }} {{ $r['runs']->count() === 1 ? 'payment' : 'payments' }}{{ collect($cols)->firstWhere('key', 'before') ? ' + before runs' : '' }}</div>
                  <div class="split"><span>Main salaries <strong>{{ $money($sp['main']['paid'] + $sp['hold']['paid']) }}</strong></span><br><span>Top-ups <strong>{{ $money($sp['topup']['paid']) }}</strong></span></div>
              </a>
          </div>
          <div class="col-xl col-md-4 col-6">
              <a class="sp-metric sp-open" data-title="Outstanding · {{ $month->format('F Y') }}" data-q="filter=outstanding">
                  <span class="go"><i class="bx bx-list-ul"></i></span>
                  <div class="label">Outstanding</div><div class="v {{ $t['outstanding'] < 0 ? 'neg' : '' }}">{{ $money($t['outstanding']) }}</div>
                  <div class="small text-muted">breakdown below</div>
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
          <div class="col-xl col-md-4 col-6"><div class="sp-metric"><div class="label">Changed after payment</div><div class="v">{{ $r['changed']->count() }}</div><div class="small text-muted">{{ $money($b['owed_after_change']) }} owed · {{ $money(abs($b['overpaid_after_change'])) }} overpaid</div></div></div>
      </div>

      {{-- Payments of the month --}}
      <div class="card sp-card mb-3">
          <div class="card-header d-flex justify-content-between align-items-center">
              <span>Payments</span>
              @if(Auth::user()?->canDo('banking.create'))
                  <div class="d-flex gap-1">
                      @foreach(\App\Support\SalaryFunding::CHANNELS as $ck => $cl)
                          <a href="{{ route('salary-funding.create', ['month' => $month->format('Y-m'), 'channel' => $ck]) }}" class="btn btn-sm btn-primary"><i class="bx bx-wallet"></i> Fund {{ $cl }} salaries</a>
                      @endforeach
                  </div>
              @endif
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
                                      <div><div class="lbl">{{ $cd['reserve'] ? 'Released back' : 'Returned' }}</div><div class="val">{{ $money($cd['back']) }}</div><div class="sub">{{ $cd['reserve'] ? 'never left the account' : 'to the accounts' }}</div></div>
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
                              <div class="pc-actions">
                              @php $plN = \App\Support\PayList::listed($run); @endphp
                              <a href="{{ route('pay-list.show', $run->id) }}" class="btn btn-sm btn-outline-primary"><i class="bx bx-list-ul"></i> Pay list · {{ $plN['saved']['n'] }} saved · {{ $plN['confirmed']['n'] }} confirmed</a>
                              @if($canManage)
                                      <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#spEdit{{ $run->id }}"><i class="bx bx-edit"></i> Edit</button>
                                      @if($run->status === 'open')
                                          <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#spClose{{ $run->id }}"><i class="bx bx-lock"></i> Close payment</button>
                                      @endif
                              @endif
                              </div>
                              @if($canManage)
                                  @if($run->status === 'open')
                                      <form method="POST" action="{{ route('salary-payments.close', $run->id) }}" class="collapse mt-2 border rounded p-2 pc-form" id="spClose{{ $run->id }}"
                                            onsubmit="return confirm('Close Payment {{ $run->number }}? What it paid can no longer be unapproved.')">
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
          <button type="button" class="card-header sp-fold-head collapsed" data-bs-toggle="collapse" data-bs-target="#foldReport" aria-expanded="false">
              <i class="bx bx-chevron-right pc-chev"></i> Payment report
              <span class="sp-fold-figs">Total salaries <strong>{{ $money($t['owed']) }}</strong> · Outstanding: Bank <strong>{{ $money($t['channels']['bank']['outstanding']) }}</strong> · MoMo <strong>{{ $money($t['channels']['momo']['outstanding']) }}</strong> · All <strong>{{ $money($t['outstanding']) }}</strong></span>
          </button>
          <div class="collapse sp-fold" id="foldReport">
          <div class="small text-muted px-3 pt-2">Bank salaries by bank, MoMo salaries by field office. Click a staff count for who is in it, a payment or paid amount for that payment carried on from the ones before (brought forward, paid, outstanding).</div>
          <div class="table-responsive">
              <table class="table table-sm table-bordered sp-table mb-0" id="spReport">
                  <thead>
                      <tr>
                          <th class="sticky-col">Bank / office</th>
                          <th class="num">Staff</th>
                          <th class="num">Total salaries</th>
                          @foreach($cols as $c)
                              <th class="num paycol"><a class="ppl sp-open" data-title="{{ $c['run'] ? \App\Support\PaymentRuns::label($c['run']) : 'Approved before payment runs' }} · all offices" data-q="run={{ $c['key'] }}">{{ $c['label'] }}{{ $c['run'] && \App\Support\SalaryFunding::channelLabel($c['run']) !== '' ? ' · ' . \App\Support\SalaryFunding::channelLabel($c['run']) : '' }}</a><div class="small fw-normal">{{ $c['date'] ?? '' }}</div></th>
                              <th class="num bal">Balance</th>
                          @endforeach
                          <th class="num">Total paid</th>
                          <th class="num">Outstanding</th>
                      </tr>
                  </thead>
                  @php
                      $sections = ['bank' => ['Bank salaries', 'by the staff\'s bank'], 'momo' => ['MoMo salaries', 'by field office']];
                      // The drill-down for a row: Bank rows are one bank, MoMo rows one field office.
                      $rowQ = fn ($row) => $row['channel'] === 'bank'
                          ? 'channel=bank&bank=' . ($row['bank_id'] ?? 'none') . '&row=' . $row['row']
                          : 'channel=momo&field=' . ($row['field_id'] ?? 'none') . '&row=' . $row['row'];
                      $rowTitle = fn ($row) => ($row['channel'] === 'bank' ? 'Bank · ' : 'MoMo · ') . $row['office'] . ' · ' . ($rowName($row) === $row['office'] ? 'Main' : $rowName($row));
                      $nCols = 5 + 2 * count($cols);
                  @endphp
                  @if(! $r['rows'])
                      <tbody><tr><td colspan="{{ $nCols }}" class="text-muted">No salaries for {{ $month->format('F Y') }}.</td></tr></tbody>
                  @endif
                  @foreach($sections as $ch => [$secName, $secBy])
                      @php $secRows = collect($r['rows'])->where('channel', $ch); $ct = $t['channels'][$ch]; @endphp
                      @continue($secRows->isEmpty())
                      <tbody>
                          <tr class="sec"><td class="sticky-col" colspan="3">{{ $secName }} <span class="small">· {{ $secBy }}</span></td><td colspan="{{ $nCols - 3 }}"></td></tr>
                          @foreach($secRows as $row)
                              <tr class="r-{{ $row['row'] }}">
                                  <td class="sticky-col">{{ $rowName($row) }}</td>
                                  <td class="num">@if($row['staff'])<a class="ppl sp-open" data-title="{{ $rowTitle($row) }}" data-q="{{ $rowQ($row) }}">{{ number_format($row['staff']) }}</a>@else 0 @endif</td>
                                  <td class="num">{{ $money($row['owed']) }}</td>
                                  @foreach($cols as $c)
                                      @php $p = $row['paid'][$c['key']] ?? 0; @endphp
                                      <td class="num">
                                          @if(abs($p) >= 0.005)
                                              <a class="ppl sp-open" data-q="run={{ $c['key'] }}&{{ $rowQ($row) }}" data-title="{{ $rowTitle($row) }} · {{ $c['label'] }}">{{ $money($p) }}</a>
                                          @else
                                              <span class="text-muted">–</span>
                                          @endif
                                      </td>
                                      <td class="num bal {{ $row['balance'][$c['key']] < 0 ? 'neg' : '' }}">{{ $money($row['balance'][$c['key']]) }}</td>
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
                                  <td class="num"><a class="ppl sp-open" data-title="{{ $secName }} · {{ $c['label'] }}" data-q="run={{ $c['key'] }}&channel={{ $ch }}">{{ $money($ct['paid'][$c['key']] ?? 0) }}</a></td>
                                  <td class="num bal {{ ($ct['balance'][$c['key']] ?? 0) < 0 ? 'neg' : '' }}">{{ $money($ct['balance'][$c['key']] ?? 0) }}</td>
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
                              <td class="num"><a class="ppl sp-open" data-title="{{ $c['label'] }} · Bank and MoMo" data-q="run={{ $c['key'] }}">{{ $money($t['paid'][$c['key']] ?? 0) }}</a></td>
                              <td class="num bal">{{ $money($t['balance'][$c['key']] ?? 0) }}</td>
                          @endforeach
                          <td class="num">{{ $money($t['paid_total']) }}</td>
                          <td class="num">{{ $money($t['outstanding']) }}</td>
                      </tr>
                      @if($r['funds'])
                          <tr>
                              <td class="sticky-col">Funds released</td><td></td><td></td>
                              @foreach($cols as $c)
                                  <td class="num">{{ isset($r['funds'][$c['key']]) ? $money($r['funds'][$c['key']]['released']) : '' }}</td><td></td>
                              @endforeach
                              <td></td><td></td>
                          </tr>
                          <tr>
                              <td class="sticky-col">Variance (released − paid)</td><td></td><td></td>
                              @foreach($cols as $c)
                                  @php $f = $r['funds'][$c['key']] ?? null; @endphp
                                  <td class="num {{ $f && $f['difference'] < 0 ? 'neg' : '' }}">{{ $f ? $money($f['difference']) : '' }}</td><td></td>
                              @endforeach
                              <td></td><td></td>
                          </tr>
                      @endif
                  </tfoot>
              </table>
          </div>
          </div>
      </div>

      <div class="row g-3 mb-3">
          <div class="col-12">
              <div class="card sp-card">
                  <button type="button" class="card-header sp-fold-head collapsed" data-bs-toggle="collapse" data-bs-target="#foldOutstanding" aria-expanded="false">
                      <i class="bx bx-chevron-right pc-chev"></i> Where the outstanding is
                      <span class="sp-fold-figs">Outstanding <strong>{{ $money($t['outstanding']) }}</strong> · not yet paid {{ $money($b['not_paid']) }} · on hold {{ $money($b['held']) }} · top-ups {{ $money($b['topups']) }}</span>
                  </button>
                  <div class="collapse sp-fold" id="foldOutstanding">
                  <table class="table table-sm mb-0 sp-table" id="spBreakdown">
                      <tr><td>Not yet paid (pending)</td><td class="num">{{ $money($b['not_paid']) }}</td></tr>
                      <tr><td>On hold</td><td class="num">{{ $money($b['held']) }}</td></tr>
                      <tr><td>Top-ups not yet paid</td><td class="num">{{ $money($b['topups']) }}</td></tr>
                      <tr><td>Owed: net went up after payment</td><td class="num">{{ $money($b['owed_after_change']) }}</td></tr>
                      <tr><td>Overpaid: net went down after payment</td><td class="num {{ $b['overpaid_after_change'] < 0 ? 'neg' : '' }}">{{ $money($b['overpaid_after_change']) }}</td></tr>
                      @if(abs($b['other']) >= 0.01)
                          <tr><td>Other</td><td class="num">{{ $money($b['other']) }}</td></tr>
                      @endif
                      <tr class="fw-bold"><td>Outstanding</td><td class="num">{{ $money($t['outstanding']) }}</td></tr>
                  </table>
                  </div>
              </div>
          </div>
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
                                      <th>Employee</th><th>Office</th><th>Status</th><th class="num">Paid</th><th class="num">Net now</th><th class="num">Difference</th>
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
                                              <td>{{ $c->employee_name ?? 'Unknown' }} <span class="text-muted small">#{{ $c->id }}</span></td>
                                              <td>{{ $c->field_name }}</td>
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
          </div>
      </div>
  </div>
  @endsection

  @section('scripts')
  <script>
  (function () {
      var month = {!! json_encode($ym) !!};
      var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
      var fmt = function (n) { return Number(n).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}); };

      // ---- People behind a number: cards, staff counts, field offices.
      var peopleUrl = {!! json_encode(route('salary-payments.people')) !!};
      var pModal = document.getElementById('spPeopleModal');
      var pBody = document.getElementById('spPeopleBody');
      var rowNames = {main: 'Main', hold: 'Hold', topup: 'Top-ups'};
      var state = null;

      function openPeople(title, q) {
          document.getElementById('spPeopleTitle').textContent = title;
          pBody.textContent = 'Loading…';
          if (window.bootstrap && bootstrap.Modal) { bootstrap.Modal.getOrCreateInstance(pModal).show(); }
          var qs = new URLSearchParams(q || '');
          qs.set('month', month);
          fetch(peopleUrl + '?' + qs.toString(), {headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
              .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
              .then(function (d) {
                  var tabs = ['main', 'hold', 'topup'].filter(function (k) { return d.rows[k].staff > 0; });
                  state = {d: d, filter: qs.get('filter'), tab: tabs[0] || 'main', tabs: tabs, chan: null, search: '', show: 'all'};
                  renderPeople();
              })
              .catch(function () { pBody.textContent = 'Could not load the list.'; });
      }

      function chanMatch(p, c) {
          if (!c) { return true; }
          return c === 'momo' ? p.channel === 'momo' : (p.channel === 'bank' && String(p.bank_id || 0) === c);
      }
      function showMatch(p) {
          if (state.show === 'paid') { return Math.abs(p.paid_in) >= 0.005; }
          if (state.show === 'left') { return Math.abs(p.outstanding_after) >= 0.005; }
          return true;
      }
      function split(b) {
          var parts = [];
          if (b.main && b.hold) { parts.push('main ' + fmt(b.main)); }
          if (b.hold && (b.main || b.topup)) { parts.push('hold ' + fmt(b.hold)); }
          if (b.topup && (b.main || b.hold)) { parts.push('top-ups ' + fmt(b.topup)); }
          return parts.length ? '<div class="small text-muted">' + parts.join(' · ') + '</div>' : '';
      }
      function box(label, value, sub, cls) {
          return '<div class="col"><div class="border rounded p-2 ' + (cls || '') + '"><div class="small text-muted">' + label + '</div><div class="fw-bold">' + value + '</div>'
              + (sub ? '<div class="small text-muted">' + sub + '</div>' : '') + '</div></div>';
      }

      function renderPeople() {
          var d = state.d, run = d.run, t = d.totals, money = state.filter === 'paid' ? 'paid' : (state.filter === 'outstanding' ? 'outstanding' : 'net');
          var h = '';

          // Summary
          if (run) {
              var rowsLine = function (key) {
                  return ['main', 'hold', 'topup'].filter(function (k) { return d.rows[k].staff; })
                      .map(function (k) { return rowNames[k] + ' ' + fmt(d.rows[k][key]); }).join(' · ');
              };
              h += '<div class="small text-muted mb-2">' + esc(run.label) + (run.number > 1 ? ' · carries on from what Payment ' + (run.number - 1) + ' and the ones before left outstanding' : '') + '</div>';
              h += '<div class="row g-2 mb-3">'
                  + box(run.number > 0 ? 'Brought forward' : 'Owed', 'GH₵ ' + fmt(t.brought_forward), t.staff + ' staff · ' + rowsLine('brought_forward'))
                  + box('Paid in this payment', 'GH₵ ' + fmt(t.paid_in), t.paid_staff + ' staff · ' + rowsLine('paid_in'), 'border-success')
                  + box('Outstanding after', 'GH₵ ' + fmt(t.outstanding_after), rowsLine('outstanding_after'), 'bg-light')
                  + '</div>';
          } else {
              h += '<div class="row g-2 mb-3">';
              ['main', 'hold', 'topup'].forEach(function (k) {
                  var r = d.rows[k];
                  if (!r.staff) { return; }
                  h += box(rowNames[k], r.staff + ' · GH₵ ' + fmt(r.net), state.filter ? (state.filter === 'paid' ? 'paid ' + fmt(r.paid) : 'outstanding ' + fmt(r.outstanding)) : '');
              });
              h += box('All', d.count + ' · GH₵ ' + fmt(d.net), state.filter ? (state.filter === 'paid' ? 'paid ' + fmt(d.paid) : 'outstanding ' + fmt(d.outstanding)) : '', 'bg-light') + '</div>';
          }

          // One bank: which field offices its staff are in.
          if (d.offices) {
              h += '<div class="fw-semibold mb-1">By field office <span class="small text-muted fw-normal">· this bank\'s staff in each office</span></div>'
                  + '<div class="table-responsive"><table class="table table-sm mb-3"><thead><tr><th>Field office</th><th class="num">Staff</th>'
                  + (run ? '<th class="num">' + (run.number > 0 ? 'Brought fwd' : 'Owed') + '</th><th class="num">Paid</th><th class="num">Outstanding</th>' : '<th class="num">Net</th>')
                  + '</tr></thead><tbody>';
              d.offices.forEach(function (o) {
                  h += '<tr><td>' + esc(o.name) + (run ? '' : split(o)) + '</td><td class="num">' + o.staff + '</td>'
                      + (run ? '<td class="num">' + fmt(o.brought_forward) + '</td><td class="num">' + fmt(o.paid_in) + '</td><td class="num">' + fmt(o.outstanding_after) + '</td>'
                             : '<td class="num">' + fmt(o.net) + '</td>') + '</tr>';
              });
              h += '</tbody></table></div>';
          }

          // Banks and MoMo: this list, and (for one office) the same bank across all offices.
          if (!d.offices) {
          var c = d.channels, all = d.channels_all, allBank = {};
          if (all) { all.banks.forEach(function (b) { allBank[String(b.bank_id || 0)] = b; }); }
          var allCell = function (a) {
              if (!all) { return ''; }
              if (!a) { return '<td class="num text-muted">–</td>'; }
              return '<td class="num text-muted">' + a.staff + ' · ' + fmt(run ? a.paid_in : a.net) + (run ? '<div class="small">of ' + fmt(a.brought_forward) + '</div>' : '') + '</td>';
          };
          var line = function (key, label, b, a, strong) {
              var cells = run
                  ? '<td class="num">' + b.staff + '</td><td class="num">' + fmt(b.brought_forward) + '</td><td class="num">' + fmt(b.paid_in) + '</td><td class="num">' + fmt(b.outstanding_after) + '</td>'
                  : '<td class="num">' + b.staff + '</td><td class="num">' + fmt(b.net) + '</td>';
              return '<tr class="' + (key !== null ? 'chan' : 'table-light') + (state.chan === key ? ' active' : '') + '"' + (key !== null ? ' data-chan="' + key + '"' : '') + '><td>'
                  + (strong ? '<strong>' + esc(label) + '</strong>' : esc(label)) + (run ? '' : split(b)) + '</td>' + cells + (key === null && all ? '<td></td>' : allCell(a)) + '</tr>';
          };
          h += '<div class="fw-semibold mb-1">How they are paid <span class="small text-muted fw-normal">· click a bank or MoMo to list only its staff'
              + (all ? '; the last column is that bank across all offices' : '') + '</span></div>'
              + '<div class="table-responsive"><table class="table table-sm mb-3"><thead><tr><th>Bank / MoMo</th><th class="num">Staff</th>'
              + (run ? '<th class="num">' + (run.number > 0 ? 'Brought fwd' : 'Owed') + '</th><th class="num">Paid</th><th class="num">Outstanding</th>' : '<th class="num">Net</th>')
              + (all ? '<th class="num">All offices' + (run ? ' (staff · paid)' : ' (staff · net)') + '</th>' : '') + '</tr></thead><tbody>';
          c.banks.forEach(function (b) { var k = String(b.bank_id || 0); h += line(k, b.name, b, allBank[k], false); });
          if (c.banks.length) { h += line(null, 'All banks', c.bank_total, null, false); }
          h += line('momo', 'MoMo', c.momo, all ? all.momo : null, true);
          h += '</tbody></table></div>' + (state.chan ? '<a href="#" class="small d-inline-block mb-2" id="spChanAll">Show every bank and MoMo</a>' : '');
          }

          // The people
          h += '<div class="d-flex flex-wrap gap-2 align-items-center mb-2"><ul class="nav nav-pills nav-sm">';
          state.tabs.forEach(function (k) {
              var n = d.people.filter(function (p) { return p.row === k && chanMatch(p, state.chan) && (!run || showMatch(p)); }).length;
              h += '<li class="nav-item"><a href="#" class="nav-link py-1 px-2' + (state.tab === k ? ' active' : '') + '" data-tab="' + k + '">' + rowNames[k] + ' <span class="badge bg-label-secondary">' + n + '</span></a></li>';
          });
          h += '</ul>';
          if (run) {
              h += '<div class="btn-group btn-group-sm" role="group">'
                  + [['all', 'All'], ['paid', 'Paid in this payment'], ['left', 'Still outstanding']].map(function (o) {
                      return '<button type="button" class="btn ' + (state.show === o[0] ? 'btn-primary' : 'btn-outline-primary') + '" data-show="' + o[0] + '">' + o[1] + '</button>';
                  }).join('') + '</div>';
          }
          h += '<input type="search" class="form-control form-control-sm ms-auto" style="max-width:14rem" placeholder="Search name, ID, client" id="spPeopleSearch" value="' + esc(state.search) + '"></div>';
          var list = d.people.filter(function (p) {
              if (p.row !== state.tab || !chanMatch(p, state.chan) || (run && !showMatch(p))) { return false; }
              if (!state.search) { return true; }
              var s = state.search.toLowerCase();
              return (p.name + ' ' + (p.employee_id || '') + ' ' + (p.client || '')).toLowerCase().indexOf(s) >= 0;
          });
          var sum = function (k) { return list.reduce(function (a, p) { return a + Number(p[k] || 0); }, 0); };
          var extra = run ? [[run.number > 0 ? 'Brought fwd' : 'Owed', 'brought_forward'], ['Paid', 'paid_in'], ['Outstanding', 'outstanding_after']]
              : (state.filter ? [[state.filter === 'paid' ? 'Paid' : 'Outstanding', money]] : []);
          h += '<div class="table-responsive" style="max-height:28rem"><table class="table table-sm table-striped mb-0" id="spPeopleTable"><thead><tr>'
              + '<th>ID</th><th>Name</th><th>Client</th><th>Shift</th><th>Bank / MoMo</th><th class="num">Net</th>'
              + extra.map(function (e) { return '<th class="num">' + e[0] + '</th>'; }).join('') + '</tr></thead><tbody>';
          list.forEach(function (p) {
              h += '<tr><td>' + esc(p.employee_id) + '</td><td>' + esc(p.name)
                  + (p.row === 'hold' ? ' <span class="badge bg-label-warning">' + esc(p.status) + '</span>' : '') + '</td><td>' + esc(p.client || '–') + '</td><td>' + esc(p.shift || '–')
                  + '</td><td>' + esc(p.bank) + '</td><td class="num">' + fmt(p.net) + '</td>'
                  + extra.map(function (e) { return '<td class="num">' + fmt(p[e[1]]) + '</td>'; }).join('') + '</tr>';
          });
          if (!list.length) { h += '<tr><td colspan="9" class="text-muted">Nobody here.</td></tr>'; }
          h += '</tbody><tfoot><tr class="fw-bold"><td colspan="5">' + list.length + ' staff</td><td class="num">' + fmt(sum('net')) + '</td>'
              + extra.map(function (e) { return '<td class="num">' + fmt(sum(e[1])) + '</td>'; }).join('') + '</tr></tfoot></table></div>';
          pBody.innerHTML = h;

          pBody.querySelectorAll('[data-tab]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); state.tab = a.dataset.tab; renderPeople(); }); });
          pBody.querySelectorAll('[data-show]').forEach(function (a) { a.addEventListener('click', function () { state.show = a.dataset.show; renderPeople(); }); });
          pBody.querySelectorAll('tr.chan').forEach(function (tr) { tr.addEventListener('click', function () { state.chan = state.chan === tr.dataset.chan ? null : tr.dataset.chan; renderPeople(); }); });
          var allLink = document.getElementById('spChanAll');
          if (allLink) { allLink.addEventListener('click', function (e) { e.preventDefault(); state.chan = null; renderPeople(); }); }
          var se = document.getElementById('spPeopleSearch');
          se.addEventListener('input', function () { state.search = se.value; var pos = se.selectionStart; renderPeople(); var n = document.getElementById('spPeopleSearch'); n.focus(); n.setSelectionRange(pos, pos); });
      }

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
          a.addEventListener('click', function (e) { e.preventDefault(); openPeople(a.dataset.title, a.dataset.q); });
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

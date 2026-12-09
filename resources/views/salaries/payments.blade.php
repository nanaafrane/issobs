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
      a.sp-metric { display: block; color: inherit; cursor: pointer; transition: border-color .15s, box-shadow .15s; }
      a.sp-metric:hover { border-color: #696cff; box-shadow: 0 0 0 3px rgba(105,108,255,.12); }
      a.sp-metric .go { float: right; color: #9ca3af; font-size: .8rem; }
      .sp-metric .split { font-size: .78rem; color: #4b5563; border-top: 1px dashed #e5e7eb; margin-top: .35rem; padding-top: .3rem; }
      .sp-metric .split span { white-space: nowrap; }
      .sp-metric.hold .v { color: #b45309; }
      .sp-table a.ppl { color: inherit; text-decoration: underline dotted; cursor: pointer; }
      #spOffices a.office { font-weight: 600; cursor: pointer; }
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
              @php $oRun = \App\Support\SalaryFunding::openRun($month, $ck); $oFunded = \App\Support\SalaryFunding::isFunded($oRun); @endphp
              <div class="alert {{ $oFunded ? 'alert-success' : 'alert-secondary' }} py-2 small mb-0 flex-fill">
                  <i class="bx {{ $oFunded ? 'bx-radio-circle-marked' : 'bx-radio-circle' }}"></i> <strong>{{ $cl }}:</strong>
                  @if($oFunded)
                      approvals go into <strong>{{ \App\Support\PaymentRuns::label($oRun) }}</strong> · GH₵ {{ number_format(\App\Support\SalaryFunding::left($oRun), 2) }} left to approve.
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
                      <span>Top-ups <strong>{{ $money($sp['topup']['owed']) }}</strong></span>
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
              <div class="small text-muted mb-2">A payment starts when salaries are funded (one per channel): money is reserved in the salary bank(s), or moved into the MoMo wallet and reserved there. It leaves the account as salaries are approved on the pay list; what is not used is released at close.</div>
              @if($r['runs']->isEmpty())
                  <div class="text-muted small">No payments yet for {{ $month->format('F Y') }}.{{ collect($cols)->firstWhere('key', 'before') ? ' Salaries approved before payments were tracked are shown as "Before payment runs".' : '' }}</div>
              @else
                  <div class="d-flex flex-wrap gap-2">
                      @foreach($r['runs'] as $run)
                          @php
                              $paid = $t['paid'][(string) $run->id] ?? 0; $f = $r['funds'][(string) $run->id] ?? null;
                              $funded = \App\Support\SalaryFunding::isFunded($run);
                              $fIn = $funded ? \App\Support\SalaryFunding::funded($run) : 0; $fLeft = $funded ? \App\Support\SalaryFunding::left($run) : 0;
                              $fLines = $funded ? \App\Support\SalaryFunding::lines($run) : collect();
                              $reserve = $funded && \App\Support\SalaryFunding::isReserve($run);
                          @endphp
                          <div class="sp-run {{ $run->status === 'open' ? 'open' : '' }}" data-run="{{ $run->id }}">
                              <div class="d-flex justify-content-between gap-2">
                                  <strong>Payment {{ $run->number }}{{ ! empty($run->channel) ? ' · ' . \App\Support\SalaryFunding::CHANNELS[$run->channel] : '' }}</strong>
                                  <span class="badge {{ $run->status === 'open' ? 'bg-success' : 'bg-secondary' }}">{{ $run->status === 'open' ? 'Open' : 'Closed' }}</span>
                              </div>
                              <div class="small text-muted">{{ \Carbon\Carbon::parse($run->run_date)->format('d M Y') }}{{ $run->auto_opened ? ' · started by an approval' : '' }}</div>
                              @if($funded)
                                  @if($reserve)
                                      @php $fRes = $fLines->where('reserve', true); $fAll = $fRes->sum('amount'); @endphp
                                      <div class="small mt-1">Reserved <strong>{{ $money($fAll) }}</strong> · Paid out <strong>{{ $money($fRes->sum('used')) }}</strong> · {{ $run->status === 'open' ? 'Left' : 'Released' }} <strong class="{{ $fLeft < 0 ? 'neg' : '' }}">{{ $money($run->status === 'open' ? $fLeft : $fRes->sum('returned')) }}</strong></div>
                                  @else
                                      <div class="small mt-1">Funded <strong>{{ $money($fIn) }}</strong> · Paid <strong>{{ $money($paid) }}</strong> · Left <strong class="{{ $fLeft < 0 ? 'neg' : '' }}">{{ $money($fLeft) }}</strong></div>
                                  @endif
                                  <div class="progress my-1" style="height:6px"><div class="progress-bar {{ $fLeft < 0 ? 'bg-danger' : 'bg-success' }}" style="width:{{ $fIn > 0 ? min(100, $paid / $fIn * 100) : 0 }}%"></div></div>
                                  @foreach($fLines as $fl)
                                      @php
                                          $flWhat = match (true) {
                                              $fl->kind === 'carry' => $fl->reference,
                                              $fl->method === 'bank' && ! empty($fl->reserve) => $fl->bank_name,
                                              $fl->method === 'bank' => 'Paid from ' . $fl->bank_name,
                                              $fl->method === 'momo' && ! empty($fl->source_name) && $fl->source_name !== $fl->bank_name => $fl->source_name . ' → ' . $fl->bank_name,
                                              $fl->method === 'momo' => $fl->bank_name . ' (already in wallet)',
                                              default => $fl->bank_name . ' · ' . $fl->method,
                                          } . ($fl->kind !== 'carry' && $fl->reference ? ' #' . $fl->reference : '');
                                      @endphp
                                      <div class="small text-muted">{{ $flWhat }}: {{ ! empty($fl->reserve) ? 'reserved ' : '' }}{{ $money($fl->amount) }}{{ ! empty($fl->reserve) ? ' · paid out ' . $money($fl->used) : '' }}{{ (float) $fl->returned > 0 ? ' (' . $money($fl->returned) . (! empty($fl->reserve) ? ' released' : ' returned') . ')' : '' }}
                                          @if(! empty($fl->account_transfer_id))<a href="{{ route('money.transfers.show', $fl->account_transfer_id) }}" class="ms-1">transfer</a>@endif
                                          @if($fl->account_payment_id)<a href="{{ route('money.payments.show', $fl->account_payment_id) }}" class="ms-1">view</a>@endif</div>
                                  @endforeach
                                  @if($run->status === 'closed' && ! $reserve && (float) ($run->returned ?? 0) > 0)<div class="small">Returned to accounts: <strong>{{ $money($run->returned) }}</strong></div>@endif
                                  @if($run->bank_reported !== null)
                                      @php $bDiff = round((float) $run->bank_reported - $paid, 2); @endphp
                                      <div class="small">Bank statement <strong>{{ $money($run->bank_reported) }}</strong> ·
                                          @if(abs($bDiff) < 0.005)<span class="text-success">agrees</span>@else<span class="neg">differs by {{ $money($bDiff) }}</span>@endif</div>
                                      @if($run->bank_note)<div class="small text-muted">{{ $run->bank_note }}</div>@endif
                                  @endif
                                  @if($run->status === 'closed' && (float) ($run->carried_out ?? 0) > 0)<div class="small">Carried to the next payment: <strong>{{ $money($run->carried_out) }}</strong></div>@endif
                              @else
                                  <div class="small">Paid <strong>{{ $money($paid) }}</strong>@if(! empty($run->channel)) <span class="text-danger">· not funded</span>@endif</div>
                              @endif
                              @if($f && ! $funded)
                                  <div class="small">Released {{ $money($f['released']) }} · <span class="{{ $f['difference'] < 0 ? 'neg' : '' }}">variance {{ $money($f['difference']) }}</span></div>
                              @endif
                              @if($run->reference)
                                  <div class="small text-muted">Ref: {{ $run->reference }}</div>
                              @endif
                              @if($run->notes)
                                  <div class="small text-muted">{{ $run->notes }}</div>
                              @endif
                              @php $plN = \App\Support\PayList::listed($run); @endphp
                              <a href="{{ route('pay-list.show', $run->id) }}" class="btn btn-sm btn-outline-primary py-0 mt-2 w-100">Pay list · {{ $plN['saved']['n'] }} saved · {{ $plN['confirmed']['n'] }} confirmed</a>
                              @if($canManage)
                                  <div class="d-flex gap-1 mt-2">
                                      <button type="button" class="btn btn-xs btn-sm btn-outline-secondary py-0" data-bs-toggle="collapse" data-bs-target="#spEdit{{ $run->id }}">Edit</button>
                                      @if($run->status === 'open')
                                          <button type="button" class="btn btn-sm btn-outline-danger py-0" data-bs-toggle="collapse" data-bs-target="#spClose{{ $run->id }}">Close</button>
                                      @endif
                                  </div>
                                  @if($run->status === 'open')
                                      <form method="POST" action="{{ route('salary-payments.close', $run->id) }}" class="collapse mt-2 border rounded p-2" id="spClose{{ $run->id }}"
                                            onsubmit="return confirm('Close Payment {{ $run->number }}? What it paid can no longer be unapproved.')">
                                          @csrf
                                          @if($reserve)
                                              @if($fLeft > 0.004)
                                                  <div class="small mb-1"><strong>{{ $money($fLeft) }}</strong> still reserved is released. It never left {{ $fLines->where('reserve', true)->pluck('bank_name')->unique()->implode(', ') }}.</div>
                                              @else
                                                  <div class="small mb-1">Nothing is left reserved.</div>
                                              @endif
                                              @if($run->channel === 'bank')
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
                                  <form method="POST" action="{{ route('salary-payments.update', $run->id) }}" class="collapse mt-2" id="spEdit{{ $run->id }}">
                                      @csrf @method('PUT')
                                      <input type="date" name="run_date" class="form-control form-control-sm mb-1" value="{{ \Carbon\Carbon::parse($run->run_date)->toDateString() }}" required>
                                      <input type="number" step="0.01" min="0" name="funds_released" class="form-control form-control-sm mb-1" value="{{ $run->funds_released }}" placeholder="Funds released">
                                      <input type="text" name="reference" maxlength="120" class="form-control form-control-sm mb-1" value="{{ $run->reference }}" placeholder="Reference">
                                      <input type="text" name="notes" maxlength="255" class="form-control form-control-sm mb-1" value="{{ $run->notes }}" placeholder="Notes">
                                      <button class="btn btn-sm btn-primary w-100" type="submit">Save</button>
                                  </form>
                              @endif
                          </div>
                      @endforeach
                  </div>
              @endif
          </div>
      </div>

      {{-- Every field office: people and nets, main and hold --}}
      <div class="card sp-card mb-3">
          <div class="card-header">By field office <span class="small text-muted fw-normal">· click an office to see its staff and how much goes through each bank and MoMo</span></div>
          <div class="table-responsive">
              <table class="table table-sm table-hover sp-table mb-0" id="spOffices">
                  <thead>
                      <tr>
                          <th>Office</th>
                          <th class="num">Main staff</th><th class="num">Main net</th>
                          <th class="num">Hold staff</th><th class="num">Hold net</th>
                          <th class="num">Top-ups</th>
                          <th class="num">Total staff</th><th class="num">Total salaries</th>
                          <th class="num">Paid</th><th class="num">Outstanding</th>
                      </tr>
                  </thead>
                  <tbody>
                      @forelse($r['offices'] as $o)
                          @php $oq = 'field=' . ($o['field_id'] ?? 'none'); $oTotal = $o['main']['owed'] + $o['hold']['owed'] + $o['topup']['owed']; @endphp
                          <tr>
                              <td><a class="office sp-open" data-title="{{ $o['office'] }} · {{ $month->format('F Y') }}" data-q="{{ $oq }}">{{ $o['office'] }}</a></td>
                              <td class="num"><a class="ppl sp-open" data-title="{{ $o['office'] }} · Main" data-q="{{ $oq }}&row=main">{{ number_format($o['main']['staff']) }}</a></td>
                              <td class="num">{{ $money($o['main']['owed']) }}</td>
                              <td class="num">@if($o['hold']['staff'])<a class="ppl sp-open" data-title="{{ $o['office'] }} · Hold" data-q="{{ $oq }}&row=hold">{{ number_format($o['hold']['staff']) }}</a>@else<span class="text-muted">0</span>@endif</td>
                              <td class="num {{ $o['hold']['owed'] > 0 ? 'pos-owed' : '' }}">{{ $money($o['hold']['owed']) }}</td>
                              <td class="num">{{ $o['topup']['owed'] > 0 ? $money($o['topup']['owed']) : '–' }}</td>
                              <td class="num">{{ number_format($o['main']['staff'] + $o['hold']['staff']) }}</td>
                              <td class="num fw-semibold">{{ $money($oTotal) }}</td>
                              <td class="num">{{ $money($o['paid']) }}</td>
                              <td class="num {{ $o['outstanding'] < 0 ? 'neg' : ($o['outstanding'] > 0 ? 'pos-owed' : '') }}">{{ $money($o['outstanding']) }}</td>
                          </tr>
                      @empty
                          <tr><td colspan="10" class="text-muted">No salaries for {{ $month->format('F Y') }}.</td></tr>
                      @endforelse
                  </tbody>
                  @if($r['offices'])
                      <tfoot>
                          <tr>
                              <td>All offices</td>
                              <td class="num">{{ number_format($sp['main']['staff']) }}</td><td class="num">{{ $money($sp['main']['owed']) }}</td>
                              <td class="num">{{ number_format($sp['hold']['staff']) }}</td><td class="num">{{ $money($sp['hold']['owed']) }}</td>
                              <td class="num">{{ $money($sp['topup']['owed']) }}</td>
                              <td class="num">{{ number_format($sp['main']['staff'] + $sp['hold']['staff']) }}</td>
                              <td class="num">{{ $money($t['owed']) }}</td>
                              <td class="num">{{ $money($t['paid_total']) }}</td><td class="num">{{ $money($t['outstanding']) }}</td>
                          </tr>
                      </tfoot>
                  @endif
              </table>
          </div>
      </div>

      {{-- The report, in the layout of the old sheet --}}
      <div class="card sp-card mb-3">
          <div class="card-header">Payment report <span class="small text-muted fw-normal">· click a paid amount to see who it was</span></div>
          <div class="table-responsive">
              <table class="table table-sm table-bordered sp-table mb-0" id="spReport">
                  <thead>
                      <tr>
                          <th class="sticky-col">Office</th>
                          <th class="num">Staff</th>
                          <th class="num">Total salaries</th>
                          @foreach($cols as $c)
                              <th class="num paycol">{{ $c['label'] }}<div class="small fw-normal">{{ $c['date'] ?? '' }}</div></th>
                              <th class="num bal">Balance</th>
                          @endforeach
                          <th class="num">Total paid</th>
                          <th class="num">Outstanding</th>
                      </tr>
                  </thead>
                  <tbody>
                      @forelse($r['rows'] as $row)
                          <tr class="r-{{ $row['row'] }}">
                              <td class="sticky-col">{{ $rowName($row) }}</td>
                              <td class="num">@if($row['staff'])<a class="ppl sp-open" data-title="{{ $row['office'] }} · {{ $rowName($row) === $row['office'] ? 'Main' : $rowName($row) }}" data-q="field={{ $row['field_id'] ?? 'none' }}&row={{ $row['row'] }}">{{ number_format($row['staff']) }}</a>@else 0 @endif</td>
                              <td class="num">{{ $money($row['owed']) }}</td>
                              @foreach($cols as $c)
                                  @php $p = $row['paid'][$c['key']] ?? 0; @endphp
                                  <td class="num">
                                      @if(abs($p) >= 0.005)
                                          <a class="cell" data-run="{{ $c['key'] }}" data-field="{{ $row['field_id'] }}" data-row="{{ $row['row'] }}"
                                             data-title="{{ $row['office'] }} · {{ $rowName($row) === $row['office'] ? 'Main' : $rowName($row) }} · {{ $c['label'] }}">{{ $money($p) }}</a>
                                      @else
                                          <span class="text-muted">–</span>
                                      @endif
                                  </td>
                                  <td class="num bal {{ $row['balance'][$c['key']] < 0 ? 'neg' : '' }}">{{ $money($row['balance'][$c['key']]) }}</td>
                              @endforeach
                              <td class="num">{{ $money($row['paid_total']) }}</td>
                              <td class="num {{ $row['outstanding'] < 0 ? 'neg' : ($row['outstanding'] > 0 ? 'pos-owed' : '') }}">{{ $money($row['outstanding']) }}</td>
                          </tr>
                      @empty
                          <tr><td colspan="{{ 5 + 2 * count($cols) }}" class="text-muted">No salaries for {{ $month->format('F Y') }}.</td></tr>
                      @endforelse
                  </tbody>
                  <tfoot>
                      <tr>
                          <td class="sticky-col">Total</td>
                          <td class="num">{{ number_format(collect($r['rows'])->sum('staff')) }}</td>
                          <td class="num">{{ $money($t['owed']) }}</td>
                          @foreach($cols as $c)
                              <td class="num">{{ $money($t['paid'][$c['key']] ?? 0) }}</td>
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

      <div class="row g-3 mb-3">
          <div class="col-lg-4">
              <div class="card sp-card h-100">
                  <div class="card-header">Where the outstanding is</div>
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
          <div class="col-lg-8">
              <div class="card sp-card h-100">
                  <div class="card-header d-flex justify-content-between align-items-center">
                      <span>Changed after payment</span>
                      <span class="small text-muted fw-normal">net now vs what was paid</span>
                  </div>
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

  <div class="modal fade" id="spCellModal" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-dialog-scrollable">
          <div class="modal-content">
              <div class="modal-header"><h5 class="modal-title" id="spCellTitle">Paid</h5>
                  <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
              <div class="modal-body" id="spCellBody">Loading…</div>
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
      var cellUrl = {!! json_encode(route('salary-payments.cell')) !!};
      var month = {!! json_encode($ym) !!};
      var modalEl = document.getElementById('spCellModal');
      var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
      var fmt = function (n) { return Number(n).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}); };
      var kinds = {salary: '', topup: 'top-up', difference: 'difference'};

      document.querySelectorAll('#spReport a.cell').forEach(function (a) {
          a.addEventListener('click', function () {
              document.getElementById('spCellTitle').textContent = a.dataset.title;
              var body = document.getElementById('spCellBody');
              body.textContent = 'Loading…';
              if (window.bootstrap && bootstrap.Modal) { bootstrap.Modal.getOrCreateInstance(modalEl).show(); }
              var qs = new URLSearchParams({month: month, run: a.dataset.run, field: a.dataset.field || '', row: a.dataset.row});
              fetch(cellUrl + '?' + qs.toString(), {headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
                  .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
                  .then(function (d) {
                      var html = '<div class="small text-muted mb-2">' + d.count + ' paid · ' + fmt(d.total) + '</div><table class="table table-sm"><tbody>';
                      d.people.forEach(function (p) {
                          html += '<tr><td>' + esc(p.name) + (kinds[p.kind] ? ' <span class="badge bg-label-warning">' + esc(kinds[p.kind]) + '</span>' : '')
                              + '</td><td class="text-end">' + fmt(p.amount) + '</td></tr>';
                      });
                      body.innerHTML = html + '</tbody></table>';
                  })
                  .catch(function () { body.textContent = 'Could not load the list.'; });
          });
      });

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
                  state = {d: d, filter: qs.get('filter'), tab: tabs[0] || 'main', tabs: tabs, chan: null, search: ''};
                  renderPeople();
              })
              .catch(function () { pBody.textContent = 'Could not load the list.'; });
      }

      function split(b) {
          var parts = [];
          if (b.main && b.hold) { parts.push('main ' + fmt(b.main)); }
          if (b.hold && (b.main || b.topup)) { parts.push('hold ' + fmt(b.hold)); }
          if (b.topup && (b.main || b.hold)) { parts.push('top-ups ' + fmt(b.topup)); }
          return parts.length ? '<div class="small text-muted">' + parts.join(' · ') + '</div>' : '';
      }

      function chanMatch(p, c) {
          if (!c) { return true; }
          return c === 'momo' ? p.channel === 'momo' : (p.channel === 'bank' && String(p.bank_id || 0) === c);
      }

      function renderPeople() {
          var d = state.d, money = state.filter === 'paid' ? 'paid' : (state.filter === 'outstanding' ? 'outstanding' : 'net');
          var h = '<div class="row g-2 mb-3">';
          ['main', 'hold', 'topup'].forEach(function (k) {
              var r = d.rows[k];
              if (!r.staff) { return; }
              h += '<div class="col"><div class="border rounded p-2"><div class="small text-muted">' + rowNames[k] + '</div><div class="fw-bold">'
                  + r.staff + ' · GH₵ ' + fmt(r.net) + '</div>'
                  + (state.filter ? '<div class="small text-muted">' + (state.filter === 'paid' ? 'paid ' + fmt(r.paid) : 'outstanding ' + fmt(r.outstanding)) + '</div>' : '')
                  + '</div></div>';
          });
          h += '<div class="col"><div class="border rounded p-2 bg-light"><div class="small text-muted">All</div><div class="fw-bold">' + d.count + ' · GH₵ ' + fmt(d.net) + '</div>'
              + (state.filter ? '<div class="small text-muted">' + (state.filter === 'paid' ? 'paid ' + fmt(d.paid) : 'outstanding ' + fmt(d.outstanding)) + '</div>' : '') + '</div></div></div>';

          // Banks and MoMo for this list (only the people in it, e.g. one field office).
          var c = d.channels;
          h += '<div class="row g-3"><div class="col-lg-4"><div class="fw-semibold mb-1">How they are paid <span class="small text-muted fw-normal">· click to filter</span></div>'
              + '<table class="table table-sm mb-3"><thead><tr><th>Bank / MoMo</th><th class="num">Staff</th><th class="num">Net</th></tr></thead><tbody>';
          c.banks.forEach(function (b) {
              var key = String(b.bank_id || 0);
              h += '<tr class="chan' + (state.chan === key ? ' active' : '') + '" data-chan="' + key + '"><td>' + esc(b.name)
                  + split(b)
                  + '</td><td class="num">' + b.staff + '</td><td class="num">' + fmt(b.net) + '</td></tr>';
          });
          if (c.banks.length) {
              h += '<tr class="table-light"><td>All banks</td><td class="num">' + c.bank_total.staff + '</td><td class="num">' + fmt(c.bank_total.net) + '</td></tr>';
          }
          h += '<tr class="chan' + (state.chan === 'momo' ? ' active' : '') + '" data-chan="momo"><td><strong>MoMo</strong>'
              + split(c.momo)
              + '</td><td class="num">' + c.momo.staff + '</td><td class="num">' + fmt(c.momo.net) + '</td></tr>';
          h += '</tbody></table>' + (state.chan ? '<a href="#" class="small" id="spChanAll">Show every bank and MoMo</a>' : '') + '</div>';

          // The people.
          h += '<div class="col-lg-8"><div class="d-flex flex-wrap gap-2 align-items-center mb-2"><ul class="nav nav-pills nav-sm">';
          state.tabs.forEach(function (k) {
              var n = d.people.filter(function (p) { return p.row === k && chanMatch(p, state.chan); }).length;
              h += '<li class="nav-item"><a href="#" class="nav-link py-1 px-2' + (state.tab === k ? ' active' : '') + '" data-tab="' + k + '">' + rowNames[k] + ' <span class="badge bg-label-secondary">' + n + '</span></a></li>';
          });
          h += '</ul><input type="search" class="form-control form-control-sm ms-auto" style="max-width:14rem" placeholder="Search name, ID, client" id="spPeopleSearch" value="' + esc(state.search) + '"></div>';
          var list = d.people.filter(function (p) {
              if (p.row !== state.tab || !chanMatch(p, state.chan)) { return false; }
              if (!state.search) { return true; }
              var s = state.search.toLowerCase();
              return (p.name + ' ' + (p.employee_id || '') + ' ' + (p.client || '')).toLowerCase().indexOf(s) >= 0;
          });
          var tot = list.reduce(function (a, p) { return a + Number(p[money]); }, 0);
          h += '<div class="table-responsive" style="max-height:28rem"><table class="table table-sm table-striped mb-0" id="spPeopleTable"><thead><tr>'
              + '<th>ID</th><th>Name</th><th>Client</th><th>Shift</th><th>Bank / MoMo</th><th class="num">Net</th>'
              + (state.filter ? '<th class="num">' + (state.filter === 'paid' ? 'Paid' : 'Outstanding') + '</th>' : '') + '</tr></thead><tbody>';
          list.forEach(function (p) {
              h += '<tr><td>' + esc(p.employee_id) + '</td><td>' + esc(p.name)
                  + (p.row === 'hold' ? ' <span class="badge bg-label-warning">' + esc(p.status) + '</span>' : '') + '</td><td>' + esc(p.client || '–') + '</td><td>' + esc(p.shift || '–')
                  + '</td><td>' + esc(p.bank) + '</td><td class="num">' + fmt(p.net) + '</td>'
                  + (state.filter ? '<td class="num">' + fmt(p[money]) + '</td>' : '') + '</tr>';
          });
          if (!list.length) { h += '<tr><td colspan="7" class="text-muted">Nobody here.</td></tr>'; }
          h += '</tbody><tfoot><tr class="fw-bold"><td colspan="' + (state.filter ? 6 : 5) + '">' + list.length + ' staff</td><td class="num">' + fmt(tot) + '</td></tr></tfoot></table></div></div></div>';
          pBody.innerHTML = h;

          pBody.querySelectorAll('[data-tab]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); state.tab = a.dataset.tab; renderPeople(); }); });
          pBody.querySelectorAll('tr.chan').forEach(function (tr) { tr.addEventListener('click', function () { state.chan = state.chan === tr.dataset.chan ? null : tr.dataset.chan; renderPeople(); }); });
          var all = document.getElementById('spChanAll');
          if (all) { all.addEventListener('click', function (e) { e.preventDefault(); state.chan = null; renderPeople(); }); }
          var se = document.getElementById('spPeopleSearch');
          se.addEventListener('input', function () { state.search = se.value; var pos = se.selectionStart; renderPeople(); var n = document.getElementById('spPeopleSearch'); n.focus(); n.setSelectionRange(pos, pos); });
      }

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

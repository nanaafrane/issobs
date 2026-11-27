@use('App\Support\Dashboards\Fmt')
@php
  $a = $d['accounts'];
  $h = $d['hr'];
  $o = $d['operations'];
  $pct = fn ($v) => $v === null ? '—' : Fmt::pct($v);
@endphp
<x-sales-dashboard>

  @section('side_nav')
    @include('dashboards.nav.' . $nav)
  @endsection

  @section('css')
    @include('dashboards._styles')
    <style>
      .dash .section-title { font-size: .78rem; font-weight: 700; color: var(--ink-3); text-transform: uppercase; letter-spacing: .05em; margin: 1.25rem 0 .6rem; }
      .dash .report-tile h6 { margin: 0 0 .35rem; font-weight: 700; }
      .dash .report-tile ul { list-style: none; margin: 0; padding: 0; }
      .dash .report-tile li { padding: .2rem 0; }
      .dash .report-tile .scope { font-size: .75rem; color: var(--ink-3); }
    </style>
  @endsection

  @section('content')
  <div class="container-xxl flex-grow-1 container-p-y dash">
    @include('dashboards._header', ['title' => 'Executive dashboard'])

    @if($d['pay_lists'])
      <div class="panel h-auto mb-3">
        <div class="panel-h"><h6>Pay lists waiting for you</h6><span class="hint">Confirm and approve salaries</span></div>
        <div class="panel-b">
          <table class="dt">
            <thead><tr><th>Payment</th><th class="num">Saved</th><th class="num">Confirmed</th><th class="num">Amount</th><th></th></tr></thead>
            <tbody>
              @foreach($d['pay_lists'] as $pl)
                <tr>
                  <td>{{ $pl['label'] }}</td>
                  <td class="num">{{ Fmt::int($pl['saved']) }}</td>
                  <td class="num">{{ Fmt::int($pl['confirmed']) }}</td>
                  <td class="num">{{ Fmt::money($pl['amount']) }}</td>
                  <td class="num"><a href="{{ $pl['url'] }}" class="btn btn-sm btn-primary py-0">Open pay list</a></td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    @endif

    @if($a)
      <div class="section-title">Money</div>
      <div class="row g-3">
        <div class="col-xl-3 col-md-6">
          @include('dashboards._kpi', ['label' => 'Invoiced', 'value' => Fmt::short($a['invoiced']), 'title' => Fmt::money($a['invoiced']),
            'delta' => Fmt::delta($a['invoiced'], $a['invoiced_prev'], $ctx->previousLabel()), 'note' => Fmt::int($a['invoiced_count']) . ' invoices · ' . $a['invoiced_months']])
        </div>
        <div class="col-xl-3 col-md-6">
          @include('dashboards._kpi', ['label' => 'Collected', 'value' => Fmt::short($a['collected']), 'title' => Fmt::money($a['collected']),
            'delta' => Fmt::delta($a['collected'], $a['collected_prev'], $ctx->previousLabel()),
            'note' => 'Collection rate ' . $pct($a['collection_rate'])])
        </div>
        <div class="col-xl-3 col-md-6">
          @include('dashboards._kpi', ['label' => 'Owed by clients', 'value' => Fmt::short($a['receivable']), 'title' => Fmt::money($a['receivable']),
            'note' => ($a['debtor_days'] !== null ? $a['debtor_days'] . ' debtor days · ' : '') . Fmt::short($a['overdue_90'] ?? 0) . ' over 90 days',
            'status' => ($a['overdue_90'] ?? 0) > 0 ? 'warn' : null, 'statusText' => 'Overdue balances'])
        </div>
        <div class="col-xl-3 col-md-6">
          @include('dashboards._kpi', ['label' => 'Expenses', 'value' => Fmt::short($a['expenses']), 'title' => Fmt::money($a['expenses']),
            'delta' => Fmt::delta($a['expenses'], $a['expenses_prev'], $ctx->previousLabel()), 'upIsGood' => false,
            'note' => Fmt::short($a['expenses_pending']) . ' pending (' . Fmt::int($a['expenses_pending_count']) . ')'])
        </div>
      </div>
    @endif

    @if($h)
      <div class="section-title">People</div>
      <div class="row g-3">
        <div class="col-xl-3 col-md-6">
          @include('dashboards._kpi', ['label' => 'Headcount', 'value' => Fmt::int($h['closing']), 'neutral' => true,
            'delta' => ['text' => ($h['net'] > 0 ? '+' : '') . $h['net'] . ' in the period', 'dir' => $h['net'] > 0 ? 'up' : ($h['net'] < 0 ? 'down' : 'flat')],
            'note' => 'From ' . Fmt::int($h['opening'])])
        </div>
        <div class="col-xl-3 col-md-6">
          @include('dashboards._kpi', ['label' => 'Hired', 'value' => Fmt::int($h['hires'] + $h['reinstated']), 'note' => Fmt::int($h['reinstated']) . ' re-instated'])
        </div>
        <div class="col-xl-3 col-md-6">
          @include('dashboards._kpi', ['label' => 'Left', 'value' => Fmt::int($h['terminated']), 'note' => Fmt::int($h['early_leavers']) . ' within 3 months of joining'])
        </div>
        <div class="col-xl-3 col-md-6">
          @include('dashboards._kpi', ['label' => 'Turnover', 'value' => $pct($h['turnover']),
            'status' => $h['turnover'] === null ? null : ($h['turnover'] <= 2 ? 'good' : ($h['turnover'] <= 4 ? 'warn' : 'bad')),
            'statusText' => $h['turnover'] === null ? null : ($h['turnover'] <= 2 ? 'Low' : ($h['turnover'] <= 4 ? 'Watch' : 'High')),
            'note' => Fmt::int($h['pending']) . ' changes waiting for approval'])
        </div>
      </div>
    @endif

    @if($o)
      <div class="section-title">Operations</div>
      <div class="row g-3">
        <div class="col-xl-3 col-md-6">
          @include('dashboards._kpi', ['label' => 'Active guards', 'value' => Fmt::int($o['active_guards']), 'note' => Fmt::int($o['unposted']) . ' not posted to a client'])
        </div>
        <div class="col-xl-3 col-md-6">
          @include('dashboards._kpi', ['label' => 'Post coverage', 'value' => $pct($o['coverage']),
            'status' => $o['coverage'] === null ? null : ($o['coverage'] >= 98 ? 'good' : ($o['coverage'] >= 90 ? 'warn' : 'bad')),
            'statusText' => Fmt::int($o['clients_short']) . ' clients short',
            'note' => Fmt::int($o['uncovered_days']) . ' uncovered guard-days'])
        </div>
        <div class="col-xl-3 col-md-6">
          @include('dashboards._kpi', ['label' => 'Absence', 'value' => $pct($o['absence_rate']), 'upIsGood' => false,
            'note' => Fmt::int($o['absent']) . ' absent of ' . Fmt::int($o['worked'] + $o['absent']) . ' shifts'])
        </div>
        <div class="col-xl-3 col-md-6">
          @include('dashboards._kpi', ['label' => 'Overtime', 'value' => Fmt::short($o['overtime_amount']), 'title' => Fmt::money($o['overtime_amount']),
            'delta' => Fmt::delta($o['overtime_count'], $o['overtime_prev'], $ctx->previousLabel()), 'upIsGood' => false,
            'note' => Fmt::int($o['overtime_count']) . ' entries'])
        </div>
      </div>
    @endif

    <div class="section-title">Reports</div>
    @if(! $d['reports'])
      <div class="panel h-auto"><div class="panel-b pt-3 text-muted">You have no reports yet. Ask an HR Manager or System user.</div></div>
    @else
      <div class="row g-3">
        @foreach($d['reports'] as $tile)
          <div class="col-xl-3 col-md-4 col-sm-6">
            <div class="panel report-tile"><div class="panel-b pt-3">
              <h6>{{ $tile['label'] }}</h6>
              <div class="scope mb-2">{{ $tile['scope'] }}</div>
              @if($tile['links'])
                <ul>
                  @foreach($tile['links'] as [$label, $url])
                    <li><a href="{{ $url }}"><i class="bx bx-bar-chart-alt-2"></i> {{ $label }}</a></li>
                  @endforeach
                </ul>
              @else
                <span class="text-muted small">No report page yet</span>
              @endif
            </div></div>
          </div>
        @endforeach
      </div>
    @endif
  </div>
  @endsection

</x-sales-dashboard>

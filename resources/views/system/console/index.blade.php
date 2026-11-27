<x-hr-dashboard>
  @section('side_nav')
    @include('system.console._nav')
  @endsection

  @section('content')
  <div class="container-xxl flex-grow-1 container-p-y">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
      <h3 class="text-info mb-0"><i class="bx bx-pulse"></i> System console</h3>
      <div class="d-flex gap-2">
        @foreach($boards as $b)
          <a class="btn btn-sm btn-outline-primary" href="{{ route('dashboard.show', ['board' => $b]) }}">{{ \App\Support\Dashboards\DashboardContext::LABELS[$b] }} dashboard</a>
        @endforeach
      </div>
    </div>
    @include('system.console._messages')

    <div class="row g-3 mb-3">
      <div class="col-md-3"><div class="card card-body h-100">
        <span class="text-muted small text-uppercase">Users</span><h3 class="mb-1">{{ number_format($counts['users']) }}</h3>
        <div class="small text-muted">@foreach($counts['by_department'] as $name => $n){{ $name }} {{ $n }}@if(! $loop->last) · @endif @endforeach</div>
      </div></div>
      <div class="col-md-3"><div class="card card-body h-100">
        <span class="text-muted small text-uppercase">Tables</span><h3 class="mb-1">{{ $counts['tables'] }}</h3>
        <a class="small" href="{{ route('system.tables') }}">Browse all data →</a>
      </div></div>
      <div class="col-md-3"><div class="card card-body h-100">
        <span class="text-muted small text-uppercase">Failed jobs</span>
        <h3 class="mb-1 {{ $failedJobsCount ? 'text-danger' : '' }}">{{ number_format($failedJobsCount) }}</h3>
        @if($failedJobsCount)<a class="small" href="{{ route('system.browse', 'failed_jobs') }}">See them →</a>@else<span class="small text-muted">None</span>@endif
      </div></div>
      <div class="col-md-3"><div class="card card-body h-100">
        <span class="text-muted small text-uppercase">Access checks</span>
        <h3 class="mb-1">{{ ucfirst($access['mode']) }}</h3>
        <div class="small text-muted">
          Enforced: {{ $access['enforce'] ? implode(', ', $access['enforce']) : 'no modules' }}{{ $access['enforce_roles'] ? ' · roles: ' . implode(', ', $access['enforce_roles']) : '' }}<br>
          Last 7 days: {{ number_format((int) ($access['denials']->logged ?? 0)) }} logged, {{ number_format((int) ($access['denials']->refused ?? 0)) }} refused
        </div>
      </div></div>
    </div>

    <div class="row g-3">
      <div class="col-lg-7">
        <div class="card mb-3">
          <h6 class="card-header d-flex justify-content-between">Recent errors <span class="text-muted small">storage/logs</span></h6>
          <div class="table-responsive">
            <table class="table table-sm mb-0">
              @forelse($logErrors as $e)
                <tr>
                  <td class="small text-nowrap text-muted">{{ \Illuminate\Support\Str::limit($e['at'], 19, '') }}</td>
                  <td><span class="badge bg-label-danger">{{ $e['level'] }}</span></td>
                  <td class="small text-break">{{ $e['message'] }}</td>
                </tr>
              @empty
                <tr><td class="text-muted small p-3">No errors logged recently.</td></tr>
              @endforelse
            </table>
          </div>
        </div>

        <div class="card">
          <h6 class="card-header d-flex justify-content-between">Latest data changes <a class="small" href="{{ route('system.changes') }}">Change log →</a></h6>
          <div class="table-responsive">
            <table class="table table-sm mb-0">
              @forelse($dataChanges as $c)
                <tr>
                  <td class="small text-nowrap text-muted">{{ $c->created_at?->format('d M H:i') }}</td>
                  <td class="small">{{ $c->user?->name ?? '—' }}</td>
                  <td class="small"><span class="badge bg-label-secondary">{{ $c->action }}</span>
                    @if($c->table_name) {{ $c->table_name }} #{{ $c->row_key }} @else {{ $c->row_key }} @endif</td>
                  <td class="small text-muted">{{ \Illuminate\Support\Str::limit($c->reason, 60) }}</td>
                </tr>
              @empty
                <tr><td class="text-muted small p-3">No changes made in the console yet.</td></tr>
              @endforelse
            </table>
          </div>
        </div>
      </div>

      <div class="col-lg-5">
        <div class="card mb-3">
          <h6 class="card-header">Application</h6>
          <table class="table table-sm mb-0">
            @foreach($app as $label => $value)
              <tr><td class="small text-muted">{{ $label }}</td>
                <td class="small fw-semibold {{ $label === 'Debug mode' && $value === 'ON' && $app['Environment'] === 'production' ? 'text-danger' : '' }}">
                  {{ $value }}@if($label === 'Debug mode' && $value === 'ON' && $app['Environment'] === 'production') — turn off in production (APP_DEBUG=false)@endif
                </td></tr>
            @endforeach
          </table>
        </div>

        @if($failedJobs->isNotEmpty())
          <div class="card mb-3">
            <h6 class="card-header">Failed jobs</h6>
            <table class="table table-sm mb-0">
              @foreach($failedJobs as $j)
                <tr><td class="small text-muted text-nowrap">{{ $j->failed_at }}</td><td class="small text-break">{{ \Illuminate\Support\Str::limit(strtok((string) $j->exception, "\n"), 140) }}</td></tr>
              @endforeach
            </table>
          </div>
        @endif

        <div class="card">
          <h6 class="card-header d-flex justify-content-between">Permission changes <a class="small" href="{{ route('access.index') }}">Access →</a></h6>
          <table class="table table-sm mb-0">
            @forelse($permissionChanges as $p)
              <tr><td class="small text-muted text-nowrap">{{ $p->created_at?->format('d M H:i') }}</td>
                <td class="small">{{ \App\Models\User::find($p->changed_by)?->name ?? '—' }} changed {{ $p->subject_type }}
                  {{ $p->subject_type === 'role' ? \App\Models\Role::find($p->subject_id)?->name : \App\Models\User::find($p->subject_id)?->name }}</td></tr>
            @empty
              <tr><td class="text-muted small p-3">None yet.</td></tr>
            @endforelse
          </table>
        </div>
      </div>
    </div>
  </div>
  @endsection
</x-hr-dashboard>

<x-hr-dashboard>
  @section('side_nav')
    @include('system.console._nav')
  @endsection

  @section('content')
  <div class="container-xxl flex-grow-1 container-p-y">
    <h3 class="text-info mb-3"><i class="bx bx-wrench"></i> Maintenance</h3>
    @include('system.console._messages')

    @can('system.maintenance')
    <div class="row g-3 mb-3">
      @foreach($actions as $action => $label)
        <div class="col-md-6">
          <form method="POST" action="{{ route('system.maintenance.run') }}" class="card card-body h-100">
            @csrf
            <input type="hidden" name="action" value="{{ $action }}">
            <h6 class="mb-1">{{ $label }}</h6>
            <p class="small text-muted mb-2">
              @switch($action)
                @case('clear_cache') After a deploy or a change to .env, when pages show old settings. @break
                @case('sync_permissions') After config/modules.php changes: adds new permissions, removes old ones. Grants are kept. @break
                @case('reseed_role') Replaces the role's permissions with its standard profile (AccessSeeder). Changes made on the Access screens for that role are lost. @break
                @case('clear_denials') Starts the "would have been refused" counts again (Access checks). @break
              @endswitch
            </p>
            @if($action === 'reseed_role')
              <select name="role_id" class="form-select form-select-sm mb-2" required>
                <option value="">Role…</option>
                @foreach($roles as $r)
                  <option value="{{ $r->id }}">{{ $r->name }}{{ collect($profiles)->contains(fn ($p) => explode('@', $p)[0] === $r->name) ? '' : ' (no standard profile: will have nothing)' }}</option>
                @endforeach
              </select>
            @endif
            <div class="d-flex gap-2 mt-auto">
              <input type="text" name="reason" class="form-control form-control-sm" required minlength="5" placeholder="Why? (required)">
              <button class="btn btn-sm btn-primary text-nowrap" onclick="return confirm('{{ addslashes($label) }}?')">Run</button>
            </div>
          </form>
        </div>
      @endforeach
    </div>
    @else
      <div class="alert alert-info">You can see the maintenance log, but not run maintenance.</div>
    @endcan

    <div class="card">
      <h6 class="card-header">Recent maintenance</h6>
      <table class="table table-sm mb-0 small">
        @forelse($log as $l)
          <tr><td class="text-nowrap text-muted">{{ $l->created_at?->format('d M Y H:i') }}</td><td>{{ $l->user?->name }}</td>
            <td>{{ $actions[$l->row_key] ?? $l->row_key }}</td><td>{{ $l->reason }}</td></tr>
        @empty
          <tr><td class="text-muted p-3">Nothing yet.</td></tr>
        @endforelse
      </table>
    </div>
  </div>
  @endsection
</x-hr-dashboard>

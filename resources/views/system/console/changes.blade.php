<x-hr-dashboard>
  @section('side_nav')
    @include('system.console._nav')
  @endsection

  @section('content')
  <div class="container-xxl flex-grow-1 container-p-y">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
      <h3 class="text-info mb-0"><i class="bx bx-history"></i> Change log</h3>
      <form method="GET" class="d-flex gap-2">
        <input type="text" name="table" value="{{ $filters['table'] ?? '' }}" class="form-control form-control-sm" placeholder="Table">
        <select name="action" class="form-select form-select-sm">
          <option value="">Any change</option>
          @foreach(['insert', 'update', 'delete', 'maintenance'] as $a)
            <option value="{{ $a }}" @selected(($filters['action'] ?? '') === $a)>{{ $a }}</option>
          @endforeach
        </select>
        <button class="btn btn-sm btn-primary">Filter</button>
      </form>
    </div>
    @include('system.console._messages')
    <p class="small text-muted">Every change made in the System console. <strong>Revert</strong> puts an edited row back, removes an added one,
      or restores a deleted one, as a new change. An edit can only be reverted while the fields still hold what it wrote.</p>
    @include('system.console._changes_table', ['changes' => $changes])
    <div class="mt-2">{{ $changes->links() }}</div>
  </div>
  @endsection
</x-hr-dashboard>

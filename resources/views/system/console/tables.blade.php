<x-hr-dashboard>
  @section('side_nav')
    @include('system.console._nav')
  @endsection

  @section('content')
  <div class="container-xxl flex-grow-1 container-p-y">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
      <h3 class="text-info mb-0"><i class="bx bx-data"></i> Data <small class="text-muted fs-6">{{ $tables->count() }} tables</small></h3>
      <form method="GET" class="d-flex gap-2">
        <input type="search" name="q" value="{{ $q }}" class="form-control form-control-sm" placeholder="Find a table…">
        <button class="btn btn-sm btn-primary">Find</button>
      </form>
    </div>
    @include('system.console._messages')

    <div class="alert alert-warning small">
      <i class="bx bx-error"></i> Changes made here go straight into the database and skip the app's own rules:
      balances, ledgers, approval stages and totals are <strong>not</strong> recalculated. Every change asks for a reason,
      is logged, and can be reverted from the <a href="{{ route('system.changes') }}">change log</a>.
    </div>

    <div class="card">
      <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
          <thead class="table-light"><tr><th>Table</th><th class="text-end">Rows</th><th class="text-end">Size</th><th>Editing</th></tr></thead>
          <tbody>
            @foreach($tables as $t)
              <tr>
                <td><a href="{{ route('system.browse', $t['name']) }}" class="fw-semibold">{{ $t['name'] }}</a></td>
                <td class="text-end">{{ number_format($t['rows']) }}</td>
                <td class="text-end small text-muted">{{ $t['size'] ? number_format($t['size'] / 1024, 0) . ' KB' : '' }}</td>
                <td class="small">{!! $t['editable'] ? '<span class="text-success">Editable</span>' : '<span class="text-muted">Read-only</span>' !!}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </div>
  @endsection
</x-hr-dashboard>

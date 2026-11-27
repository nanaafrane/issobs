@use('App\Support\System\DataEditor')
<x-hr-dashboard>
  @section('side_nav')
    @include('system.console._nav')
  @endsection

  @section('content')
  <div class="container-xxl flex-grow-1 container-p-y">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
      <h3 class="text-info mb-0"><i class="bx bx-table"></i> {{ $table }}
        <small class="text-muted fs-6">{{ number_format($rows->total()) }} row{{ $rows->total() === 1 ? '' : 's' }}{{ $editable ? '' : ' · read-only' }}</small>
      </h3>
      <div class="d-flex gap-2">
        <a href="{{ route('system.tables') }}" class="btn btn-sm btn-outline-secondary"><i class="bx bx-arrow-back"></i> All tables</a>
        @if($changes)
          <a href="{{ route('system.changes', ['table' => $table]) }}" class="btn btn-sm btn-outline-secondary"><i class="bx bx-history"></i> {{ $changes }} change{{ $changes === 1 ? '' : 's' }}</a>
        @endif
        @can('system.print')
          <a href="{{ route('system.export', [$table] + $filters) }}" class="btn btn-sm btn-outline-primary"><i class="bx bx-download"></i> CSV</a>
        @endcan
        @if($editable)
          @can('system.edit')
            <a href="{{ route('system.create', $table) }}" class="btn btn-sm btn-primary"><i class="bx bx-plus"></i> Add a row</a>
          @endcan
        @endif
      </div>
    </div>
    @include('system.console._messages')

    <form method="GET" class="card card-body py-2 mb-3">
      <div class="row g-2 align-items-center">
        <div class="col-md-4"><input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" placeholder="Search text columns…"></div>
        <div class="col-md-3">
          <select name="col" class="form-select form-select-sm">
            <option value="">…or match a column</option>
            @foreach($columns as $name => $c)
              <option value="{{ $name }}" @selected(($filters['col'] ?? '') === $name)>{{ $name }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-3"><input type="text" name="val" value="{{ $filters['val'] ?? '' }}" class="form-control form-control-sm" placeholder="exact value (NULL for empty)"></div>
        <div class="col-md-2 d-flex gap-2">
          <button class="btn btn-sm btn-primary">Filter</button>
          <a href="{{ route('system.browse', $table) }}" class="btn btn-sm btn-outline-secondary">Clear</a>
        </div>
      </div>
    </form>

    <div class="card">
      <div class="table-responsive">
        <table class="table table-sm table-hover mb-0 small">
          <thead class="table-light">
            <tr>
              @if($pk)<th></th>@endif
              @foreach($columns as $name => $c)
                <th class="text-nowrap">
                  <a href="{{ request()->fullUrlWithQuery(['sort' => $name, 'dir' => $sort === $name && $dir === 'asc' ? 'desc' : 'asc', 'page' => null]) }}">{{ $name }}</a>
                  @if($sort === $name)<i class="bx bx-{{ $dir === 'asc' ? 'up' : 'down' }}-arrow-alt"></i>@endif
                </th>
              @endforeach
            </tr>
          </thead>
          <tbody>
            @forelse($rows as $r)
              @php $r = (array) $r; @endphp
              <tr>
                @if($pk)
                  <td><a href="{{ route('system.row', [$table, $r[$pk]]) }}" class="btn btn-xs btn-sm btn-outline-primary py-0">{{ $editable && Gate::allows('system.edit') ? 'Edit' : 'Open' }}</a></td>
                @endif
                @foreach($columns as $name => $c)
                  <td class="text-nowrap {{ $r[$name] === null ? 'text-muted fst-italic' : '' }}" title="{{ DataEditor::isSecret($name) ? '' : \Illuminate\Support\Str::limit((string) $r[$name], 500) }}">{{ DataEditor::display($r[$name], $name) }}</td>
                @endforeach
              </tr>
            @empty
              <tr><td colspan="{{ count($columns) + 1 }}" class="text-muted p-3">No rows.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
      <div class="card-footer py-2">{{ $rows->links() }}</div>
    </div>
  </div>
  @endsection
</x-hr-dashboard>

@use('App\Support\System\DataEditor')
<div class="card">
  <h6 class="card-header">Changes</h6>
  <div class="table-responsive">
    <table class="table table-sm align-middle mb-0 small">
      <thead class="table-light"><tr><th>#</th><th>When</th><th>By</th><th>What</th>@if($showTable ?? true)<th>Row</th>@endif<th>Changed</th><th>Why</th><th></th></tr></thead>
      <tbody>
      @forelse($changes as $c)
        <tr class="{{ $c->reverted_by_id ? 'text-muted' : '' }}">
          <td>{{ $c->id }}</td>
          <td class="text-nowrap">{{ $c->created_at?->format('d M Y H:i') }}</td>
          <td>{{ $c->user?->name ?? '—' }}</td>
          <td><span class="badge bg-label-{{ ['insert' => 'success', 'update' => 'primary', 'delete' => 'danger', 'maintenance' => 'dark'][$c->action] ?? 'secondary' }}">{{ $c->action }}</span>
            @if($c->reverts_id)<div>undoes #{{ $c->reverts_id }}</div>@endif
            @if($c->reverted_by_id)<div>undone by #{{ $c->reverted_by_id }}</div>@endif
          </td>
          @if($showTable ?? true)
            <td class="text-nowrap">
              @if($c->table_name)
                <a href="{{ route('system.row', [$c->table_name, $c->row_key]) }}">{{ $c->table_name }} #{{ $c->row_key }}</a>
              @else
                {{ $c->row_key }}
              @endif
            </td>
          @endif
          <td>
            @if($c->action === 'update')
              @foreach($c->diff() as $col => [$b, $a])
                <div><code>{{ $col }}</code>: <span class="text-danger text-decoration-line-through">{{ \Illuminate\Support\Str::limit(DataEditor::shown($b), 40) }}</span> → <span class="text-success">{{ \Illuminate\Support\Str::limit(DataEditor::shown($a), 40) }}</span></div>
              @endforeach
            @elseif($c->action === 'maintenance')
              {{ \Illuminate\Support\Str::limit(json_encode($c->after), 120) }}
            @else
              {{ count($c->before ?? $c->after ?? []) }} columns
            @endif
          </td>
          <td>{{ $c->reason }}</td>
          <td class="text-nowrap">
            @if(! $c->reverted_by_id && in_array($c->action, ['insert', 'update', 'delete'], true))
              @can('system.edit')
                <form method="POST" action="{{ route('system.revert', $c) }}" class="d-flex gap-1">
                  @csrf
                  <input type="text" name="reason" class="form-control form-control-sm" style="width: 9rem" required minlength="5" placeholder="Why revert?">
                  <button class="btn btn-sm btn-outline-danger py-0" onclick="return confirm('Undo change #{{ $c->id }}?')">{{ $c->action === 'delete' ? 'Restore' : 'Revert' }}</button>
                </form>
              @endcan
            @endif
          </td>
        </tr>
      @empty
        <tr><td colspan="8" class="text-muted p-3">No changes.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>

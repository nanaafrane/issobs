@use('App\Support\System\DataEditor')
@php $creating = $row === null; @endphp
<x-hr-dashboard>
  @section('side_nav')
    @include('system.console._nav')
  @endsection

  @section('content')
  <div class="container-xxl flex-grow-1 container-p-y">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
      <h3 class="text-info mb-0"><i class="bx bx-edit"></i> {{ $table }} <small class="text-muted fs-6">{{ $creating ? 'new row' : $pk . ' = ' . $key }}</small></h3>
      <a href="{{ route('system.browse', $table) }}" class="btn btn-sm btn-outline-secondary"><i class="bx bx-arrow-back"></i> {{ $table }}</a>
    </div>
    @include('system.console._messages')

    @if($canEdit)
      <div class="alert alert-warning small"><i class="bx bx-error"></i>
        This writes straight to the database. The app's rules do not run: totals, balances, ledgers and approval stages
        that depend on this row are <strong>not</strong> updated. The change is logged and can be reverted.</div>
    @endif

    <form method="POST" action="{{ $creating ? route('system.store', $table) : route('system.update', [$table, $key]) }}" class="card mb-3">
      @csrf
      @unless($creating) @method('PUT') @endunless
      <div class="card-body">
        <table class="table table-sm align-middle mb-0">
          <thead class="table-light"><tr><th style="width: 22%">Column</th><th>Value</th><th style="width: 8%" class="text-center">NULL</th></tr></thead>
          <tbody>
          @foreach($columns as $name => $c)
            @php
              $type = DataEditor::inputType($c);
              $secret = DataEditor::isSecret($name);
              $isKey = $name === $pk;
              $value = old("f.$name", $creating ? '' : ($row[$name] ?? null));
              if ($type === 'datetime' && $value) { $value = str_replace(' ', 'T', substr((string) $value, 0, 19)); }
              $locked = ! $canEdit || (! $creating && $isKey) || ($creating && $isKey && ($c['auto_increment'] ?? false));
            @endphp
            <tr>
              <td>
                <code>{{ $name }}</code>
                <div class="small text-muted">{{ $c['type'] }}{{ $c['nullable'] ? ', nullable' : '' }}{{ $c['auto_increment'] ? ', auto' : '' }}{{ $c['default'] !== null ? ', default ' . \Illuminate\Support\Str::limit((string) $c['default'], 20) : '' }}</div>
              </td>
              <td>
                @if($secret)
                  <input type="password" name="f[{{ $name }}]" class="form-control form-control-sm" autocomplete="new-password" @disabled($locked)
                         placeholder="{{ ! $creating && ($row[$name] ?? null) !== null ? '•••• hidden — leave empty to keep' : 'empty' }}">
                  @if(preg_match('/(^|_)password$/i', $name))<div class="small text-muted">A new password is stored hashed.</div>@endif
                @elseif($type === 'textarea')
                  <textarea name="f[{{ $name }}]" class="form-control form-control-sm font-monospace" rows="{{ min(8, max(2, substr_count((string) $value, "\n") + 2)) }}" @disabled($locked)>{{ $value }}</textarea>
                @elseif($type === 'bool')
                  <select name="f[{{ $name }}]" class="form-select form-select-sm" @disabled($locked)>
                    <option value="1" @selected((string) $value === '1')>1 (true)</option>
                    <option value="0" @selected((string) $value === '0' || $value === false)>0 (false)</option>
                  </select>
                @else
                  <input type="{{ ['number' => 'text', 'date' => 'date', 'datetime' => 'datetime-local', 'time' => 'time'][$type] ?? 'text' }}"
                         @if($type === 'datetime') step="1" @endif
                         @if($type === 'number') inputmode="decimal" @endif
                         name="f[{{ $name }}]" value="{{ $value }}" class="form-control form-control-sm" @disabled($locked)
                         @if($creating && $isKey && ($c['auto_increment'] ?? false)) placeholder="numbered by the database" @endif>
                @endif
              </td>
              <td class="text-center">
                @if($c['nullable'] && ! $isKey)
                  <input type="checkbox" class="form-check-input" name="null[{{ $name }}]" value="1" @checked(! $creating && ! $secret && ($row[$name] ?? null) === null && old("f.$name") === null) @disabled($locked)>
                @endif
              </td>
            </tr>
          @endforeach
          </tbody>
        </table>
      </div>
      @if($canEdit)
        <div class="card-footer">
          <label class="form-label small fw-semibold" for="reason">Why are you making this change? <span class="text-danger">*</span></label>
          <div class="d-flex gap-2">
            <input type="text" id="reason" name="reason" value="{{ old('reason') }}" class="form-control" required minlength="5" maxlength="1000" placeholder="e.g. Client name misspelt on invoices (ticket 123)">
            <button type="submit" class="btn btn-primary text-nowrap" onclick="return confirm('Write this straight to the database?')"><i class="bx bx-save"></i> {{ $creating ? 'Add row' : 'Save changes' }}</button>
          </div>
        </div>
      @endif
    </form>

    @if(! $creating && $canEdit)
      <form method="POST" action="{{ route('system.destroy', [$table, $key]) }}" class="card card-body border-danger mb-3">
        @csrf @method('DELETE')
        <div class="d-flex flex-wrap gap-2 align-items-center">
          <span class="text-danger fw-semibold"><i class="bx bx-trash"></i> Delete this row</span>
          <input type="text" name="reason" class="form-control form-control-sm w-auto flex-grow-1" required minlength="5" maxlength="1000" placeholder="Why? (required)">
          <button class="btn btn-sm btn-danger" onclick="return confirm('Delete row {{ $key }} of {{ $table }}? It can be restored from the change log.')">Delete</button>
        </div>
      </form>
    @endif

    @if($history->isNotEmpty())
      @include('system.console._changes_table', ['changes' => $history, 'showTable' => false])
    @endif
  </div>
  @endsection

  @section('scripts')
  <script>
    // Typing a value clears the row's NULL tick; ticking NULL empties the value.
    document.querySelectorAll('form [name^="f["]').forEach(function (input) {
      var name = input.name.slice(2, -1);
      var nul = document.querySelector('input[name="null[' + name + ']"]');
      if (!nul) return;
      input.addEventListener('input', function () { if (input.value !== '') nul.checked = false; });
      nul.addEventListener('change', function () { if (nul.checked && input.tagName !== 'SELECT') input.value = ''; });
    });
  </script>
  @endsection
</x-hr-dashboard>

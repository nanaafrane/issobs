<x-sales-dashboard>

    @section('side_nav')
        @include('partials.bank_side_nav')
    @endsection

    @section('content')
    @php $every = $types->flatten(1); $treatments = \App\Support\ExpenseTypeBook::TREATMENTS; @endphp
    <div class="container-xxl flex-grow-1 container-p-y">
        <x-back-link :href="route('expense.index')" label="Expenses" />
        <h4 class="mt-1 mb-1">Expense types</h4>
        <p class="text-muted small mb-3">One list for every office. Only types treated as a <strong>cost</strong> count as expenses on the dashboards. Switch a type off to take it off the form; its entries stay.</p>

        @include('flash-messages')
        @include('expenses._errors')

        <div class="row g-3">
            <div class="col-lg-6">
                <div class="card h-100"><div class="card-body">
                    <h6>Add a type</h6>
                    <form method="POST" action="{{ route('expense-types.store') }}">@csrf
                        <label class="form-label small mb-0" for="newName">Name</label>
                        <input name="name" id="newName" class="form-control form-control-sm mb-2" maxlength="100" value="{{ old('name') }}" placeholder="e.g. Generator repairs" required>
                        <label class="form-label small mb-0" for="newCategory">Category</label>
                        <select name="category_id" id="newCategory" class="form-select form-select-sm mb-2" required><option value="">Choose…</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected((int) old('category_id') === $c->id)>{{ $c->name }}</option>@endforeach</select>
                        <label class="form-label small mb-0" for="newTreatment">Treated as</label>
                        <select name="treatment" id="newTreatment" class="form-select form-select-sm mb-3">@foreach($treatments as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                        <button class="btn btn-sm btn-primary">Add type</button>
                    </form>
                </div></div>
            </div>
            <div class="col-lg-6">
                <div class="card h-100"><div class="card-body">
                    <h6>Merge two types</h6>
                    <p class="small text-muted">Every entry under the first moves to the second, and the first disappears from the list. This cannot be undone.</p>
                    <form method="POST" id="mergeForm" data-url="{{ route('expense-types.merge', 0) }}">@csrf
                        <label class="form-label small mb-0" for="mergeFrom">Merge</label>
                        <select id="mergeFrom" class="form-select form-select-sm mb-2" required><option value="">Choose…</option>@foreach($types as $category => $list)<optgroup label="{{ $category }}">@foreach($list as $t)<option value="{{ $t->id }}" data-count="{{ $use[$t->id]->cnt ?? 0 }}">{{ $t->name }}</option>@endforeach</optgroup>@endforeach</select>
                        <label class="form-label small mb-0" for="mergeInto">into</label>
                        <select name="into" id="mergeInto" class="form-select form-select-sm mb-3" required><option value="">Choose…</option>@foreach($types as $category => $list)<optgroup label="{{ $category }}">@foreach($list->where('is_active', true) as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</optgroup>@endforeach</select>
                        <button class="btn btn-sm btn-outline-danger">Merge</button>
                    </form>
                </div></div>
            </div>
            <div class="col-12">
                @foreach($every as $t)<form method="POST" action="{{ route('expense-types.update', $t) }}" id="et{{ $t->id }}">@csrf @method('PUT')</form>@endforeach
                @foreach($types as $category => $list)
                    <div class="card mb-3">
                        <div class="card-header py-3"><h6 class="mb-0">{{ $category }}</h6></div>
                        <div class="table-responsive"><table class="table table-sm mb-0 align-middle">
                            <thead><tr><th style="min-width:12rem">Type</th><th style="min-width:9rem">Category</th><th style="min-width:10rem">Treated as</th><th>On</th><th class="text-end">Entries</th><th class="text-end">Total (GH₵)</th><th></th></tr></thead>
                            <tbody>
                            @foreach($list as $t)
                                <tr class="{{ $t->is_active ? '' : 'text-muted' }}">
                                    <td><input form="et{{ $t->id }}" name="name" aria-label="Name" class="form-control form-control-sm" value="{{ $t->name }}" maxlength="100" required @readonly($t->isSystem()) @if($t->isSystem()) title="Used by the system: the name stays" @endif></td>
                                    <td><select form="et{{ $t->id }}" name="category_id" aria-label="Category" class="form-select form-select-sm">@foreach($categories as $c)<option value="{{ $c->id }}" @selected($t->category_id === $c->id)>{{ $c->name }}</option>@endforeach</select></td>
                                    <td><select form="et{{ $t->id }}" name="treatment" aria-label="Treated as" class="form-select form-select-sm">@foreach($treatments as $k => $v)<option value="{{ $k }}" @selected($t->treatment === $k)>{{ $v }}</option>@endforeach</select></td>
                                    <td><input form="et{{ $t->id }}" type="checkbox" name="is_active" value="1" aria-label="On" class="form-check-input" @checked($t->is_active) @if($t->isSystem()) onclick="return false" title="Used by the system: stays on" @endif></td>
                                    <td class="text-end">{{ number_format($use[$t->id]->cnt ?? 0) }}</td>
                                    <td class="text-end text-nowrap">{{ number_format((float) ($use[$t->id]->total ?? 0), 2) }}</td>
                                    <td><button form="et{{ $t->id }}" class="btn btn-sm btn-outline-primary py-0">Save</button></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table></div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    @endsection

    @section('scripts')
    <script>
        document.getElementById('mergeForm').addEventListener('submit', function (e) {
            const from = document.getElementById('mergeFrom'), into = document.getElementById('mergeInto');
            const a = from.options[from.selectedIndex], b = into.options[into.selectedIndex];
            if (from.value === into.value) { e.preventDefault(); alert('Choose two different types.'); return; }
            if (!confirm('Move ' + a.dataset.count + ' entries from "' + a.text + '" to "' + b.text + '"? This cannot be undone.')) { e.preventDefault(); return; }
            this.action = this.dataset.url.replace('/0/merge', '/' + from.value + '/merge');
        });
    </script>
    @endsection

</x-sales-dashboard>

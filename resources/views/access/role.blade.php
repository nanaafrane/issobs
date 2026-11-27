<x-hr-dashboard>

    @section('side_nav')
        @include('access._nav')
    @endsection

    @section('content')
    <div class="container-xxl flex-grow-1 container-p-y">

        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
            <h3 class="text-info mb-0">
                <i class="bx bx-shield-quarter"></i> {{ $role->name }}
                <small class="text-muted fs-6">{{ $department ? 'in ' . $department->name . ' only' : 'in every department' }} · {{ $usersCount }} user{{ $usersCount === 1 ? '' : 's' }}</small>
            </h3>
            <a href="{{ route('access.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bx bx-arrow-back"></i> All roles</a>
        </div>

        @include('flash-messages')
        @if($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif

        <div class="card mb-3">
            <div class="card-body py-2 d-flex flex-wrap align-items-center gap-2">
                <span class="small text-muted me-1">Applies to:</span>
                <a href="{{ route('access.role', $role) }}" class="btn btn-sm {{ $department ? 'btn-outline-primary' : 'btn-primary' }}">Everyone with this role</a>
                <form method="GET" action="{{ route('access.role', $role) }}" class="d-flex align-items-center gap-1">
                    <select name="department" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">Only in one department…</option>
                        @foreach($departments as $d)
                            <option value="{{ $d->id }}" @selected($department?->id === $d->id)>
                                {{ $d->name }}{{ in_array($d->id, $layersWithGrants) ? ' ✓' : '' }}
                            </option>
                        @endforeach
                    </select>
                    <noscript><button class="btn btn-sm btn-outline-primary">Go</button></noscript>
                </form>
                @if($department)
                    <span class="small text-muted">Extra permissions for {{ $role->name }} in {{ $department->name }}, on top of what the role gives everywhere (<i class="bx bx-link"></i>).</span>
                @endif
            </div>
        </div>

        @if($readOnly)
            <div class="alert alert-info"><i class="bx bx-info-circle"></i> This is your own role, so you can see it but not change it. Ask a System user.</div>
        @endif

        <form method="POST" action="{{ route('access.role.update', $role) }}" class="card">
            @csrf
            @method('PUT')
            <input type="hidden" name="department_id" value="{{ $department?->id }}">
            <div class="card-body">
                @include('access._grid', ['grants' => $grants, 'grantable' => $grantable, 'inherited' => $inherited, 'readOnly' => $readOnly])
            </div>
            @unless($readOnly)
                <div class="card-footer d-flex justify-content-end gap-2">
                    <a href="{{ url()->current() . ($department ? '?department=' . $department->id : '') }}" class="btn btn-outline-secondary">Undo changes</a>
                    <button type="submit" class="btn btn-primary"><i class="bx bx-save"></i> Save permissions</button>
                </div>
            @endunless
        </form>

        @include('access._history', ['history' => $history])
    </div>
    @endsection

    @section('scripts')
        @include('access._grid_script')
    @endsection

</x-hr-dashboard>

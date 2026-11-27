<x-hr-dashboard>

    @section('side_nav')
        @include('access._nav')
    @endsection

    @section('content')
    <div class="container-xxl flex-grow-1 container-p-y">

        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
            <h3 class="text-info mb-0"><i class="bx bx-lock-open-alt"></i> Who can do what</h3>
            <span class="small text-muted">
                @include('access._badge', ['b' => ['level' => 'none', 'approves' => false]]) no access
                @include('access._badge', ['b' => ['level' => 'reports', 'approves' => false]]) reports only
                @include('access._badge', ['b' => ['level' => 'view', 'approves' => false]]) view &amp; print
                @include('access._badge', ['b' => ['level' => 'full', 'approves' => false]]) every action
                @include('access._badge', ['b' => ['level' => 'custom', 'approves' => false]]) some actions
                <i class="bx bx-check-double"></i> approves
            </span>
        </div>

        @include('flash-messages')

        <ul class="nav nav-tabs" role="tablist">
            <li class="nav-item">
                <a class="nav-link {{ $tab === 'roles' ? 'active' : '' }}" href="{{ route('access.index') }}">By role ({{ $roles->count() }})</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ $tab === 'users' ? 'active' : '' }}" href="{{ route('access.index', ['tab' => 'users']) }}">By user ({{ $users->count() }})</a>
            </li>
        </ul>

        <div class="card card-body border-top-0 rounded-top-0">
        @if($tab === 'roles')
            <p class="small text-muted">What each role gives in every department. Click a role to change it, or to give it something extra in one department only.</p>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Role</th>
                            <th class="text-end">Users</th>
                            @foreach($modules as $m => $def)
                                <th class="small text-center" title="{{ $def['label'] }}">{{ \Illuminate\Support\Str::limit($def['label'], 12, '…') }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($roles as $role)
                        <tr>
                            <td>
                                <a href="{{ route('access.role', $role) }}" class="fw-semibold">{{ $role->name }}</a>
                                @foreach($role->department_layers as $deptId)
                                    <a href="{{ route('access.role', ['role' => $role, 'department' => $deptId]) }}" class="badge bg-label-primary"
                                       title="Extra permissions for this role in one department">+ {{ $departments->firstWhere('id', $deptId)?->name }}</a>
                                @endforeach
                            </td>
                            <td class="text-end">{{ $role->users_count }}</td>
                            @foreach($modules as $m => $def)
                                <td class="text-center">@include('access._badge', ['b' => $role->levels[$m]])</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="d-flex justify-content-between align-items-center mb-2">
                <p class="small text-muted mb-0">What each person can actually do: their role (in their department) plus their own exceptions.</p>
                <input type="search" id="user-filter" class="form-control form-control-sm w-auto" placeholder="Find a user, role, department…">
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle" id="users-table">
                    <thead class="table-light">
                        <tr>
                            <th>User</th>
                            <th>Department / role</th>
                            @foreach($modules as $m => $def)
                                <th class="small text-center" title="{{ $def['label'] }}">{{ \Illuminate\Support\Str::limit($def['label'], 12, '…') }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($users as $u)
                        <tr>
                            <td>
                                <a href="{{ route('access.user', $u) }}" class="fw-semibold">{{ $u->name }}</a>
                                @if($u->overrides_count)
                                    <span class="badge bg-label-warning" title="Exceptions to their role">{{ $u->overrides_count }} exception{{ $u->overrides_count > 1 ? 's' : '' }}</span>
                                @endif
                                <div class="small text-muted">{{ $u->field?->name }}</div>
                            </td>
                            <td class="small">{{ $u->department?->name ?? '—' }} / {{ $u->role?->name ?? '—' }}</td>
                            @if($u->is_super)
                                <td colspan="{{ count($modules) }}" class="text-center"><span class="badge bg-label-dark">System: everything</span></td>
                            @else
                                @foreach($modules as $m => $def)
                                    <td class="text-center">@include('access._badge', ['b' => $u->levels[$m]])</td>
                                @endforeach
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        </div>
    </div>
    @endsection

    @section('scripts')
    <script>
        (function () {
            var input = document.getElementById('user-filter');
            if (!input) return;
            input.addEventListener('input', function () {
                var q = input.value.toLowerCase();
                document.querySelectorAll('#users-table tbody tr').forEach(function (tr) {
                    tr.style.display = tr.textContent.toLowerCase().indexOf(q) > -1 ? '' : 'none';
                });
            });
        })();
    </script>
    @endsection

</x-hr-dashboard>

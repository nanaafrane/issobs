<x-hr-dashboard>

    @section('side_nav')
        @include('access._nav')
    @endsection

    @section('content')
    <div class="container-xxl flex-grow-1 container-p-y">

        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
            <h3 class="text-info mb-0">
                <i class="bx bx-user-check"></i> {{ $person->name }}
                <small class="text-muted fs-6">
                    {{ $person->department?->name ?? 'No department' }} ·
                    @if($person->role)
                        <a href="{{ route('access.role', $person->role) }}">{{ $person->role->name }}</a>
                    @else
                        No role
                    @endif
                    · {{ $person->field?->name ?? 'No office' }}
                </small>
            </h3>
            <div class="d-flex gap-2">
                <a href="{{ url('staff/' . $person->id . '/edit') }}" class="btn btn-sm btn-outline-secondary"><i class="bx bx-edit"></i> Department, role &amp; office</a>
                <a href="{{ route('access.index', ['tab' => 'users']) }}" class="btn btn-sm btn-outline-secondary"><i class="bx bx-arrow-back"></i> All users</a>
            </div>
        </div>

        @include('flash-messages')
        @if($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif

        @if($isSuper)
            <div class="alert alert-dark"><i class="bx bx-crown"></i> {{ $person->name }} is in the System department and can do everything, everywhere. Nothing to set here.</div>
        @else
            @if($readOnly)
                <div class="alert alert-info"><i class="bx bx-info-circle"></i> This is your own access, so you can see it but not change it.</div>
            @endif

            <p class="small text-muted">
                This is what {{ $person->name }} can do. Their role gives most of it; anything you change here is saved as an
                exception for this person only (<span class="text-success fw-semibold">added</span>,
                <span class="text-danger text-decoration-line-through">taken away</span>, highlighted rows).
                @if(count($overrides)) They have <strong>{{ count($overrides) }}</strong> exception{{ count($overrides) > 1 ? 's' : '' }} now. @endif
            </p>

            <form method="POST" action="{{ route('access.user.update', $person) }}" class="card">
                @csrf
                @method('PUT')
                <div class="card-body">
                    @include('access._grid', ['grants' => $grants, 'grantable' => $grantable, 'roleGrants' => $roleGrants, 'readOnly' => $readOnly])
                </div>
                @unless($readOnly)
                    <div class="card-footer d-flex justify-content-between gap-2">
                        <span>
                            @if(count($overrides))
                                <button type="submit" form="reset-form" class="btn btn-outline-danger"
                                        onclick="return confirm('Remove all of {{ addslashes($person->name) }}\'s exceptions, so they have exactly what their role gives?')">
                                    <i class="bx bx-reset"></i> Reset to role
                                </button>
                            @endif
                        </span>
                        <span class="d-flex gap-2">
                            <a href="{{ url()->current() }}" class="btn btn-outline-secondary">Undo changes</a>
                            <button type="submit" class="btn btn-primary"><i class="bx bx-save"></i> Save access</button>
                        </span>
                    </div>
                @endunless
            </form>
            <form id="reset-form" method="POST" action="{{ route('access.user.reset', $person) }}">
                @csrf
                @method('DELETE')
            </form>
        @endif

        @include('access._history', ['history' => $history])
    </div>
    @endsection

    @section('scripts')
        @include('access._grid_script')
    @endsection

</x-hr-dashboard>

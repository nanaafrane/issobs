{{--
    The permissions grid: one row per module.

    $grants     key => scope shown as ticked
    $grantable  key => widest scope the editor can give (null = they cannot give it: greyed)
    $inherited  key => scope that applies anyway (role-wide grants on a department layer): ticked, locked
    $roleGrants (user page) key => scope the user's role gives, to mark exceptions
    $readOnly   no changes at all
--}}
@php
    $modules = config('modules.modules');
    $scopes = config('modules.scopes');
    $rank = ['office' => 1, 'group' => 2, 'all' => 3];
    $inherited = $inherited ?? [];
    $roleGrants = $roleGrants ?? null;
@endphp

<div class="table-responsive">
<table class="table table-sm align-middle access-grid">
    <thead class="table-light">
        <tr>
            <th style="width: 18%">Module</th>
            <th style="width: 26%">Access</th>
            <th>Actions</th>
            <th style="width: 16%">Approvals</th>
            <th style="width: 12%">Offices</th>
        </tr>
    </thead>
    <tbody>
    @foreach($modules as $module => $def)
        @php
            $actions = array_keys($def['actions']);
            $approvals = array_values(array_filter($actions, fn ($a) => str_starts_with($a, 'approve_')));
            $others = array_values(array_diff($actions, $approvals));
            $own = array_filter($grants, fn ($k) => str_starts_with($k, "$module."), ARRAY_FILTER_USE_KEY);
            $level = \App\Support\Access\Access::levelOf($module, $own);
            // custom also when only approvals are ticked
            $scope = collect($own)->sortByDesc(fn ($s) => $rank[$s])->first() ?? collect($inherited)->filter(fn ($s, $k) => str_starts_with($k, "$module."))->sortByDesc(fn ($s) => $rank[$s])->first() ?? 'all';
            $editorMax = collect($actions)->map(fn ($a) => $grantable["$module.$a"] ?? null)->filter()->sortByDesc(fn ($s) => $rank[$s])->first();
            $rowLocked = $readOnly || $editorMax === null;
            $differs = $roleGrants !== null && collect($actions)->contains(fn ($a) => ($grants["$module.$a"] ?? null) !== ($roleGrants["$module.$a"] ?? null));
        @endphp
        <tr data-module="{{ $module }}" class="{{ $differs ? 'table-warning' : '' }}">
            <td>
                <strong>{{ $def['label'] }}</strong>
                @if($roleGrants !== null)
                    <div class="small text-muted">Role gives:
                        @include('access._badge', ['b' => ['level' => \App\Support\Access\Access::levelOf($module, $roleGrants), 'approves' => collect($approvals)->contains(fn ($a) => isset($roleGrants["$module.$a"]))]])
                    </div>
                @endif
                @if($editorMax === null && ! $readOnly)
                    <div class="small text-muted"><i class="bx bx-lock-alt"></i> You do not have this module</div>
                @endif
            </td>
            <td>
                <div class="btn-group btn-group-sm flex-wrap" role="group">
                    @foreach(array_filter(['none' => 'None', 'reports' => in_array('reports', $others, true) ? 'Reports' : null, 'view' => 'View & print', 'full' => 'Full', 'custom' => 'Custom']) as $value => $label)
                        <input type="radio" class="btn-check level" name="grid[{{ $module }}][level]" id="lv-{{ $module }}-{{ $value }}"
                               value="{{ $value }}" @checked($level === $value || ($value === 'custom' && $level === 'none' && $own)) @disabled($rowLocked) autocomplete="off">
                        <label class="btn btn-outline-primary" for="lv-{{ $module }}-{{ $value }}">{{ $label }}</label>
                    @endforeach
                </div>
            </td>
            <td>
                @foreach($others as $action)
                    @php
                        $key = "$module.$action";
                        $isInherited = isset($inherited[$key]);
                        $canGive = ($grantable[$key] ?? null) !== null;
                        $ticked = isset($grants[$key]) || $isInherited;
                        $mark = $roleGrants === null ? null : (isset($grants[$key]) && ! isset($roleGrants[$key]) ? 'added' : (! isset($grants[$key]) && isset($roleGrants[$key]) ? 'removed' : null));
                    @endphp
                    <div class="form-check form-check-inline me-2">
                        <input class="form-check-input act" type="checkbox" name="grid[{{ $module }}][actions][]" value="{{ $action }}"
                               id="a-{{ $module }}-{{ $action }}" data-action="{{ $action }}"
                               @checked($ticked) @disabled($readOnly || $isInherited || ! $canGive)>
                        <label class="form-check-label small {{ $mark === 'added' ? 'text-success fw-semibold' : '' }} {{ $mark === 'removed' ? 'text-danger text-decoration-line-through' : '' }}"
                               for="a-{{ $module }}-{{ $action }}"
                               title="{{ $isInherited ? 'Given to this role in every department' : (! $canGive ? 'You do not have this yourself' : ($mark === 'added' ? 'Added for this user' : ($mark === 'removed' ? 'Taken away from this user' : ''))) }}">
                            {{ $def['actions'][$action] }}@if($isInherited) <i class="bx bx-link"></i>@endif
                        </label>
                    </div>
                @endforeach
            </td>
            <td>
                @forelse($approvals as $action)
                    @php
                        $key = "$module.$action";
                        $isInherited = isset($inherited[$key]);
                        $canGive = ($grantable[$key] ?? null) !== null;
                        $mark = $roleGrants === null ? null : (isset($grants[$key]) && ! isset($roleGrants[$key]) ? 'added' : (! isset($grants[$key]) && isset($roleGrants[$key]) ? 'removed' : null));
                    @endphp
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="grid[{{ $module }}][approvals][]" value="{{ $action }}"
                               id="a-{{ $module }}-{{ $action }}" @checked(isset($grants[$key]) || $isInherited) @disabled($readOnly || $isInherited || ! $canGive)>
                        <label class="form-check-label small {{ $mark === 'added' ? 'text-success fw-semibold' : '' }} {{ $mark === 'removed' ? 'text-danger text-decoration-line-through' : '' }}" for="a-{{ $module }}-{{ $action }}">
                            {{ $def['actions'][$action] }}@if($isInherited) <i class="bx bx-link"></i>@endif
                        </label>
                    </div>
                @empty
                    <span class="text-muted small">—</span>
                @endforelse
            </td>
            <td>
                <select name="grid[{{ $module }}][scope]" class="form-select form-select-sm" @disabled($rowLocked)>
                    @foreach($scopes as $value => $label)
                        <option value="{{ $value }}" @selected($scope === $value)
                            @disabled(! $readOnly && $editorMax !== null && $rank[$value] > $rank[$editorMax] && $scope !== $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
</div>

<p class="small text-muted mb-0">
    <strong>Reports</strong> = report and statement pages, printed or exported, without opening the records.
    <strong>View &amp; print</strong> = see the records, print / export, and the reports. <strong>Full</strong> = every action except approvals, which are ticked one by one.
    <strong>Offices</strong>: own office, the office group (an office and its sub-offices), or all offices.
    <i class="bx bx-link"></i> = given to the role in every department. Greyed = you do not have it yourself, so you cannot give or take it.
</p>

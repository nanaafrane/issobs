<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\PermissionAudit;
use App\Models\Role;
use App\Models\User;
use App\Support\Access\Access;
use App\Support\Access\AccessEditor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Who can use which module and do what in it: per role (optionally per department) and per
 * user (exceptions to their role). System users and HR Managers (UserPolicy::canManageStaff).
 * See docs/access-control.md.
 */
class AccessController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /** Overview: every role and every user against every module. */
    public function index(Request $request)
    {
        $this->authorize('manage-access');

        $modules = config('modules.modules');
        $departments = Department::orderBy('name')->get();
        $roles = Role::orderBy('name')->get()->map(function (Role $role) use ($modules) {
            $layer = AccessEditor::roleLayer($role, null);
            $role->levels = collect($modules)->mapWithKeys(fn ($d, $m) => [$m => $this->badge($m, $layer)])->all();
            $role->department_layers = \App\Models\RolePermission::where('role_id', $role->id)
                ->whereNotNull('department_id')->distinct()->pluck('department_id')->all();
            $role->users_count = User::where('role_id', $role->id)->count();

            return $role;
        });

        $users = User::with(['role', 'department', 'field'])->orderBy('name')->get()->map(function (User $user) use ($modules) {
            $access = Access::for($user);
            $user->is_super = $access->isSuper();
            $grants = $access->grants();
            $user->levels = collect($modules)->mapWithKeys(fn ($d, $m) => [$m => $this->badge($m, $grants)])->all();
            $user->overrides_count = count(AccessEditor::userOverrides($user));

            return $user;
        });

        return view('access.index', [
            'modules' => $modules, 'roles' => $roles, 'users' => $users, 'departments' => $departments,
            'tab' => $request->query('tab') === 'users' ? 'users' : 'roles',
        ]);
    }

    /** One role's grid: role-wide, or for one department (?department=id). */
    public function role(Request $request, Role $role)
    {
        $this->authorize('manage-access');

        $departmentId = $request->integer('department') ?: null;
        $department = $departmentId ? Department::findOrFail($departmentId) : null;
        $editor = Auth::user();

        $layer = AccessEditor::roleLayer($role, $departmentId);

        return view('access.role', [
            'role' => $role,
            'department' => $department,
            'departments' => Department::orderBy('name')->get(),
            'layersWithGrants' => \App\Models\RolePermission::where('role_id', $role->id)
                ->whereNotNull('department_id')->distinct()->pluck('department_id')->all(),
            'grants' => $layer,
            // On a department layer the role-wide grants apply too: shown ticked and locked.
            'inherited' => $departmentId ? AccessEditor::roleLayer($role, null) : [],
            'grantable' => (new AccessEditor($editor))->grantable(),
            'readOnly' => $this->ownRole($editor, $role),
            'usersCount' => User::where('role_id', $role->id)
                ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId))->count(),
            'history' => $this->history('role', $role->id),
        ]);
    }

    public function updateRole(Request $request, Role $role)
    {
        $this->authorize('manage-access');
        abort_if($this->ownRole($request->user(), $role), 403, 'You cannot change the permissions of your own role.');

        $data = $request->validate([
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'grid' => ['array'],
        ]);
        $departmentId = $data['department_id'] ?? null;

        (new AccessEditor($request->user()))->saveRole($role, $departmentId, $data['grid'] ?? []);

        return redirect()->route('access.role', ['role' => $role, 'department' => $departmentId])
            ->with('success', "Permissions of {$role->name}" . ($departmentId ? ' in ' . Department::find($departmentId)?->name : '') . ' saved.');
    }

    /** One user's grid: what they can do, with their exceptions to the role highlighted. */
    public function user(User $user)
    {
        $this->authorize('manage-access');
        $editor = Auth::user();
        $access = Access::for($user);

        return view('access.user', [
            'person' => $user->load(['role', 'department', 'field']),
            'isSuper' => $access->isSuper(),
            'grants' => $access->grants(),
            'roleGrants' => AccessEditor::roleGrantsOf($user),
            'overrides' => AccessEditor::userOverrides($user),
            'grantable' => (new AccessEditor($editor))->grantable(),
            'readOnly' => ! $editor->can('changeAccess', $user),
            'history' => $this->history('user', $user->id),
        ]);
    }

    public function updateUser(Request $request, User $user)
    {
        $this->authorize('manage-access');
        $this->authorize('changeAccess', $user);
        abort_if(Access::isSuperUser($user), 422, 'System users can do everything; there is nothing to set.');

        $data = $request->validate(['grid' => ['array']]);
        (new AccessEditor($request->user()))->saveUser($user, $data['grid'] ?? []);

        return redirect()->route('access.user', $user)->with('success', "Access of {$user->name} saved.");
    }

    public function resetUser(Request $request, User $user)
    {
        $this->authorize('manage-access');
        $this->authorize('changeAccess', $user);

        (new AccessEditor($request->user()))->resetUser($user);

        return redirect()->route('access.user', $user)->with('success', "{$user->name} now has exactly what their role gives.");
    }

    /* ------------------------------------------------------------------ */

    private function ownRole(User $editor, Role $role): bool
    {
        return ! Access::isSuperUser($editor) && (int) $editor->role_id === (int) $role->id;
    }

    /** ['level' => none|view|full|custom, 'approves' => bool] */
    private function badge(string $module, array $grants): array
    {
        $approves = false;
        foreach ($grants as $key => $scope) {
            if (str_starts_with($key, "$module.approve_")) {
                $approves = true;
            }
        }

        return ['level' => Access::levelOf($module, $grants), 'approves' => $approves];
    }

    /** The last changes, as readable lines: "+ Receipts & collections: Void (Office group)". */
    private function history(string $type, int $id)
    {
        $labels = \App\Models\Permission::pluck('label', 'key');
        $scopes = config('modules.scopes');
        $label = fn ($key) => $labels[$key] ?? $key;

        return PermissionAudit::where('subject_type', $type)->where('subject_id', $id)
            ->latest('id')->limit(10)->get()
            ->map(function ($a) use ($type, $label, $scopes) {
                $a->editor_name = User::find($a->changed_by)?->name ?? '—';
                $a->department_name = $type === 'role' && ! empty($a->after['department_id'])
                    ? Department::find($a->after['department_id'])?->name : null;
                $lines = [];

                if ($type === 'role') {
                    $before = $a->before['grants'] ?? [];
                    $after = $a->after['grants'] ?? [];
                    foreach ($after as $key => $scope) {
                        if (($before[$key] ?? null) !== $scope) {
                            $lines[] = ['+', $label($key) . ' (' . ($scopes[$scope] ?? $scope) . ')'];
                        }
                    }
                    foreach (array_diff_key($before, $after) as $key => $scope) {
                        $lines[] = ['−', $label($key)];
                    }
                } else {
                    $before = $a->before ?? [];
                    $after = $a->after ?? [];
                    foreach ($after as $key => $o) {
                        if (($before[$key] ?? null) == $o) {
                            continue;
                        }
                        $lines[] = $o['effect'] === 'deny'
                            ? ['−', $label($key) . ' taken away']
                            : ['+', $label($key) . ' (' . ($scopes[$o['scope']] ?? $o['scope']) . ')'];
                    }
                    foreach (array_diff_key($before, $after) as $key => $o) {
                        $lines[] = ['=', $label($key) . ': back to what the role gives'];
                    }
                }
                $a->lines = $lines;

                return $a;
            });
    }
}

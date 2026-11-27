<?php

namespace App\Support\Access;

use App\Models\Permission;
use App\Models\PermissionAudit;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saving the access screens.
 *
 * The grid sends, per module: grid[module][level] = none | reports | view | full | custom,
 * grid[module][actions][] (used for "custom"), grid[module][approvals][] and
 * grid[module][scope]. One scope per module.
 *
 * Rules:
 *  - an editor can only change permissions they hold themselves, at their own scope or
 *    narrower. Others stay exactly as they were (they show greyed out);
 *  - System users can change everything;
 *  - every save is written to permission_audits.
 */
final class AccessEditor
{
    public function __construct(private readonly User $editor)
    {
    }

    /* ------------------------------------------------------------------
     | Reading the grid
     * ------------------------------------------------------------------ */

    /** @return array<string, string> key => scope, from the submitted grid */
    public static function parseGrid(array $grid): array
    {
        $out = [];
        foreach (config('modules.modules') as $module => $def) {
            $row = $grid[$module] ?? [];
            $all = array_keys($def['actions']);
            $approvals = array_values(array_filter($all, fn ($a) => str_starts_with($a, 'approve_')));
            $others = array_values(array_diff($all, $approvals));

            $actions = match ($row['level'] ?? 'none') {
                'reports' => array_values(array_intersect($others, ['print', 'reports'])),
                'view' => array_values(array_intersect($others, ['view', 'print', 'reports'])),
                'full' => $others,
                'custom' => array_values(array_intersect($others, (array) ($row['actions'] ?? []))),
                default => [],
            };
            $actions = array_merge($actions, array_values(array_intersect($approvals, (array) ($row['approvals'] ?? []))));

            $scope = Access::normalise($row['scope'] ?? Access::ALL);
            foreach ($actions as $action) {
                $out["$module.$action"] = $scope;
            }
        }
        ksort($out);

        return $out;
    }

    /* ------------------------------------------------------------------
     | What the editor may touch
     * ------------------------------------------------------------------ */

    /** The widest scope the editor can give for a permission; null = cannot give it. */
    public function maxScope(string $key): ?string
    {
        return Access::for($this->editor)->scope($key);
    }

    /** @return array<string, string|null> key => widest scope the editor can give (null = none) */
    public function grantable(): array
    {
        $out = [];
        foreach (Permission::orderBy('key')->pluck('key') as $key) {
            $out[$key] = $this->maxScope($key);
        }

        return $out;
    }

    /**
     * Keep what the editor may not change as it was; refuse wider scopes than their own.
     *
     * @param  array<string, string>  $before
     * @param  array<string, string>  $wanted
     * @return array<string, string>
     */
    private function apply(array $before, array $wanted): array
    {
        $access = Access::for($this->editor);
        $after = [];
        $tooWide = [];

        foreach (array_unique(array_merge(array_keys($before), array_keys($wanted))) as $key) {
            if (! $access->allows($key)) {
                if (isset($before[$key])) {
                    $after[$key] = $before[$key]; // not theirs to change
                }
                continue;
            }
            if (! isset($wanted[$key])) {
                continue; // removed
            }
            $scope = $wanted[$key];
            if (($before[$key] ?? null) !== $scope && ! $access->allowsAt($key, $scope)) {
                $tooWide[] = "$key (you have " . config('modules.scopes.' . $access->scope($key)) . ')';
                continue;
            }
            $after[$key] = $scope;
        }

        if ($tooWide) {
            throw ValidationException::withMessages([
                'grid' => 'You cannot give a wider office scope than you have yourself: ' . implode(', ', $tooWide) . '.',
            ]);
        }
        ksort($after);

        return $after;
    }

    /* ------------------------------------------------------------------
     | Roles
     * ------------------------------------------------------------------ */

    /** One layer of a role: role-wide (department null) or for one department. */
    public static function roleLayer(Role $role, ?int $departmentId): array
    {
        $grants = RolePermission::query()
            ->join('permissions', 'permissions.id', '=', 'role_permission.permission_id')
            ->where('role_permission.role_id', $role->id)
            ->when($departmentId, fn ($q) => $q->where('role_permission.department_id', $departmentId),
                fn ($q) => $q->whereNull('role_permission.department_id'))
            ->pluck('role_permission.scope', 'permissions.key')
            ->all();
        ksort($grants);

        return $grants;
    }

    /** @return array<string, string> what was saved */
    public function saveRole(Role $role, ?int $departmentId, array $grid): array
    {
        $before = self::roleLayer($role, $departmentId);
        $after = $this->apply($before, self::parseGrid($grid));

        if ($after !== $before) {
            DB::transaction(function () use ($role, $departmentId, $before, $after) {
                $ids = Permission::pluck('id', 'key');
                RolePermission::where('role_id', $role->id)
                    ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId), fn ($q) => $q->whereNull('department_id'))
                    ->delete();
                foreach ($after as $key => $scope) {
                    RolePermission::create([
                        'role_id' => $role->id, 'department_id' => $departmentId,
                        'permission_id' => $ids[$key], 'scope' => $scope,
                    ]);
                }
                $this->audit('role', $role->id, ['department_id' => $departmentId, 'grants' => $before], ['department_id' => $departmentId, 'grants' => $after]);
            });
            Access::flush();
        }

        return $after;
    }

    /* ------------------------------------------------------------------
     | Users: the grid shows what they can do; their exceptions are the
     | difference from their role.
     * ------------------------------------------------------------------ */

    /** @return array<string, array{effect: string, scope: ?string}> */
    public static function userOverrides(User $user): array
    {
        return UserPermission::query()
            ->join('permissions', 'permissions.id', '=', 'user_permission.permission_id')
            ->where('user_permission.user_id', $user->id)
            ->orderBy('permissions.key')
            ->get(['permissions.key', 'user_permission.effect', 'user_permission.scope'])
            ->mapWithKeys(fn ($r) => [$r->key => ['effect' => $r->effect, 'scope' => $r->scope]])
            ->all();
    }

    public static function roleGrantsOf(User $user): array
    {
        return Access::roleGrants($user->role_id ? (int) $user->role_id : null, $user->department_id ? (int) $user->department_id : null);
    }

    /** @return array<string, string> what the user can now do */
    public function saveUser(User $user, array $grid): array
    {
        $role = self::roleGrantsOf($user);
        $before = Access::for($user)->grants();
        $after = $this->apply($before, self::parseGrid($grid));

        $overrides = [];
        foreach (array_unique(array_merge(array_keys($role), array_keys($after))) as $key) {
            $inRole = $role[$key] ?? null;
            $want = $after[$key] ?? null;
            if ($want === null && $inRole !== null) {
                $overrides[$key] = ['effect' => UserPermission::DENY, 'scope' => null];
            } elseif ($want !== null && $want !== $inRole) {
                $overrides[$key] = ['effect' => UserPermission::ALLOW, 'scope' => $want];
            }
        }
        ksort($overrides);

        $this->replaceOverrides($user, $overrides);

        return $after;
    }

    public function resetUser(User $user): void
    {
        $this->replaceOverrides($user, []);
    }

    private function replaceOverrides(User $user, array $overrides): void
    {
        $before = self::userOverrides($user);
        if ($before == $overrides) {
            return;
        }

        DB::transaction(function () use ($user, $before, $overrides) {
            $ids = Permission::pluck('id', 'key');
            UserPermission::where('user_id', $user->id)->delete();
            foreach ($overrides as $key => $o) {
                UserPermission::create([
                    'user_id' => $user->id, 'permission_id' => $ids[$key],
                    'effect' => $o['effect'], 'scope' => $o['scope'], 'granted_by' => $this->editor->id,
                ]);
            }
            $this->audit('user', $user->id, $before, $overrides);
        });
        Access::flush();
    }

    private function audit(string $type, int $id, array $before, array $after): void
    {
        PermissionAudit::create([
            'changed_by' => $this->editor->id, 'subject_type' => $type, 'subject_id' => $id,
            'before' => $before, 'after' => $after,
        ]);
    }
}

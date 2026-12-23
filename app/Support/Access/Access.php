<?php

namespace App\Support\Access;

use App\Models\Field;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\UserPermission;
use WeakMap;

/**
 * What one user can do: permission key => scope ("office", "group" or "all").
 *
 *   1. everything the user's role gives (role-wide grants, plus grants for the role
 *      in the user's department); when two grants overlap the wider scope wins;
 *   2. then the user's own exceptions: "deny" takes the permission away, "allow"
 *      adds it (or changes its scope).
 *
 * Users in the System department can do everything, everywhere.
 * Worked out once per user per request. See docs/access-control.md.
 */
final class Access
{
    public const OFFICE = 'office';
    public const GROUP = 'group';
    public const ALL = 'all';

    /** Narrowest first. */
    private const RANK = [self::OFFICE => 1, self::GROUP => 2, self::ALL => 3];

    private static ?WeakMap $memo = null;

    /** Approver ids per running app (approverIds()). */
    private static ?WeakMap $approvers = null;

    /** @var list<int>|null offices in the user's group, worked out when first needed */
    private ?array $groupFieldIds = null;

    /** @param array<string, string> $grants */
    private function __construct(
        private readonly array $grants,
        private readonly bool $superUser,
        private readonly ?int $fieldId = null,
    ) {
    }

    public static function for(User $user): self
    {
        self::$memo ??= new WeakMap();

        return self::$memo[$user] ??= self::resolve($user);
    }

    /** Forget what was worked out (after a role, department or permission change). */
    public static function flush(): void
    {
        self::$memo = null;
        self::$approvers = null;
    }

    public static function isSuperUser(User $user): bool
    {
        return $user->inDepartment(\App\Models\Department::SYSTEM) || $user->department?->name === 'System';
    }

    private static function resolve(User $user): self
    {
        if (self::isSuperUser($user)) {
            return new self([], true, $user->field_id ? (int) $user->field_id : null);
        }

        $grants = self::roleGrants($user->role_id ? (int) $user->role_id : null, $user->department_id ? (int) $user->department_id : null);

        $own = UserPermission::query()
            ->join('permissions', 'permissions.id', '=', 'user_permission.permission_id')
            ->where('user_permission.user_id', $user->id)
            ->get(['permissions.key', 'user_permission.effect', 'user_permission.scope']);

        foreach ($own as $row) {
            if ($row->effect === UserPermission::DENY) {
                unset($grants[$row->key]);
            } else {
                // An allow without a scope keeps the role's scope, or the narrowest one.
                $grants[$row->key] = self::normalise($row->scope ?? $grants[$row->key] ?? self::OFFICE);
            }
        }

        ksort($grants);

        return new self($grants, false, $user->field_id ? (int) $user->field_id : null);
    }

    /**
     * What a role gives someone in a department: role-wide grants plus that department's,
     * the wider scope winning. key => scope.
     *
     * @return array<string, string>
     */
    /**
     * Who holds a permission (for that office, when given): the people to send something to
     * for approval. System users are left out: they hold everything but approve nothing.
     *
     * @return \Illuminate\Support\Collection<int, User>
     */
    public static function holders(string $key, ?int $fieldId = null): \Illuminate\Support\Collection
    {
        $permissionId = \App\Models\Permission::where('key', $key)->value('id');
        if (! $permissionId) {
            return collect();
        }
        $roleIds = \App\Models\RolePermission::where('permission_id', $permissionId)->pluck('role_id')->unique();
        $userIds = \App\Models\UserPermission::where('permission_id', $permissionId)
            ->where('effect', \App\Models\UserPermission::ALLOW)->pluck('user_id');

        return User::query()
            ->where(fn ($q) => $q->whereIn('role_id', $roleIds)->orWhereIn('id', $userIds))
            ->orderBy('name')->get()
            ->reject(fn (User $u) => self::isSuperUser($u))
            ->filter(fn (User $u) => $fieldId === null ? self::for($u)->allows($key) : self::for($u)->coversField($key, $fieldId))
            ->values();
    }

    public static function roleGrants(?int $roleId, ?int $departmentId): array
    {
        if (! $roleId) {
            return [];
        }

        $rows = RolePermission::query()
            ->join('permissions', 'permissions.id', '=', 'role_permission.permission_id')
            ->where('role_permission.role_id', $roleId)
            ->where(fn ($q) => $q->whereNull('role_permission.department_id')
                ->when($departmentId, fn ($q) => $q->orWhere('role_permission.department_id', $departmentId)))
            ->get(['permissions.key', 'role_permission.scope']);

        $grants = [];
        foreach ($rows as $row) {
            $grants[$row->key] = self::wider($grants[$row->key] ?? null, $row->scope);
        }
        ksort($grants);

        return $grants;
    }

    public function allows(string $key): bool
    {
        return $this->superUser || isset($this->grants[$key]);
    }

    /** The scope of a permission, or null if the user does not have it. */
    public function scope(string $key): ?string
    {
        if ($this->superUser) {
            return self::ALL;
        }

        return $this->grants[$key] ?? null;
    }

    /** True if the user has the permission for at least this scope. */
    public function allowsAt(string $key, string $scope): bool
    {
        $have = $this->scope($key);

        return $have !== null && self::RANK[$have] >= self::RANK[self::normalise($scope)];
    }

    /**
     * Does the permission reach this office? "office" = the user's own office, "group" = it
     * and its sub-offices (Field::managedIds), "all" = any. A record with no office
     * (null) is reached only with "all".
     */
    /**
     * Is the user's role in a list from config (access.enforce_roles, head_office_approvers,
     * all_office_report_roles)? Entries may be keys ("director") or names ("Director"); a
     * renamed standard role still matches its standard name.
     */
    public static function roleListed(?User $user, array $list): bool
    {
        $role = $user?->role;
        if (! $role || ! $list) {
            return false;
        }
        $list = array_map([\App\Support\Organisation::class, 'normalise'], $list);
        $names = array_filter([$role->name, $role->key, \App\Support\Organisation::ROLES[$role->key ?? ''][0] ?? null]);

        return (bool) array_intersect($list, array_map([\App\Support\Organisation::class, 'normalise'], $names));
    }

    /** Offices a permission covers: null = every office, [] = none. */
    public function fieldIdsFor(string $key): ?array
    {
        return match ($this->scope($key)) {
            null => [],
            self::ALL => null,
            self::OFFICE => $this->fieldId ? [$this->fieldId] : [],
            self::GROUP => $this->groupFieldIds(),
        };
    }

    /**
     * Head-office approver for a module: holds its approve_ho, or is listed in
     * config access.head_office_approvers.
     */
    public static function approvesAtHeadOffice(?User $user, string $module): bool
    {
        return $user !== null && (self::for($user)->allows("$module.approve_ho") || HeadOffice::isApprover($user));
    }

    /**
     * Who can decide an approval stage of a record in this office: 3 = head-office approvers,
     * 2 = those and the office's branch approvers. System users are left out (as in holders()).
     *
     * @return list<int>
     */
    public static function approverIds(string $module, int $stage, ?int $fieldId): array
    {
        self::$approvers ??= new WeakMap();
        $known = self::$approvers[app()] ?? [];
        $key = "$module.$stage." . ($stage === 2 ? $fieldId : '');
        if (! isset($known[$key])) {
            $ids = $stage === 2
                ? array_merge(self::approverIds($module, 3, null), self::holders("$module.approve_branch", $fieldId)->pluck('id')->all())
                : array_merge(self::holders("$module.approve_ho")->pluck('id')->all(),
                    User::with('role')->whereNotNull('role_id')->get()->filter(fn (User $u) => HeadOffice::isApprover($u) && ! self::isSuperUser($u))->pluck('id')->all());
            $known = self::$approvers[app()] ?? [];   // stage 2 has just filled in stage 3
            $known[$key] = array_values(array_unique(array_map('intval', $ids)));
            self::$approvers[app()] = $known;
        }

        return $known[$key];
    }

    public function coversField(string $key, ?int $fieldId): bool
    {
        return match ($this->scope($key)) {
            null => false,
            self::ALL => true,
            self::OFFICE => $fieldId !== null && $fieldId === $this->fieldId,
            self::GROUP => $fieldId !== null && in_array($fieldId, $this->groupFieldIds(), true),
        };
    }

    /**
     * The office a record belongs to: an office id, a record with field_id, or a record whose
     * client has one (receipts, invoices...). Null if it has none.
     */
    public static function fieldOf(mixed $subject): ?int
    {
        if (is_int($subject) || (is_string($subject) && ctype_digit($subject))) {
            return (int) $subject;
        }
        if ($subject instanceof Field) {
            return (int) $subject->getKey();
        }
        if (is_object($subject)) {
            $fieldId = $subject->field_id ?? $subject->client?->field_id ?? null;

            return $fieldId !== null && $fieldId !== '' ? (int) $fieldId : null;
        }

        return null;
    }

    /** @return list<int> */
    private function groupFieldIds(): array
    {
        return $this->groupFieldIds ??= $this->fieldId ? Field::managedIds($this->fieldId) : [];
    }

    /**
     * How the access screens summarise a module: "none", "reports" (reports and print),
     * "view" (view, print and reports), "full" (every action except approvals) or "custom".
     */
    public function level(string $module): string
    {
        return self::levelOf($module, fn ($key) => $this->allows($key));
    }

    /**
     * The same summary for any set of grants: pass key => scope, or a callable(key): bool.
     */
    public static function levelOf(string $module, array|callable $grants): string
    {
        $has = is_callable($grants) ? $grants : fn ($key) => isset($grants[$key]);
        $actions = array_keys(config("modules.modules.$module.actions", []));
        $have = array_values(array_filter($actions, fn ($a) => $has("$module.$a")));
        $nonApproval = array_values(array_filter($actions, fn ($a) => ! str_starts_with($a, 'approve_')));
        $haveNonApproval = array_values(array_filter($have, fn ($a) => ! str_starts_with($a, 'approve_')));

        sort($haveNonApproval);

        return match (true) {
            $haveNonApproval === [] => $have === [] ? 'none' : 'custom',
            count($haveNonApproval) === count($nonApproval) => 'full',
            $haveNonApproval === ['print', 'reports'] => 'reports',
            $haveNonApproval === ['print', 'reports', 'view'], $haveNonApproval === ['print', 'view'] => 'view',
            default => 'custom',
        };
    }

    /** Actions that change data. Approvals, reports, view and print do not count. */
    public const WRITE_ACTIONS = ['create', 'edit', 'delete', 'void', 'reverse', 'pay', 'terminate', 'manage_access', 'maintenance'];

    /**
     * Read-only: no write action in any module (approvals allowed). Directors and auditors;
     * they open on the Executive dashboard.
     */
    public function isReadOnly(): bool
    {
        if ($this->superUser) {
            return false;
        }
        foreach (array_keys($this->grants) as $key) {
            if (in_array(substr($key, strpos($key, '.') + 1), self::WRITE_ACTIONS, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Modules the user can read (view or reports): what a view-only dashboard is built from.
     * Setup and system pages are not data. @return list<string>
     */
    public function readModules(): array
    {
        $out = [];
        foreach (config('modules.modules') as $module => $def) {
            if (in_array($module, ['setup', 'system'], true)) {
                continue;
            }
            if ($this->allows("$module.view") || (isset($def['actions']['reports']) && $this->allows("$module.reports"))) {
                $out[] = $module;
            }
        }

        return $out;
    }

    /** The wider of a module's view and reports scopes (null: neither). */
    public function readScope(string $module): ?string
    {
        $view = $this->scope("$module.view");
        $reports = $this->scope("$module.reports");

        return $view && $reports ? self::wider($view, $reports) : ($view ?? $reports);
    }

    /** Modules this user has reports for (all of them for super users). @return list<string> */
    public function reportModules(): array
    {
        $out = [];
        foreach (config('modules.modules') as $module => $def) {
            if (isset($def['actions']['reports']) && $this->allows("$module.reports")) {
                $out[] = $module;
            }
        }

        return $out;
    }

    public function isSuper(): bool
    {
        return $this->superUser;
    }

    /** @return array<string, string> key => scope (empty for super users: they have everything) */
    public function grants(): array
    {
        return $this->grants;
    }

    public static function wider(?string $a, string $b): string
    {
        $b = self::normalise($b);
        if ($a === null) {
            return $b;
        }

        return self::RANK[$a] >= self::RANK[$b] ? $a : $b;
    }

    public static function normalise(?string $scope): string
    {
        return isset(self::RANK[$scope]) ? $scope : self::OFFICE;
    }
}

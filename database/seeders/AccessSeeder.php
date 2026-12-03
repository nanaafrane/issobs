<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Support\Access\Access;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * 1. Keeps the permissions table in step with config/modules.php (adds new, removes old).
 * 2. Gives each existing role the access its hasRole()/hasPermission() checks give today,
 *    so switching a module over to canDo() does not change what anyone can do.
 *
 * Roles that already have grants are left alone: once access is managed on the screens,
 * running this again does not undo anyone's changes.
 *
 *   php artisan db:seed --class=AccessSeeder
 *   php artisan access:report            (check the result, user by user)
 */
class AccessSeeder extends Seeder
{
    /**
     * Today's access, read from the role checks in controllers, views and app/Support.
     * Key: role name, or "role@department" when the role means something different per
     * department. Value: module => [actions, scope]. Actions: a list, or "view" (view, print
     * and reports) or "full" (every action except approvals), optionally followed by more actions.
     */
    public const PROFILES = [

        'Finance Manager' => [
            'clients' => [['view', 'print', 'create', 'edit', 'terminate'], 'all'],
            'invoices' => [['full'], 'all'],
            'receipts' => [['full', 'approve_ho'], 'all'],
            'banking' => [['full'], 'all'],
            'creditors' => [['full'], 'all'],
            'expenses' => [['full', 'approve_branch', 'approve_ho'], 'all'],
            'employees' => [['view', 'edit', 'view_pay'], 'all'],
            'payroll' => [['full', 'approve_ho'], 'all'], // approve_ho: confirms / approves pay lists
            'attendance' => [['view', 'create', 'edit'], 'all'],
            'overtime' => [['full', 'approve_branch', 'approve_ho'], 'all'],
            'fleet' => [['full', 'approve_branch', 'approve_ho'], 'all'],
            'offices' => [['view'], 'all'],
            'billing' => [['full'], 'all'],
            'setup' => [['full'], 'all'],
        ],

        // Reports only (2026-11-27): report and statement pages, printing and exports, in every
        // module, and approving pay lists. No other approvals, no lists of records, no changes.
        'Director' => [
            'clients' => [['reports', 'print'], 'all'],
            'invoices' => [['reports', 'print'], 'all'],
            'receipts' => [['reports', 'print'], 'all'],
            'banking' => [['reports', 'print'], 'all'],
            'creditors' => [['reports', 'print'], 'all'],
            'expenses' => [['reports', 'print'], 'all'],
            'employees' => [['reports', 'print', 'view_pay'], 'all'],
            'payroll' => [['reports', 'print', 'approve_ho'], 'all'], // approves pay lists
            'attendance' => [['reports', 'print'], 'all'],
            'overtime' => [['reports', 'print'], 'all'],
            'fleet' => [['reports', 'print'], 'all'],
            'offices' => [['reports', 'print'], 'all'],
            'billing' => [['view'], 'all'],
            'setup' => [['view', 'print'], 'all'],
        ],

        'Internal Auditor' => [
            'clients' => [['view'], 'all'],
            'invoices' => [['view'], 'all'],
            'receipts' => [['view'], 'all'],
            'banking' => [['view'], 'all'],
            'creditors' => [['view'], 'all'],
            'expenses' => [['view'], 'all'],
            'employees' => [['view', 'view_pay'], 'all'],
            'payroll' => [['view'], 'all'],
            'attendance' => [['view'], 'all'],
            'overtime' => [['view'], 'all'],
            'fleet' => [['view'], 'all'],
            'offices' => [['view'], 'all'],
        ],

        'Invoice' => [
            'clients' => [['full', 'approve_ho'], 'all'],
            'invoices' => [['full'], 'all'],
            'receipts' => [['view', 'create', 'edit'], 'all'],
            // Records deposits, transfers and payments and edits bank details; corrections
            // (reverse, adjust, close an account) are the Finance Manager's.
            'banking' => [['view', 'create', 'edit'], 'all'],
            'creditors' => [['view', 'create', 'edit'], 'all'],
            // Adds employees (straight to Active: EmployeeCreator::workflowFor).
            'employees' => [['view', 'create', 'edit', 'approve_ho', 'view_pay'], 'all'],
            'payroll' => [['view', 'create', 'edit'], 'all'],
            'attendance' => [['view', 'create', 'edit'], 'all'],
            'expenses' => [['view'], 'all'],
            'overtime' => [['view'], 'all'],
            'fleet' => [['view'], 'all'],
            'offices' => [['view'], 'all'],
        ],

        'Officer' => [
            'receipts' => [['view'], 'all'],
            'banking' => [['view'], 'all'],
            'employees' => [['view', 'view_pay'], 'all'],
        ],
        'Officer@Accounts' => [
            'payroll' => [['view', 'create'], 'all'],
        ],
        // Operations officers mark guard attendance for every client (Roster::seesAllClients).
        'Officer@Operations' => [
            'attendance' => [['view', 'create', 'edit'], 'all'],
        ],

        // Branch assistants add clients and employees for their office; a branch approver
        // approves them first (App\Support\Approvals\TwoStage).
        'Admin Assistant' => [
            'clients' => [['view', 'create', 'edit'], 'office'],
            'employees' => [['view', 'create', 'edit'], 'office'],
            'invoices' => [['view'], 'office'],
            'receipts' => [['view', 'create'], 'office'],
        ],

        // Branch manager: approves the branch stage for their office and its sub-offices.
        'Manager@Administration' => [
            'clients' => [['view', 'create', 'edit', 'terminate', 'approve_branch'], 'group'],
            'invoices' => [['view'], 'group'],
            'receipts' => [['view', 'create', 'approve_branch'], 'group'],
            'expenses' => [['view', 'create'], 'group'],
            'employees' => [['view', 'create', 'edit', 'approve_branch'], 'group'],
            'payroll' => [['view'], 'group'],
            'attendance' => [['full', 'approve_branch'], 'group'],
            'overtime' => [['view', 'create', 'edit', 'approve_branch'], 'group'],
            'fleet' => [['view', 'create', 'edit', 'approve_branch'], 'group'],
        ],

        // HR Manager: decides employee movements and manages user accounts.
        'Manager@HR' => [
            'employees' => [['full', 'approve_ho'], 'all'],
            'users' => [['full', 'manage_access'], 'all'],
            'clients' => [['view'], 'all'],
            'payroll' => [['view'], 'all'],
            'attendance' => [['view'], 'all'],
            'overtime' => [['view', 'create', 'edit'], 'all'],
        ],

        'Manager@Operations' => [
            'clients' => [['view'], 'all'],
            'employees' => [['view'], 'all'],
            'attendance' => [['full', 'approve_branch'], 'all'],
            'overtime' => [['view', 'create', 'edit', 'approve_branch'], 'all'],
            'fleet' => [['full', 'approve_branch'], 'all'],
        ],

        'Field Manager' => [
            'expenses' => [['view', 'create', 'edit', 'approve_branch'], 'group'],
            'overtime' => [['view', 'create', 'edit', 'approve_branch'], 'group'],
            'fleet' => [['view', 'create', 'edit', 'approve_branch'], 'group'],
            'attendance' => [['view', 'create', 'edit'], 'group'],
        ],

        // If a role is literally called "HR Manager", it gets what Manager in HR gets.
        'HR Manager' => 'Manager@HR',
    ];

    public function run(): void
    {
        DB::transaction(function () {
            $this->syncPermissions();
            $this->seedRoles();
        });

        Access::flush();
    }

    /**
     * When a permission first appears, who already has it: everyone holding the related
     * permission (role grants and personal exceptions, same scope). Only on creation, so
     * later changes on the screens are never undone.
     */
    public const INHERIT_ACTIONS = ['reports' => 'view'];       // <module>.reports from <module>.view

    public const INHERIT_KEYS = [
        'payroll.approve_ho' => 'payroll.pay',
        // Corrections and pay rules: whoever could delete there (the Finance Manager).
        'creditors.reverse' => 'creditors.delete',
        'payroll.rules' => 'payroll.delete',
        // Company setup goes to whoever runs the subscription (Finance Manager, Director).
        'setup.view' => 'billing.view',
        'setup.print' => 'billing.view',
        'setup.edit' => 'billing.pay',
        'setup.import' => 'billing.pay',
    ];

    /** permissions table = config/modules.php */
    public function syncPermissions(): void
    {
        $keep = [];
        $created = [];
        foreach (config('modules.modules') as $module => $def) {
            foreach ($def['actions'] as $action => $label) {
                $key = "$module.$action";
                $keep[] = $key;
                $permission = Permission::updateOrCreate(
                    ['key' => $key],
                    ['module' => $module, 'action' => $action, 'label' => $def['label'] . ': ' . $label],
                );
                if ($permission->wasRecentlyCreated) {
                    $created[$key] = $permission;
                }
            }
        }

        foreach ($created as $key => $permission) {
            [$module, $action] = explode('.', $key, 2);
            $from = self::INHERIT_KEYS[$key] ?? (isset(self::INHERIT_ACTIONS[$action]) ? $module . '.' . self::INHERIT_ACTIONS[$action] : null);
            $source = $from ? Permission::where('key', $from)->first() : null;
            if (! $source) {
                continue;
            }
            foreach (RolePermission::where('permission_id', $source->id)->get() as $grant) {
                RolePermission::firstOrCreate(
                    ['role_id' => $grant->role_id, 'department_id' => $grant->department_id, 'permission_id' => $permission->id],
                    ['scope' => $grant->scope],
                );
            }
            foreach (\App\Models\UserPermission::where('permission_id', $source->id)->get() as $own) {
                \App\Models\UserPermission::firstOrCreate(
                    ['user_id' => $own->user_id, 'permission_id' => $permission->id],
                    ['effect' => $own->effect, 'scope' => $own->scope, 'granted_by' => $own->granted_by],
                );
            }
        }

        $gone = Permission::whereNotIn('key', $keep)->pluck('key');
        if ($gone->isNotEmpty()) {
            Permission::whereIn('key', $gone)->delete(); // grants go with them (cascade)
            $this->note('Removed permissions no longer in config/modules.php: ' . $gone->implode(', '));
        }
    }

    public function seedRoles(): void
    {
        $permissionIds = Permission::pluck('id', 'key');
        $departments = Department::pluck('id', 'name');
        // ... and a renamed standard department by its key.
        foreach (Department::whereNotNull('key')->get(['id', 'key']) as $d) {
            $departments[\App\Support\Organisation::DEPARTMENTS[$d->key][0] ?? $d->key] ??= $d->id;
        }

        foreach (Role::all() as $role) {
            if (RolePermission::where('role_id', $role->id)->exists()) {
                $this->note("Role \"{$role->name}\" already has permissions: left as it is.");
                continue;
            }

            $seeded = false;
            foreach (self::PROFILES as $profileKey => $profile) {
                [$roleName, $deptName] = array_pad(explode('@', $profileKey, 2), 2, null);
                // Profiles are named after the standard roles; a renamed standard role is found by its key.
                $standardName = \App\Support\Organisation::ROLES[$role->key ?? ''][0] ?? null;
                if ($roleName !== $role->name && $roleName !== $standardName) {
                    continue;
                }
                if (is_string($profile)) {
                    $profile = self::PROFILES[$profile];
                }

                $deptId = null;
                if ($deptName !== null) {
                    $deptId = $departments[$deptName] ?? null;
                    if ($deptId === null) {
                        $this->note("No \"$deptName\" department: skipped $profileKey.");
                        continue;
                    }
                }

                foreach ($profile as $module => [$actions, $scope]) {
                    foreach (self::expand($module, $actions) as $action) {
                        $permissionId = $permissionIds["$module.$action"] ?? null;
                        if ($permissionId === null) {
                            throw new \LogicException("AccessSeeder: unknown permission $module.$action");
                        }
                        RolePermission::updateOrCreate(
                            ['role_id' => $role->id, 'department_id' => $deptId, 'permission_id' => $permissionId],
                            ['scope' => $scope],
                        );
                    }
                }
                $seeded = true;
            }

            if (! $seeded) {
                $this->note("Role \"{$role->name}\" is not in AccessSeeder::PROFILES: no permissions given.");
            }
        }
    }

    /** "view" → view + print; "full" → every action of the module except approvals. */
    public static function expand(string $module, array $actions): array
    {
        $all = array_keys(config("modules.modules.$module.actions", []));
        $out = [];
        foreach ($actions as $action) {
            $out = array_merge($out, match ($action) {
                'view' => array_values(array_intersect($all, ['view', 'print', 'reports'])),
                'full' => array_values(array_filter($all, fn ($a) => ! str_starts_with($a, 'approve_'))),
                default => [$action],
            });
        }

        return array_values(array_unique($out));
    }

    private function note(string $message): void
    {
        $this->command?->warn($message);
    }
}

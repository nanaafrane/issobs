<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Support\Access\Access;
use Database\Seeders\AccessSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Banking and creditors switched over to permissions (docs/access-control.md, step 4).
 *
 * - New permissions: creditors.reverse and payroll.rules, given to whoever holds
 *   creditors.delete / payroll.delete (the Finance Manager).
 * - The invoice officer keeps doing what the old role lists let them: banking.edit
 *   (bank details, payments), creditors view / create / edit, and adding employees
 *   (theirs go straight to Active), which the menu now shows by permission.
 * - Officers in Operations get guard attendance (view, mark, edit): they already work
 *   there, and the menu now shows it by permission only.
 *
 * Only adds grants, never removes one, so changes made on the Access screen stay.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('role_permission')) {
            return;
        }
        (new AccessSeeder())->syncPermissions();

        $invoice = Role::idOrNull(Role::INVOICE_OFFICER);
        // An install whose roles have no grants yet gets the profiles from AccessSeeder.
        if ($invoice && RolePermission::where('role_id', $invoice)->exists()) {
            foreach (['banking.edit', 'creditors.view', 'creditors.create', 'creditors.edit', 'employees.create'] as $key) {
                $permission = Permission::where('key', $key)->first();
                if ($permission) {
                    RolePermission::firstOrCreate(
                        ['role_id' => $invoice, 'department_id' => null, 'permission_id' => $permission->id],
                        ['scope' => Access::ALL],
                    );
                }
            }
        }
        $officer = Role::idOrNull(Role::OFFICER);
        $operations = \App\Models\Department::idOrNull(\App\Models\Department::OPERATIONS);
        if ($officer && $operations && RolePermission::where('role_id', $officer)->exists()) {
            foreach (['attendance.view', 'attendance.print', 'attendance.reports', 'attendance.create', 'attendance.edit'] as $key) {
                $permission = Permission::where('key', $key)->first();
                if ($permission) {
                    RolePermission::firstOrCreate(
                        ['role_id' => $officer, 'department_id' => $operations, 'permission_id' => $permission->id],
                        ['scope' => Access::ALL],
                    );
                }
            }
        }
        Access::flush();
    }

    public function down(): void
    {
        // Grants are data people manage on the Access screen: left as they are.
    }
};

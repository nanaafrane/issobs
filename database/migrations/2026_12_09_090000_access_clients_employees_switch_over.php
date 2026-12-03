<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Support\Access\Access;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Clients and employees switched over to permissions (docs/access-control.md, step 4).
 * Branch Admin Assistants add clients and employees for their office (they always have:
 * the workflows had a path for them), so they get view / create / edit on both, office
 * scope. Only adds grants, never removes one.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('role_permission')) {
            return;
        }
        $assistant = Role::idOrNull(Role::ADMIN_ASSISTANT);
        if (! $assistant || ! RolePermission::where('role_id', $assistant)->exists()) {
            return; // no grants yet: AccessSeeder gives the profile
        }
        foreach (['clients', 'employees'] as $module) {
            foreach (['view', 'print', 'reports', 'create', 'edit'] as $action) {
                $permission = Permission::where('key', "$module.$action")->first();
                if ($permission && ! RolePermission::where(['role_id' => $assistant, 'permission_id' => $permission->id])->exists()) {
                    RolePermission::create(['role_id' => $assistant, 'department_id' => null,
                        'permission_id' => $permission->id, 'scope' => Access::OFFICE]);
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

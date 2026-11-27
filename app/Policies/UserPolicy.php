<?php

namespace App\Policies;

use App\Models\Department;
use App\Models\User;
use App\Support\Access\Access;

/**
 * Staff accounts (/staff...). Before this, any signed-in user could create users, reset
 * anyone's password and change their own role. Now:
 *
 *   - managing staff (list, create, edit others, change department / role / office,
 *     reset others' passwords): System department, HR Manager (Manager in HR), or anyone
 *     given "users.manage_access";
 *   - everyone can still see and edit their own profile (name, email, phone, gender,
 *     photo) and change their own password, but not their own department, role or office;
 *   - only System users can put someone in the System department.
 */
class UserPolicy
{
    public static function canManageStaff(User $user): bool
    {
        return Access::isSuperUser($user)
            || ($user->hasRole(['Manager']) && $user->hasPermission('HR'))
            || $user->canDo('users.manage_access');
    }

    public function viewAny(User $user): bool
    {
        return self::canManageStaff($user);
    }

    public function view(User $user, User $target): bool
    {
        return $user->is($target) || self::canManageStaff($user);
    }

    public function create(User $user): bool
    {
        return self::canManageStaff($user);
    }

    /** Profile details. Department, role and office need changeAccess. */
    public function update(User $user, User $target): bool
    {
        return $user->is($target) || self::canManageStaff($user);
    }

    /** Department, role, office (and, later, permissions). Never your own. */
    public function changeAccess(User $user, User $target): bool
    {
        return ! $user->is($target) && self::canManageStaff($user);
    }

    public function resetPassword(User $user, User $target): bool
    {
        return $user->is($target) || self::canManageStaff($user);
    }

    /** Putting someone in a department: the System department is for System users only. */
    public static function mayAssignDepartment(User $user, $departmentId): bool
    {
        $name = Department::whereKey($departmentId)->value('name');

        return $name !== 'System' || Access::isSuperUser($user);
    }
}

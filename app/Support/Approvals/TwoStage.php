<?php

namespace App\Support\Approvals;

use App\Models\User;
use App\Support\Access\Access;
use Illuminate\Support\Collection;

/**
 * Branch, then head-office approval (clients, employees, receipts): where a new or changed
 * record starts depends on what its maker may do, never on the role's name.
 *
 *   head office  holds <module>.approve_ho           approved straight away
 *   branch       holds <module>.approve_branch       branch approved, waits for head office
 *   staff        makes records for their offices     waits for a branch approver
 *   other        (anyone else who may add)           waits for head office
 *
 * docs/access-control.md
 */
final class TwoStage
{
    public const HEAD_OFFICE = 'head_office';
    public const BRANCH = 'branch';
    public const STAFF = 'staff';
    public const OTHER = 'other';

    /** Modules whose head-office approvers also include config access.head_office_approvers. */
    private const CONFIGURED_APPROVERS = ['receipts', 'expenses', 'overtime', 'fleet'];

    public static function approvesAtHeadOffice(?User $user, string $module): bool
    {
        if (! $user) {
            return false;
        }

        return in_array($module, self::CONFIGURED_APPROVERS, true)
            ? Access::approvesAtHeadOffice($user, $module)
            : Access::for($user)->allows("$module.approve_ho");
    }

    /** The user's place in a module's approval: one of the constants above. */
    public static function placeOf(User $user, string $module, string $makes = 'create'): string
    {
        if (self::approvesAtHeadOffice($user, $module)) {
            return self::HEAD_OFFICE;
        }
        if (Access::for($user)->allows("$module.approve_branch")) {
            return self::BRANCH;
        }
        $scope = Access::for($user)->scope("$module.$makes");

        return $scope !== null && $scope !== Access::ALL ? self::STAFF : self::OTHER;
    }

    /**
     * Who the user's new record can be sent to: a branch approver for their office (staff),
     * or a head-office approver (branch approvers). Head office sends to no one.
     *
     * @return Collection<int, User>
     */
    public static function approversFor(?User $user, string $module): Collection
    {
        if (! $user) {
            return collect();
        }

        $list = match (self::placeOf($user, $module)) {
            self::BRANCH => Access::holders("$module.approve_ho"),
            self::STAFF => Access::holders("$module.approve_branch", $user->field_id ? (int) $user->field_id : null),
            default => collect(),
        };

        return $list->reject(fn (User $u) => $u->id === $user->id)->values();
    }
}

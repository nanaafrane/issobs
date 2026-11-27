<?php

namespace App\Support\Access;

use App\Models\User;

/**
 * Who sees every office in the reports (receipts, salaries, employees, fleet...): System
 * users and the roles in config/access.php "all_office_report_roles" (Finance Manager,
 * Director). They also get the reports' per-office breakdowns to pick one office.
 *
 * Moves to the "<module>.reports" permission scope when each module is switched over.
 */
final class ReportScope
{
    public static function seesAllOffices(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return Access::isSuperUser($user)
            || in_array($user->role?->name, (array) config('access.all_office_report_roles', ['Finance Manager', 'Director']), true);
    }
}

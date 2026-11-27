<?php

namespace App\Support\Access;

use App\Models\User;

/**
 * Who approves at head office (the last approval stage of receipts, expenses, overtime, fuel
 * and maintenance; the approvals inbox's Finance / H.O column). One list, config/access.php
 * "head_office_approvers", instead of ['Finance Manager', 'Director'] in a dozen places.
 * Directors were removed on 2026-11-27: they see reports and approve pay lists only.
 *
 * Moves to the module permissions (*.approve_ho) when each module is switched over.
 */
final class HeadOffice
{
    /** @return list<string> role names */
    public static function approvers(): array
    {
        return array_values((array) config('access.head_office_approvers', ['Finance Manager']));
    }

    public static function isApprover(?User $user): bool
    {
        return (bool) $user && in_array($user->role?->name ?? null, self::approvers(), true);
    }
}

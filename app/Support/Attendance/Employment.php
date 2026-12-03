<?php

namespace App\Support\Attendance;

use App\Models\employee;
use App\Models\EmployeeMovement;
use App\Support\EmployeeMovements;
use Carbon\Carbon;

/**
 * Was a guard employed on a date? From HR movements (employee_movements), so it is right for
 * any date, whatever the guard's status is today:
 *
 *   hire           employed from its date ("Date of joining"; an estimated date is not enforced)
 *   termination    employed up to and including its date ("Last day employed")
 *   reinstatement  employed again from its date ("Back at work from")
 *
 * A termination still waiting for approval counts (a "T" on the sheet, or a request from the
 * employee page): nothing more is marked after its last day unless it is declined or
 * withdrawn. Declined and cancelled movements count for nothing.
 *
 * A guard with no dated movement at all is employed every day while Active, and up to the
 * status date when Terminated. docs/guard-attendance.md
 */
final class Employment
{
    /** @var array<int, list<array{0: ?string, 1: ?string}>> */
    private static array $memo = [];

    public static function flush(): void
    {
        self::$memo = [];
    }

    /** Employed on that date? */
    public static function worksOn(employee $guard, Carbon|string $date): bool
    {
        $d = $date instanceof Carbon ? $date->toDateString() : substr((string) $date, 0, 10);
        foreach (self::windows($guard) as [$from, $to]) {
            if (($from === null || $d >= $from) && ($to === null || $d <= $to)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Why not employed that day, for a message: "last day employed was 14 Mar 2026" or
     * "joined on 2 Apr 2026". Null when employed.
     */
    public static function whyNot(employee $guard, Carbon|string $date): ?string
    {
        if (self::worksOn($guard, $date)) {
            return null;
        }
        $d = $date instanceof Carbon ? $date->toDateString() : substr((string) $date, 0, 10);
        $before = null;
        $after = null;
        foreach (self::windows($guard) as [$from, $to]) {
            if ($to !== null && $to < $d) {
                $before = $to;          // the latest window that ended before that date
            }
            if ($after === null && $from !== null && $from > $d) {
                $after = $from;         // the next window that starts after it
            }
        }
        if ($before) {
            $pending = EmployeeMovements::pending((int) $guard->id, EmployeeMovements::TERMINATION);

            return $guard->name . "'s last day employed was " . Carbon::parse($before)->format('j M Y')
                . ($pending ? ' (termination waiting for approval)' : '') . '.';
        }
        if ($after) {
            return $guard->name . ' joined on ' . Carbon::parse($after)->format('j M Y') . '.';
        }

        return $guard->name . ' is not employed on that day.';
    }

    /** The last day employed on or after a date, if the guard's employment ends (null: open). */
    public static function lastDayFrom(employee $guard, Carbon|string $date): ?string
    {
        $d = $date instanceof Carbon ? $date->toDateString() : substr((string) $date, 0, 10);
        foreach (self::windows($guard) as [$from, $to]) {
            if (($from === null || $d >= $from) && ($to === null || $d <= $to)) {
                return $to;
            }
        }

        return null;
    }

    /**
     * The guard's employment as date ranges, oldest first: [[from|null, to|null], ...].
     * null from = since before the records; null to = still employed.
     *
     * @return list<array{0: ?string, 1: ?string}>
     */
    public static function windows(employee $guard): array
    {
        $id = (int) $guard->id;
        if (isset(self::$memo[$id])) {
            return self::$memo[$id];
        }

        $moves = EmployeeMovement::where('employee_id', $id)
            ->whereIn('status', [EmployeeMovements::APPROVED, EmployeeMovements::PENDING])
            ->whereIn('type', [EmployeeMovements::HIRE, EmployeeMovements::TERMINATION, EmployeeMovements::REINSTATEMENT])
            ->whereNotNull('effective_date')
            ->orderBy('effective_date')->orderBy('id')
            ->get(['type', 'effective_date', 'date_estimated']);

        if ($moves->isEmpty()) {
            $terminated = $guard->status === 'Terminated';
            $last = $guard->status_date ? Carbon::parse($guard->status_date)->toDateString()
                : ($guard->updated_at ? $guard->updated_at->toDateString() : null);

            return self::$memo[$id] = [[null, $terminated ? $last : null]];
        }

        $windows = [];
        $open = null;          // start of the current window ('' = since before the records)
        $first = true;
        foreach ($moves as $m) {
            $date = $m->effective_date->toDateString();
            if ($m->type === EmployeeMovements::TERMINATION) {
                if ($first) {
                    $open = '';         // employed before the first record, which ends it
                }
                if ($open !== null) {
                    $windows[] = [$open === '' ? null : $open, $date];
                    $open = null;
                }
            } else {
                // hire / reinstatement: an estimated hire date does not stop earlier marks
                $start = ($m->type === EmployeeMovements::HIRE && $m->date_estimated && $first) ? '' : $date;
                if ($open === null) {
                    $open = $start;
                }
            }
            $first = false;
        }
        if ($open !== null) {
            $windows[] = [$open === '' ? null : $open, null];
        }

        return self::$memo[$id] = $windows;
    }
}

<?php

namespace App\Support\Attendance;

use App\Models\Attendance;
use App\Models\Client;
use App\Models\employee;
use App\Models\Overtime;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * A guard who covers on overtime still has his own shift that day. This answers one question
 * for the sheet, Fill and the overtime page: is that own shift still waiting to be marked?
 *
 *  Extra     an overtime cover that is not his own shift and did not take him off his post
 *            (a day guard who also worked the night). It says nothing about his own shift,
 *            so it never shows as "M" and never hides a blank day.
 *  Moved     he worked elsewhere INSTEAD of his own shift: that is the "M".
 *  Open      a day with an extra and nothing at all recorded for his own shift.
 *
 * One row per guard, date and shift, so he can be P at his post and P on the cover for the two
 * shifts of one day, never for the same shift at two clients. docs/guard-attendance.md, 13.
 */
final class OwnShift
{
    /** @param  string|null  $own  the guard's rostered shift: day | night, anything else = not fixed */
    public static function isExtra(object $row, ?string $own): bool
    {
        return $row->overtime_id && ! $row->moved_from_client_id && $row->shift !== $own
            && $row->reason === 'Present'   // the cover, not the guard named absent on the entry
            && in_array($row->status, [Attendance::PRESENT, Attendance::PENDING], true);
    }

    /**
     * The shift still to be marked on a day with these rows (every client), or null: no
     * overtime that day, or his own shift is dealt with (marked, or he was moved).
     *
     * @param  iterable<object>  $rows  the guard's attendance rows of one date
     */
    public static function openShift(iterable $rows, ?string $own): ?string
    {
        $own = in_array($own, Attendance::SHIFTS, true) ? $own : null;
        $taken = [];
        foreach ($rows as $r) {
            if (! self::isExtra($r, $own)) {
                return null;
            }
            $taken[$r->shift] = true;
        }
        if (! $taken) {
            return null;
        }
        // Rotates / no shift set: the one he did not cover.
        $shift = $own ?? (isset($taken['day']) ? 'night' : 'day');

        return isset($taken[$shift]) ? null : $shift;
    }

    /** Has that shift started at the client? (Tonight's shift can't be confirmed this morning.) */
    public static function started(int $clientId, string $date, string $shift): bool
    {
        $start = ShiftClock::times(ShiftPlans::forMonth($clientId, Carbon::parse($date)))[$shift . '_start'];

        return Carbon::parse($date . ' ' . $start)->lte(now());
    }

    /**
     * Before an overtime entry is saved: the guard's own shift that day, if it is not the shift
     * he is covering and nothing is recorded for it yet. Null = nothing to ask.
     *
     * @return array{client: Client, shift: string, fixed: bool, started: bool}|null
     */
    public static function toAsk(employee $guard, string $date, string $coverShift): ?array
    {
        $clientId = Postings::clientOn($guard, $date);
        $client = $clientId ? Client::find($clientId) : null;
        if (! $client) {
            return null;
        }
        $own = Roster::shiftOf($guard, $client);
        $fixed = in_array($own, Attendance::SHIFTS, true);
        if ($fixed && $own === $coverShift) {
            return null;   // covering instead of his own shift: a move
        }
        $cover = (object) ['overtime_id' => 1, 'moved_from_client_id' => null, 'shift' => $coverShift,
            'reason' => 'Present', 'status' => Attendance::PENDING];
        // Rows already on the covered shift are replaced by (or clash with) the entry itself.
        $rows = Attendance::where('employee_id', $guard->id)->where('work_date', $date)->where('shift', '!=', $coverShift)->get();
        $shift = self::openShift($rows->push($cover), $own);

        return $shift ? ['client' => $client, 'shift' => $shift, 'fixed' => $fixed, 'started' => self::started($clientId, $date, $shift)] : null;
    }

    /**
     * Overtime entries already saved whose O.T guard's own shift is still not marked (and has
     * started): [overtime id => ['client' => Client, 'shift' => day|night]].
     *
     * @param  Collection<int, Overtime>  $entries  with otEmployee loaded
     */
    public static function openForEntries(Collection $entries): array
    {
        $entries = $entries->filter(fn ($o) => $o->otEmployee && $o->entry_date && ! $o->isRejected());
        if ($entries->isEmpty()) {
            return [];
        }
        $rows = Attendance::whereIn('employee_id', $entries->pluck('ot_employee_id')->unique()->all())
            ->whereIn('work_date', $entries->map(fn ($o) => $o->entry_date->toDateString())->unique()->values()->all())->get()
            ->groupBy(fn ($r) => $r->employee_id . '|' . $r->work_date->toDateString());

        $out = [];
        foreach ($entries as $o) {
            $date = $o->entry_date->toDateString();
            $mine = $rows->get($o->ot_employee_id . '|' . $date);
            // Cheap test first: any row that is not an overtime cover means the day is dealt with.
            if (! $mine || ! $mine->contains(fn ($r) => (int) $r->overtime_id === (int) $o->id) || $mine->contains(fn ($r) => ! $r->overtime_id)) {
                continue;
            }
            $clientId = Postings::clientOn($o->otEmployee, $date);
            $client = $clientId ? Client::find($clientId) : null;
            $shift = $client ? self::openShift($mine, Roster::shiftOf($o->otEmployee, $client)) : null;
            if ($shift && self::started($clientId, $date, $shift)) {
                $out[$o->id] = ['client' => $client, 'shift' => $shift];
            }
        }

        return $out;
    }
}

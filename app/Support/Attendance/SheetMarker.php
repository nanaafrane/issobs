<?php

namespace App\Support\Attendance;

use App\Models\Attendance;
use App\Models\Client;
use App\Models\employee;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sets or clears one guard / date / shift on a client's sheet by hand: the one set of rules for
 * the monthly sheet and for the overtime page (the O.T guard's own shift). The caller checks
 * that the user may take attendance for the client.
 */
final class SheetMarker
{
    /**
     * @param  bool  $notMoved  he was recorded as moved from here to another client for this shift, but
     *                          he was here: drop the move and mark him here. Never over an overtime
     *                          entry or his own sign-in at the other client.
     * @return string|null  why it was refused; null = saved
     */
    public static function mark(Client $client, employee $guard, Carbon $date, string $shift, string $status, ?int $userId, ?string $note = null, bool $notMoved = false): ?string
    {
        $day = $date->toDateString();
        if ($status === Attendance::PENDING) {
            return 'Awaiting review is set by scans only.';
        }
        if (in_array($status, [Attendance::PRESENT, Attendance::ABSENT], true) && $date->isAfter(Carbon::today())) {
            return 'Present / absent cannot be marked for a future date.';
        }
        // Employed that day? After the last day employed (a "T", or a termination) only "T" and
        // Clear; before joining, nothing. docs/guard-attendance.md
        if (($why = Employment::whyNot($guard, $date)) && ! in_array($status, [Attendance::TERMINATED, 'clear'], true)) {
            return $why . ' Nothing can be marked for them on ' . $date->format('j M Y') . '.';
        }
        // Posted here THAT day (a guard moved mid-month belongs to the other sheet before / after),
        // or correcting a record already here for that day.
        $recordedHere = Attendance::where('client_id', $client->id)->where('employee_id', $guard->id)
            ->where('work_date', $day)->exists();
        if (! $recordedHere && $status !== Attendance::TERMINATED && $status !== 'clear' && ! Postings::postedOn($guard, $client, $date)) {
            $at = Postings::clientOn($guard, $date);
            $name = $at ? (Client::find($at)?->business_name ?: Client::find($at)?->name) : null;

            return $guard->name . ' was not posted to this client on ' . $date->format('j M Y')
                . ($name ? ' (posted at ' . $name . ': mark them on that sheet, or use Move for a shift here).' : '.');
        }

        $existing = Attendance::where('employee_id', $guard->id)->where('work_date', $day)->where('shift', $shift)->first();
        if ($existing?->overtime_id) {
            return 'This shift comes from overtime entry #' . $existing->overtime_id . '. Change or delete the overtime entry instead.';
        }
        $movedTo = null;
        if ($existing && (int) $existing->client_id !== (int) $client->id) {
            if (! $notMoved || $status === 'clear' || (int) $existing->moved_from_client_id !== (int) $client->id) {
                return 'This guard is already recorded at another client for that shift.';
            }
            if ($existing->source === 'scan') {
                return 'He signed in at the other client with his own phone for that shift, so he can\'t be marked here.';
            }
            $movedTo = $existing->client?->business_name ?: $existing->client?->name ?: 'another client';
        }

        if ($status === 'clear') {
            $existing?->delete();

            return null;
        }
        $values = ['status' => $status, 'reason' => ShiftReasons::FOR_STATUS[$status] ?? null, 'marked_by' => $userId];
        if ($existing && ! $movedTo) {
            $existing->fill($values + ['note' => $note ?? $existing->note])->save();

            return null;
        }
        DB::transaction(function () use ($existing, $values, $client, $guard, $day, $shift, $note, $movedTo) {
            $existing?->delete();
            Attendance::create($values + [
                'client_id' => $client->id, 'employee_id' => $guard->id, 'work_date' => $day, 'shift' => $shift, 'source' => 'manual',
                'note' => $note ?? ($movedTo ? mb_substr('Was recorded as moved to ' . $movedTo . '; corrected: he was at his own post', 0, 255) : null),
            ]);
        });

        return null;
    }
}

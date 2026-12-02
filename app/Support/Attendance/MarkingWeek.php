<?php

namespace App\Support\Attendance;

use App\Models\Attendance;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

/**
 * Has the supervisor dealt with every guard yet? For the attendance overview: one day
 * (split day / night) and that day's week, Monday to Sunday.
 *
 *  Posted    the guards posted to the client on that date (PostingHistory::guardsOn), each
 *            with his shift; the live roster for a day before the posting history started.
 *  Marked    a guard is marked when the date has any status for him (present, absent, off,
 *            sick, pass, terminated, or a scan awaiting review), at any client (a guard moved
 *            for a shift is still dealt with). Day guards need a day row, night guards a
 *            night row; rotating guards and guards with no shift set need either.
 *  State     per client per date:
 *              done      every posted guard marked (none waiting for review)
 *              review    every posted guard marked, some only by a scan awaiting review
 *              part      some marked
 *              none      none marked
 *              empty     nobody posted that day
 *              future    the date has not come yet
 */
class MarkingWeek
{
    public const DONE = 'done';
    public const REVIEW = 'review';
    public const PART = 'part';
    public const NONE = 'none';
    public const EMPTY = 'empty';
    public const FUTURE = 'future';

    /** Groups the overview counts for "Today": day guards, night guards, the rest (rotate / no shift). */
    public const GROUPS = ['day', 'night', 'any'];

    /**
     * @param  array<int>  $clientIds
     * @return array<int, array{date:string, today:array, week:array<int, array>}> keyed by client id
     */
    public static function forClients(array $clientIds, CarbonInterface|string|null $date = null): array
    {
        $ids = array_values(array_unique(array_map('intval', $clientIds)));
        $todayReal = Carbon::today();
        $date = $date ? Carbon::parse($date)->startOfDay() : $todayReal->copy();
        if ($date->gt($todayReal)) {
            $date = $todayReal->copy();
        }
        $monday = $date->copy()->startOfWeek(CarbonInterface::MONDAY);
        $sunday = $monday->copy()->addDays(6);

        $out = [];
        foreach ($ids as $id) {
            $out[$id] = ['date' => $date->toDateString(), 'today' => self::blank(self::EMPTY), 'week' => []];
        }
        if (! $ids) {
            return $out;
        }

        $lastCounted = $sunday->lt($todayReal) ? $sunday : $todayReal;
        $days = iterator_to_array(CarbonPeriod::create($monday, $lastCounted));

        // Who was posted where on each counted day. A day the posting history does not cover
        // takes the live roster: the estimate from attendance only knows guards who were marked
        // present, which would hide exactly the guards nobody marked.
        $since = PostingHistory::since();
        $roster = null;
        $postings = [];
        $guardIds = [];
        foreach ($days as $d) {
            $covered = $since && $d->toDateString() >= $since;
            $g = $covered || $d->gte($todayReal)
                ? PostingHistory::guardsOn($d, $ids)['guards']
                : ($roster ??= PostingHistory::guardsOn($todayReal, $ids)['guards']);
            $postings[$d->toDateString()] = $g;
            $guardIds += array_fill_keys(array_keys($g), true);
        }

        // Every row of those guards in the week, wherever it is: [employee][date][shift] => status.
        $rows = [];
        if ($guardIds) {
            foreach (array_chunk(array_keys($guardIds), 1000) as $chunk) {
                DB::table('attendances')->whereIn('employee_id', $chunk)
                    ->whereBetween('work_date', [$monday->toDateString(), $lastCounted->toDateString()])
                    ->get(['employee_id', 'work_date', 'shift', 'status'])
                    ->each(function ($r) use (&$rows) {
                        $rows[(int) $r->employee_id][substr((string) $r->work_date, 0, 10)][$r->shift] = $r->status;
                    });
            }
        }

        foreach ($ids as $id) {
            foreach (CarbonPeriod::create($monday, $sunday) as $d) {
                $key = $d->toDateString();
                if ($d->gt($todayReal)) {
                    $out[$id]['week'][] = ['date' => $key] + self::blank(self::FUTURE);
                    continue;
                }
                $day = self::blank(self::EMPTY);
                foreach ($postings[$key] ?? [] as $eid => $p) {
                    if ($p['client_id'] !== $id) {
                        continue;
                    }
                    $group = in_array($p['shift'], ['day', 'night'], true) ? $p['shift'] : 'any';
                    $have = $rows[$eid][$key] ?? [];
                    $status = $group === 'any' ? ($have['day'] ?? $have['night'] ?? null) : ($have[$group] ?? null);
                    $day[$group]['posted']++;
                    $day['posted']++;
                    if ($status !== null) {
                        $day[$group]['marked']++;
                        $day['marked']++;
                        if ($status === Attendance::PENDING) {
                            $day['pending']++;
                        }
                    }
                }
                $day['state'] = self::state($day);
                $out[$id]['week'][] = ['date' => $key] + $day;
                if ($key === $date->toDateString()) {
                    $out[$id]['today'] = $day;
                }
            }
        }

        return $out;
    }

    public static function state(array $day): string
    {
        return match (true) {
            $day['posted'] === 0 => self::EMPTY,
            $day['marked'] === 0 => self::NONE,
            $day['marked'] < $day['posted'] => self::PART,
            $day['pending'] > 0 => self::REVIEW,
            default => self::DONE,
        };
    }

    /** Filter value for one client's day: "none" / "part" / "done" (review counts as done). */
    public static function filterKey(string $state): ?string
    {
        return match ($state) {
            self::NONE => 'unmarked',
            self::PART => 'partial',
            self::DONE, self::REVIEW => 'marked',
            default => null,
        };
    }

    private static function blank(string $state): array
    {
        return [
            'state' => $state, 'posted' => 0, 'marked' => 0, 'pending' => 0,
            'day' => ['posted' => 0, 'marked' => 0],
            'night' => ['posted' => 0, 'marked' => 0],
            'any' => ['posted' => 0, 'marked' => 0],
        ];
    }
}

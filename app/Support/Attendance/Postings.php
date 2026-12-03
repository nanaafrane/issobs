<?php

namespace App\Support\Attendance;

use App\Models\Client;
use App\Models\employee;
use App\Models\GuardPosting;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Where a guard is posted on a given day, and whether they are employed that day: the one
 * answer every marking path and the month sheet use (docs/guard-attendance.md).
 *
 *  - Days the posting history covers (PostingHistory::since() onwards): guard_postings.
 *  - Days before it: the guard's current client, as before.
 *  - Employed: Employment (hire, last day employed, back at work), whatever the status today.
 */
final class Postings
{
    /** The client the guard was posted to that day (null: none, or not employed). */
    public static function clientOn(employee $guard, Carbon|string $date): ?int
    {
        $d = self::day($date);
        if (! Employment::worksOn($guard, $d)) {
            return null;
        }
        $since = PostingHistory::since();
        if ($since && $d >= $since && $d <= Carbon::today()->toDateString()) {
            $row = GuardPosting::where('employee_id', $guard->id)->where('started_on', '<=', $d)
                ->where(fn ($q) => $q->whereNull('ended_on')->orWhere('ended_on', '>=', $d))
                ->orderByDesc('id')->first(['client_id']);

            return $row ? (int) $row->client_id : null;
        }

        return (int) $guard->client_id ?: null;
    }

    public static function postedOn(employee $guard, Client $client, Carbon|string $date): bool
    {
        return self::clientOn($guard, $date) === (int) $client->id;
    }

    /**
     * A client's month, guard by guard: every guard posted there on at least one day of the
     * month (or now), with what each day was for them.
     *
     * @return array<int, array{here: array<int, true>, elsewhere: array<int, int>, ended: array<int, true>, before: array<int, true>}>
     *   day of month => true when posted here and employed; elsewhere: day => client id posted
     *   at; ended: days after the last day employed; before: days before joining
     */
    public static function month(Client $client, CarbonInterface $month, array $extraGuardIds = []): array
    {
        $start = Carbon::instance($month)->startOfMonth();
        $end = $start->copy()->endOfMonth()->startOfDay();
        $since = PostingHistory::since();
        $today = Carbon::today()->toDateString();

        // Guards with a posting here that month, guards posted here now, and any others asked for.
        $ids = array_map('intval', $extraGuardIds);
        if ($since) {
            $ids = array_merge($ids, GuardPosting::where('client_id', $client->id)
                ->where('started_on', '<=', $end->toDateString())
                ->where(fn ($q) => $q->whereNull('ended_on')->orWhere('ended_on', '>=', $start->toDateString()))
                ->pluck('employee_id')->map(fn ($i) => (int) $i)->all());
        }
        $ids = array_merge($ids, Roster::guards($client)->pluck('id')->map(fn ($i) => (int) $i)->all());
        $ids = array_values(array_unique($ids));
        if (! $ids) {
            return [];
        }

        $guards = employee::whereIn('id', $ids)->get(['id', 'name', 'client_id', 'status', 'status_date', 'updated_at'])->keyBy('id');
        $rows = $since ? GuardPosting::whereIn('employee_id', $ids)
            ->where('started_on', '<=', $end->toDateString())
            ->where(fn ($q) => $q->whereNull('ended_on')->orWhere('ended_on', '>=', $start->toDateString()))
            ->orderBy('id')->get(['employee_id', 'client_id', 'started_on', 'ended_on'])->groupBy('employee_id') : collect();

        $out = [];
        foreach ($guards as $id => $g) {
            $info = ['here' => [], 'elsewhere' => [], 'ended' => [], 'before' => []];
            for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
                $key = $d->toDateString();
                $n = $d->day;
                if (! Employment::worksOn($g, $key)) {
                    $windows = Employment::windows($g);
                    $joined = collect($windows)->contains(fn ($w) => $w[0] !== null && $w[0] > $key);
                    $endedBefore = collect($windows)->contains(fn ($w) => $w[1] !== null && $w[1] < $key);
                    $info[$endedBefore || ! $joined ? 'ended' : 'before'][$n] = true;
                    continue;
                }
                $at = null;
                if ($since && $key >= $since && $key <= $today) {
                    foreach ($rows->get($id, collect()) as $r) {
                        if ($r->started_on->toDateString() <= $key && ($r->ended_on === null || $r->ended_on->toDateString() >= $key)) {
                            $at = (int) $r->client_id;   // the latest matching row wins
                        }
                    }
                } else {
                    $at = (int) $g->client_id ?: null;   // before the history, or a day to come: as now
                }
                if ($at === (int) $client->id) {
                    $info['here'][$n] = true;
                } elseif ($at) {
                    $info['elsewhere'][$n] = $at;
                }
            }
            $out[$id] = $info;
        }

        return $out;
    }

    private static function day(Carbon|string $date): string
    {
        return $date instanceof Carbon ? $date->toDateString() : substr((string) $date, 0, 10);
    }
}

<?php

namespace App\Support\Attendance;

use App\Models\Attendance;
use App\Models\GuardPosting;
use App\Models\employee;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Where each guard was posted, on which shift, on any date - so a past month's
 * "posted" and "shortage" stay what they were, whatever has moved since.
 *
 *  Writing   record() after a guard's client, status or shift changes (employee model
 *            and Roster::setShift call it). repair() puts the history back in step with
 *            the roster for anything changed outside those paths; `staffing:postings`
 *            runs it nightly, and its first run starts the history.
 *
 *  Reading   postedForMonth(): guards posted to each client per shift, in the same shape
 *            as Roster::shiftCounts(); guardsForMonth(): each guard's client and shift.
 *            Both as of the month's last day (or today):
 *              - this month               the live roster (what Roster always showed)
 *              - since history started    guard_postings on that day
 *              - before history started   estimated from attendance: guards with their own
 *                                         (not overtime) shifts there that month, each counted
 *                                         once at the client he worked most; day and night
 *                                         both regularly = rotate.
 *            'source' says which, so screens can mark an estimate.
 */
class PostingHistory
{
    public const SOURCE_ROSTER = 'roster';
    public const SOURCE_HISTORY = 'history';
    public const SOURCE_ATTENDANCE = 'attendance';

    // ------------------------------------------------------------------ writing

    /** Bring one guard's open posting in step with his current client / status / shift. */
    public static function record(employee $employee, ?CarbonInterface $on = null, string $source = 'live'): void
    {
        if (! self::since()) {
            return;     // history not started yet: the first `staffing:postings` run takes everyone as they are
        }
        $on = Carbon::instance($on ?? Carbon::today())->startOfDay();
        $want = self::wanted($employee, Roster::shiftOf(...), $on);
        self::apply((int) $employee->id, $want, $on, $source);
    }

    /**
     * The day a change to a guard takes effect in the posting history: a termination ends the
     * posting after the last day employed, a re-instatement starts it on the day back at work,
     * a re-assignment on the date it was made from (employee->postedFrom). Else today.
     */
    public static function effectiveOn(employee $e): Carbon
    {
        if (($e->wasChanged('status') || $e->wasChanged('status_date')) && $e->status_date) {
            $date = Carbon::parse($e->status_date)->startOfDay();

            return $e->status === 'Terminated' ? $date->addDay() : $date;
        }
        if ($e->wasChanged('client_id') && $e->postedFrom) {
            return Carbon::parse($e->postedFrom)->startOfDay();
        }

        return Carbon::today();
    }

    /**
     * A termination / re-instatement undone (entered by mistake): one posting again, as if it
     * never happened, instead of a gap between the two halves.
     */
    public static function rejoin(employee $e): void
    {
        $rows = GuardPosting::where('employee_id', $e->id)->orderByDesc('started_on')->orderByDesc('id')->limit(2)->get();
        if ($rows->count() < 2) {
            return;
        }
        [$latest, $before] = [$rows[0], $rows[1]];
        if ($latest->ended_on === null && (int) $latest->client_id === (int) $before->client_id
            && ($latest->shift ?: null) === ($before->shift ?: null)) {
            DB::transaction(function () use ($latest, $before) {
                $latest->delete();
                $before->update(['ended_on' => null]);
            });
        }
    }

    /**
     * Repair every guard against the roster. The first run starts the history (source "start").
     *
     * @return array{opened:int, closed:int, changed:int}
     */
    public static function repair(?CarbonInterface $on = null): array
    {
        $on = Carbon::instance($on ?? Carbon::today())->startOfDay();
        $source = self::since() ? 'repair' : 'start';
        $out = ['opened' => 0, 'closed' => 0, 'changed' => 0];

        // Open postings, and postings ending on a day still to come (a termination entered ahead).
        $open = GuardPosting::where(fn ($q) => $q->whereNull('ended_on')->orWhere('ended_on', '>=', $on->toDateString()))
            ->orderBy('id')->get()->keyBy('employee_id');
        $active = Roster::workingToday(employee::query())->whereNotNull('client_id')->where('client_id', '>', 0)
            ->get(['id', 'client_id', 'status'])->keyBy('id');
        $shifts = self::shiftMap($active->all());

        foreach ($active->keys()->merge($open->keys())->unique() as $id) {
            $e = $active->get($id);
            $want = $e ? ['client_id' => (int) $e->client_id, 'shift' => $shifts[(int) $id] ?? null] : null;
            $have = $open->get($id);
            if (self::same($have, $want)) {
                continue;
            }
            $out[$have ? ($want ? 'changed' : 'closed') : 'opened']++;
            self::apply((int) $id, $want, $on, $source);
        }

        return $out;
    }

    /** The day history started (first `staffing:postings` run), or null if it has not. */
    public static function since(): ?string
    {
        $d = GuardPosting::where('source', 'start')->min('started_on');

        return $d ? substr((string) $d, 0, 10) : null;
    }

    // ------------------------------------------------------------------ reading

    /**
     * Guards posted per client and shift for a month, as of its last day (today for this month).
     *
     * @return array{counts: array<int, array{day:int, night:int, rotate:int, unset:int}>, source: string, as_of: string}
     */
    public static function postedForMonth(array $clientIds, CarbonInterface|string|null $month): array
    {
        return self::postedOn($clientIds, ShiftPlans::monthStart($month)->endOfMonth()->startOfDay());
    }

    /**
     * Each guard's posting for a month (as of its last day, or today): [employee_id => [client_id, shift]].
     * Filter by clients, by guards, or both.
     *
     * @return array{guards: array<int, array{client_id:int, shift:?string}>, source: string, as_of: string}
     */
    public static function guardsForMonth(CarbonInterface|string|null $month, ?array $clientIds = null, ?array $employeeIds = null): array
    {
        $end = ShiftPlans::monthStart($month)->endOfMonth()->startOfDay();

        return self::guardsOn($end, $clientIds, $employeeIds);
    }

    /** Guards posted per client and shift on one date (today or later = the live roster). */
    public static function postedOn(array $clientIds, CarbonInterface $on): array
    {
        $g = self::guardsOn($on, $clientIds);
        $counts = [];
        foreach ($g['guards'] as $row) {
            $counts[$row['client_id']] ??= ['day' => 0, 'night' => 0, 'rotate' => 0, 'unset' => 0];
            $counts[$row['client_id']][isset(Roster::SHIFTS[$row['shift']]) ? $row['shift'] : 'unset']++;
        }

        return ['counts' => $counts, 'source' => $g['source'], 'as_of' => $g['as_of']];
    }

    /** Each guard's posting on a date; before the history, estimated from that date's month of attendance. */
    public static function guardsOn(CarbonInterface $on, ?array $clientIds = null, ?array $employeeIds = null): array
    {
        $today = Carbon::today();
        $asOf = Carbon::instance($on)->startOfDay();
        $asOf = $asOf->lt($today) ? $asOf : $today;
        $start = $asOf->copy()->startOfMonth();
        $end = $start->copy()->endOfMonth()->startOfDay();
        $clientIds = $clientIds === null ? null : array_values(array_unique(array_map('intval', $clientIds)));
        $employeeIds = $employeeIds === null ? null : array_values(array_unique(array_map('intval', $employeeIds)));
        $since = self::since();

        if ($asOf->gte($today)) {
            $source = self::SOURCE_ROSTER;
            $guards = self::fromRoster($clientIds, $employeeIds);
        } elseif ($since && $asOf->toDateString() >= $since) {
            $source = self::SOURCE_HISTORY;
            $guards = self::fromHistory($asOf, $clientIds, $employeeIds);
        } else {
            $source = self::SOURCE_ATTENDANCE;
            $guards = self::fromAttendance($start, $end, $clientIds, $employeeIds);
        }

        return ['guards' => $guards, 'source' => $source, 'as_of' => $asOf->toDateString()];
    }

    private static function fromRoster(?array $clientIds, ?array $employeeIds): array
    {
        $q = Roster::workingToday(employee::query())->whereNotNull('client_id')->where('client_id', '>', 0);
        if ($clientIds !== null) {
            $q->whereIn('client_id', $clientIds ?: [0]);
        }
        if ($employeeIds !== null) {
            $q->whereIn('id', $employeeIds ?: [0]);
        }
        $active = $q->get(['id', 'client_id'])->all();
        $shifts = self::shiftMap($active);
        $out = [];
        foreach ($active as $e) {
            $out[(int) $e->id] = ['client_id' => (int) $e->client_id, 'shift' => $shifts[(int) $e->id] ?? null];
        }

        return $out;
    }

    private static function fromHistory(CarbonInterface $on, ?array $clientIds, ?array $employeeIds): array
    {
        $date = $on->toDateString();
        $q = GuardPosting::where('started_on', '<=', $date)
            ->where(fn ($q) => $q->whereNull('ended_on')->orWhere('ended_on', '>=', $date));
        if ($clientIds !== null) {
            $q->whereIn('client_id', $clientIds ?: [0]);
        }
        if ($employeeIds !== null) {
            $q->whereIn('employee_id', $employeeIds ?: [0]);
        }
        $out = [];
        foreach ($q->orderByDesc('id')->get(['employee_id', 'client_id', 'shift']) as $r) {
            $out[(int) $r->employee_id] ??= ['client_id' => (int) $r->client_id, 'shift' => $r->shift ?: null];
        }

        return $out;
    }

    /** Estimate before the history: each guard's own (non-overtime) present shifts that month. */
    private static function fromAttendance(CarbonInterface $start, CarbonInterface $end, ?array $clientIds, ?array $employeeIds): array
    {
        $q = DB::table('attendances')->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
            ->where('status', Attendance::PRESENT)->whereNull('overtime_id');
        if ($employeeIds !== null) {
            $q->whereIn('employee_id', $employeeIds ?: [0]);
        }
        if ($clientIds !== null) {
            // Every client the guards worked at counts, so each is placed where he worked most.
            $q->whereIn('employee_id', DB::table('attendances')->select('employee_id')->whereIn('client_id', $clientIds ?: [0])
                ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
                ->where('status', Attendance::PRESENT)->whereNull('overtime_id'));
        }
        $byGuard = [];
        foreach ($q->selectRaw('employee_id, client_id, shift, COUNT(*) as n')->groupBy('employee_id', 'client_id', 'shift')->get() as $r) {
            $byGuard[(int) $r->employee_id][(int) $r->client_id][$r->shift] = (int) $r->n;
        }
        $out = [];
        foreach ($byGuard as $eid => $clients) {
            uasort($clients, fn ($a, $b) => array_sum($b) <=> array_sum($a));
            $c = array_key_first($clients);
            if ($clientIds !== null && ! in_array($c, $clientIds, true)) {
                continue;
            }
            $day = $clients[$c]['day'] ?? 0;
            $night = $clients[$c]['night'] ?? 0;
            $total = $day + $night;
            // Both shifts regularly (a quarter or more each) = rotate; otherwise the shift he mostly worked.
            $shift = $day >= $total / 4 && $night >= $total / 4 ? 'rotate' : ($day >= $night ? 'day' : 'night');
            $out[$eid] = ['client_id' => $c, 'shift' => $shift];
        }

        return $out;
    }

    // ------------------------------------------------------------------ internals

    /** @return array{client_id:int, shift:?string}|null */
    private static function wanted(employee $e, callable $shiftOf, ?Carbon $on = null): ?array
    {
        // Terminated with the last day employed on or after $on: still posted that day.
        $stillThere = $e->status === 'Terminated' && $e->status_date && $on
            && Carbon::parse($e->status_date)->toDateString() >= $on->toDateString();
        if ((! in_array($e->status, Roster::ACTIVE_STATUSES, true) && ! $stillThere) || ! (int) $e->client_id) {
            return null;
        }
        $client = \App\Models\Client::find($e->client_id);

        return $client ? ['client_id' => (int) $client->id, 'shift' => $shiftOf($e, $client)] : null;
    }

    private static function same(?GuardPosting $have, ?array $want): bool
    {
        if (! $have || ! $want) {
            return ! $have && ! $want;
        }

        return (int) $have->client_id === $want['client_id'] && ($have->shift ?: null) === ($want['shift'] ?: null);
    }

    private static function apply(int $employeeId, ?array $want, Carbon $on, string $source): void
    {
        DB::transaction(function () use ($employeeId, $want, $on, $source) {
            if (! $want) {
                // Not posted from $on (terminated, or no client): nothing from that day on,
                // whatever was recorded after it (a termination entered after the guard left).
                $day = $on->toDateString();
                GuardPosting::where('employee_id', $employeeId)->where('started_on', '>=', $day)->delete();
                GuardPosting::where('employee_id', $employeeId)->where('started_on', '<', $day)
                    ->where(fn ($q) => $q->whereNull('ended_on')->orWhere('ended_on', '>=', $day))
                    ->update(['ended_on' => $on->copy()->subDay()->toDateString()]);

                return;
            }
            $open = GuardPosting::where('employee_id', $employeeId)
                ->where(fn ($q) => $q->whereNull('ended_on')->orWhere('ended_on', '>=', $on->toDateString()))
                ->orderByDesc('id')->lockForUpdate()->get();
            $have = $open->first();
            // Never more than one open row: extra ones end with the first.
            foreach ($open->slice(1) as $extra) {
                $extra->update(['ended_on' => max($extra->started_on->toDateString(), $on->copy()->subDay()->toDateString())]);
            }
            if (self::same($have, $want)) {
                if ($have && $have->ended_on !== null) {
                    $have->update(['ended_on' => null]);   // a termination ahead was withdrawn
                }

                return;
            }
            if ($have) {
                if ($have->started_on->gte($on)) {
                    // Changed again on the day it started: that day's row is corrected, not split.
                    if ($want) {
                        $have->update(['client_id' => $want['client_id'], 'shift' => $want['shift'], 'user_id' => Auth::id()]);

                        return;
                    }
                    $have->delete();

                    return;
                }
                $have->update(['ended_on' => $on->copy()->subDay()->toDateString()]);
            }
            if ($want) {
                GuardPosting::create(['employee_id' => $employeeId, 'client_id' => $want['client_id'], 'shift' => $want['shift'],
                    'started_on' => $on->toDateString(), 'source' => $source, 'user_id' => Auth::id()]);
            }
        });
    }

    /** [employee_id => shift] at each guard's current client (latest client_employee row wins). */
    private static function shiftMap(array $employees): array
    {
        $out = [];
        $home = [];
        foreach ($employees as $e) {
            $home[(int) $e->id] = (int) $e->client_id;
        }
        foreach (array_chunk(array_keys($home), 1000) as $chunk) {
            $rows = DB::table('client_employee')->whereIn('employee_id', $chunk)->whereNotNull('shift')
                ->orderBy('id')->get(['employee_id', 'client_id', 'shift']);
            foreach ($rows as $r) {
                if (($home[(int) $r->employee_id] ?? 0) === (int) $r->client_id) {
                    $out[(int) $r->employee_id] = $r->shift;
                }
            }
        }

        return $out;
    }
}

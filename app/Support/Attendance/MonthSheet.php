<?php

namespace App\Support\Attendance;

use App\Models\Attendance;
use App\Models\Client;
use App\Models\ClientShiftPlan;
use App\Models\employee;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * One client's month, laid out like the Excel time sheet: a row per guard, a
 * column per day, plus totals and day-by-day cover against the shift plan.
 *
 * Differences from the spreadsheet, on purpose:
 *  - Absent counts only days marked absent. The sheet used "31 - present", which
 *    made a new recruit's days before joining (the "-" cells) count as absent.
 *  - OFF / SICK / PASS are kept apart from present but still count as paid days
 *    (the sheet's legend gives each of them 1).
 *  - Overtime on the guard's other shift is extra work: his own shift that day still has to be
 *    marked (OwnShift), so the day shows "-" and counts as blank, not "M".
 *  - Scans held for review ("?") count for nothing until operations approve them.
 */
class MonthSheet
{
    public Carbon $month;
    public ?ClientShiftPlan $plan;
    /** @var array<int, array{date: Carbon, day: int, weekday: string, future: bool}> */
    public array $days = [];
    /** @var array<int, array> */
    public array $rows = [];
    /** @var array<int, array{day: int, night: int}> present guards per date and shift */
    public array $cover = [];
    public array $totals = [];
    /** @var array<int, string> names of the other clients guards were posted at this month */
    public array $clientNames = [];

    public function __construct(public Client $client, CarbonInterface|string|null $month)
    {
        $this->month = ShiftPlans::monthStart($month);
        $this->plan = ShiftPlans::forMonth($client->id, $this->month);
        $this->build();
    }

    private function build(): void
    {
        $end = $this->month->copy()->endOfMonth()->startOfDay();
        $today = Carbon::today();
        for ($d = $this->month->copy(); $d->lte($end); $d->addDay()) {
            $this->days[$d->day] = ['date' => $d->copy(), 'day' => $d->day, 'weekday' => $d->format('D'), 'future' => $d->gt($today)];
            $this->cover[$d->day] = ['day' => 0, 'night' => 0];
        }

        $records = Attendance::where('client_id', $this->client->id)
            ->whereBetween('work_date', [$this->month->toDateString(), $end->toDateString()])
            ->get()
            ->groupBy('employee_id');

        // Each guard's days here (docs/guard-attendance.md): posted here and employed that day.
        $postings = Postings::month($this->client, $this->month, $records->keys()->all());

        // Guards posted now, guards posted here on some day of the month, and anyone with
        // records this month who has since moved on.
        $guards = Roster::guards($this->client)->keyBy('id');
        $former = collect(array_keys($postings))->merge($records->keys())->unique()->diff($guards->keys())->all();
        if ($former) {
            foreach (employee::whereIn('id', $former)->orderBy('name')->get(['id', 'name', 'phone_number', 'location', 'client_id', 'status', 'status_date', 'updated_at']) as $e) {
                $e->attendance_shift = null;
                $e->former = true;
                $guards[$e->id] = $e;
            }
        }

        // Where guards posted here were on days they worked somewhere else (moved / relief / overtime cover),
        // so the home sheet shows "M" instead of a blank or an absence. Only their days here count.
        $away = Attendance::with('client:id,name,business_name')
            ->whereIn('employee_id', $guards->keys()->all() ?: [0])
            ->where('client_id', '!=', $this->client->id)
            ->whereBetween('work_date', [$this->month->toDateString(), $end->toDateString()])
            ->get()
            ->groupBy('employee_id');

        $elapsed = collect($this->days)->reject(fn ($d) => $d['future'])->count();
        $sum = ['worked' => 0, 'paid' => 0, 'absent' => 0, 'pending' => 0, 'unmarked' => 0, 'moved' => 0, 'own_open' => 0];

        foreach ($guards as $guard) {
            /** @var Collection $mine */
            $mine = $records->get($guard->id, collect());
            $cells = [];
            foreach ($mine as $r) {
                $cells[$r->work_date->day][$r->shift] = $r;
                if ($r->status === Attendance::PRESENT) {
                    $this->cover[$r->work_date->day][$r->shift]++;
                }
            }

            $p = $postings[$guard->id] ?? null;
            // No posting information (before the history, guard not posted here): every day as before.
            $here = $p ? $p['here'] : array_fill_keys(array_keys($this->days), true);
            // Days he worked at another client: "M" when that was instead of his own shift. Overtime
            // on his other shift ($extraCells) is not: that day's own shift is still to be marked ($open).
            $awayCells = $extraCells = $open = [];
            $awayByDay = [];
            foreach ($away->get($guard->id, collect()) as $r) {
                if (isset($here[$r->work_date->day])) {
                    $awayByDay[$r->work_date->day][$r->shift] = $r;
                }
            }
            foreach (array_keys($here) as $day) {
                $elsewhere = $awayByDay[$day] ?? [];
                $shift = OwnShift::openShift([...array_values($cells[$day] ?? []), ...array_values($elsewhere)], $guard->attendance_shift);
                if ($shift) {
                    $open[$day] = $shift;
                }
                if ($elsewhere && ! $shift && ! isset($cells[$day])) {
                    $awayCells[$day] = $elsewhere;
                } elseif ($elsewhere) {
                    $extraCells[$day] = $elsewhere;
                }
            }
            // Days that are not this guard's here: posted at another client, after the last day
            // employed, or before joining. Shown greyed, not markable (a record there stays visible).
            $offCells = [];
            if ($p) {
                foreach ($this->days as $n => $_) {
                    if (isset($here[$n]) || isset($cells[$n])) {
                        continue;
                    }
                    $offCells[$n] = match (true) {
                        isset($p['ended'][$n]) => ['kind' => 'ended'],
                        isset($p['before'][$n]) => ['kind' => 'before'],
                        isset($p['elsewhere'][$n]) => ['kind' => 'elsewhere', 'client_id' => $p['elsewhere'][$n]],
                        default => ['kind' => 'none'],
                    };
                }
            }

            $row = [
                'employee' => $guard,
                'away' => $awayCells,
                // Also worked elsewhere that day (shown on hover); and own shifts still to be marked: day => shift.
                'extra' => $extraCells,
                'open' => $open,
                'own_open' => count(array_filter(array_keys($open), fn ($day) => ! $this->days[$day]['future'])),
                'moved' => count(array_filter(array_keys($awayCells), fn ($day) => ! $this->days[$day]['future'])),
                // Not posted here; worked here on shifts they were moved from their own post.
                'relief' => (bool) ($guard->former ?? false) && $mine->contains(fn ($r) => $r->moved_from_client_id),
                'shift' => $guard->attendance_shift,
                'former' => (bool) ($guard->former ?? false),
                // Not posted here, and every record this month came from an overtime entry: a guard who covered a gap.
                'ot_cover' => (bool) ($guard->former ?? false) && $mine->isNotEmpty() && $mine->every(fn ($r) => $r->overtime_id),
                'cells' => $cells,
                'off' => $offCells,
                'span' => self::span($here, count($this->days)),
                'worked' => $mine->where('status', Attendance::PRESENT)->count(),
                'paid' => $mine->whereIn('status', Attendance::PAID)->count(),
                'absent' => $mine->where('status', Attendance::ABSENT)->count(),
                'pending' => $mine->where('status', Attendance::PENDING)->count(),
            ];
            // Unmarked: this guard's own days here so far with nothing on them.
            $row['unmarked'] = collect(array_keys($here))
                ->filter(fn ($day) => ! $this->days[$day]['future'] && (isset($open[$day]) || (! isset($cells[$day]) && ! isset($awayCells[$day]))))->count();

            foreach ($sum as $k => $_) {
                $sum[$k] += $row[$k];
            }
            $this->rows[] = $row;
        }

        // Guards who covered here while off duty: OFF stays on their own row (here or at their own
        // client), and the cover is listed again on its own "O.T cover" row (OvertimeAttendanceSync).
        $covers = OvertimeAttendanceSync::offDutyCovers([$this->client->id], $this->month->toDateString(), $end->toDateString())
            ->groupBy('employee_id');
        $coverGuards = $covers->isEmpty() ? collect()
            : employee::whereIn('id', $covers->keys()->all())->get(['id', 'name', 'phone_number', 'location', 'client_id', 'status', 'status_date', 'updated_at'])->keyBy('id');
        foreach ($covers->sortBy(fn ($l, $id) => $coverGuards->get($id)?->name) as $eid => $links) {
            $guard = $coverGuards->get($eid);
            if (! $guard) {
                continue;
            }
            $guard->attendance_shift = null;
            $guard->former = true;
            $cells = [];
            $worked = $pending = 0;
            foreach ($links as $l) {
                $approved = $l->status_3 === 'approved';
                $r = new Attendance();
                $r->forceFill([
                    'employee_id' => (int) $eid, 'client_id' => $this->client->id, 'work_date' => $l->work_date->toDateString(), 'shift' => $l->shift,
                    'status' => $approved ? Attendance::PRESENT : Attendance::PENDING, 'reason' => 'Present', 'source' => 'overtime',
                    'overtime_id' => (int) $l->overtime_id,
                    'flags' => $approved ? null : ['Overtime #' . $l->overtime_id . ' (covering while off duty): awaiting overtime approval'],
                    'note' => $approved ? 'Overtime #' . $l->overtime_id . ', approved: covered here while off duty (OFF stays on his own row)' : null,
                ]);
                $day = $l->work_date->day;
                if (! isset($this->days[$day])) {
                    continue;
                }
                $cells[$day][$l->shift] = $r;
                if ($approved) {
                    $this->cover[$day][$l->shift]++;
                    $worked++;
                } else {
                    $pending++;
                }
            }
            $offCells = [];
            foreach ($this->days as $n => $_) {
                if (! isset($cells[$n])) {
                    $offCells[$n] = ['kind' => 'ot'];
                }
            }
            $row = [
                'employee' => $guard, 'away' => [], 'extra' => [], 'open' => [], 'own_open' => 0, 'moved' => 0, 'relief' => false, 'shift' => null, 'former' => true,
                'ot_cover' => true, 'offduty_cover' => true,
                'cells' => $cells, 'off' => $offCells, 'span' => null,
                'worked' => $worked, 'paid' => 0, 'absent' => 0, 'pending' => $pending, 'unmarked' => 0,
            ];
            $sum['worked'] += $worked;
            $sum['pending'] += $pending;
            $this->rows[] = $row;
        }

        $otherIds = collect($this->rows)->flatMap(fn ($r) => collect($r['off'])->pluck('client_id'))->filter()->unique()->all();
        $this->clientNames = $otherIds ? Client::whereIn('id', $otherIds)->get(['id', 'name', 'business_name'])
            ->mapWithKeys(fn ($c) => [$c->id => $c->business_name ?: $c->name])->all() : [];

        $dayReq = (int) ($this->plan->day_guards ?? 0);
        $nightReq = (int) ($this->plan->night_guards ?? 0);
        $shortfall = 0;
        foreach ($this->days as $n => $d) {
            if (! $d['future']) {
                $shortfall += max(0, $dayReq - $this->cover[$n]['day']) + max(0, $nightReq - $this->cover[$n]['night']);
            }
        }

        // Posted as of the month's last day (or today): a past month keeps its own figures.
        $postedFor = PostingHistory::postedForMonth([$this->client->id], $this->month);
        $posted = $postedFor['counts'][$this->client->id] ?? ['day' => 0, 'night' => 0, 'rotate' => 0, 'unset' => 0];
        $postedTotal = array_sum($posted);

        $this->totals = $sum + [
            'required' => $dayReq + $nightReq,
            'required_day' => $dayReq,
            'required_night' => $nightReq,
            'posted' => $postedTotal,
            'posted_by_shift' => $posted,
            'posted_source' => $postedFor['source'],
            // "TOTAL SHORTAGES" on the Excel sheet: guards the plan needs that are not posted.
            'shortage' => Roster::shortage($dayReq, $nightReq, $posted),
            'elapsed_days' => $elapsed,
            'required_guard_days' => ($dayReq + $nightReq) * $elapsed,
            // Shift slots nobody was present for, so far this month (what an ABSENT DEDUCTION would bill).
            'uncovered_guard_days' => $shortfall,
        ];
    }

    /** Code for a day the guard worked at another client: "M" (moved / relief / cover elsewhere). */
    public const AWAY_CODE = 'M';

    /** In place of the guard's own shift while it is not marked and only his overtime is on the day. */
    public const OPEN_CODE = '-';

    /** What one day shows for a row: "M", "P", "-" (own shift to be marked), "-/P?" (and overtime here that night), ... */
    public static function text(array $row, int $day): string
    {
        if (! empty($row['away'][$day])) {
            return self::AWAY_CODE;
        }
        $code = self::code($row['cells'][$day] ?? []);
        $open = $row['open'][$day] ?? null;
        if (! $open) {
            return $code;
        }

        return $code === '' ? self::OPEN_CODE : ($open === 'day' ? self::OPEN_CODE . '/' . $code : $code . '/' . self::OPEN_CODE);
    }

    /** Hover text for a day whose own shift is still to be marked. */
    public static function openTitle(string $shift, array $extra): string
    {
        return 'His own ' . $shift . ' shift here is not marked yet'
            . ($extra ? '. ' . self::awayTitle($extra) : ' (only his overtime is)') . '. Click to mark it.';
    }

    /** Hover text for an away day: "Moved to DVLA HQ: present, day shift". */
    public static function awayTitle(array $away): string
    {
        return collect($away)->map(function ($r, $shift) {
            $where = $r->client?->business_name ?: $r->client?->name ?: 'another client';

            return ($r->moved_from_client_id ? 'Moved to ' : 'At ') . $where . ': '
                . strtolower(Attendance::LABELS[$r->status] ?? $r->status) . ', ' . $shift . ' shift'
                . ($r->overtime_id ? ' (overtime #' . $r->overtime_id . ')' : '');
        })->implode(' / ');
    }

    /** Grid code for one guard on one day: "P", "A", "OFF", "?", "P/P" for a double shift, "" when unmarked. */
    public static function code(array $cell): string
    {
        return collect(['day', 'night'])
            ->filter(fn ($s) => isset($cell[$s]))
            ->map(function ($s) use ($cell) {
                $r = $cell[$s];
                // Overtime awaiting approval: show the reason it will become, e.g. "S?".
                if ($r->status === Attendance::PENDING && $r->overtime_id && ($to = ShiftReasons::guardStatus($r->reason) ?? ($r->reason === 'Present' ? Attendance::PRESENT : null))) {
                    return Attendance::CODES[$to] . '?';
                }

                return Attendance::CODES[$r->status] ?? '?';
            })
            ->implode('/');
    }

    /** CSS class for a cell, from the "worst" status in it. */
    public static function css(array $cell): string
    {
        $statuses = collect($cell)->pluck('status');
        foreach ([Attendance::PENDING => 'att-pending', Attendance::ABSENT => 'att-absent', Attendance::TERMINATED => 'att-terminated', Attendance::PRESENT => 'att-present'] as $s => $css) {
            if ($statuses->contains($s)) {
                return $css;
            }
        }

        return $statuses->isEmpty() ? '' : 'att-leave';
    }

    /** "1–14", "from 15", "to 10" or null (the whole month): the guard's days here, for the row label. */
    public static function span(array $here, int $daysInMonth): ?string
    {
        if (! $here) {
            return 'no days here';
        }
        $days = array_keys($here);
        sort($days);
        [$first, $last] = [reset($days), end($days)];
        $continuous = count($days) === $last - $first + 1;
        if ($first === 1 && $last === $daysInMonth && $continuous) {
            return null;
        }
        if (! $continuous) {
            return count($days) . ' days';
        }

        return match (true) {
            $first === 1 => 'to ' . $last,
            $last === $daysInMonth => 'from ' . $first,
            default => $first . '–' . $last,
        };
    }

    /** Text for a day that is not the guard's here. */
    public static function offTitle(array $off, array $clientNames): string
    {
        return match ($off['kind']) {
            'ended' => 'After the last day employed: nothing can be marked',
            'before' => 'Before joining: nothing can be marked',
            'elsewhere' => 'Posted at ' . ($clientNames[$off['client_id']] ?? 'another client') . ' that day: mark it on that sheet',
            'ot' => 'No overtime cover here that day',
            default => 'Not posted here that day',
        };
    }
}

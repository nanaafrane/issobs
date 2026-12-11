<?php

namespace App\Support\Attendance;

use App\Models\Attendance;
use App\Models\Client;
use App\Models\Overtime;
use App\Models\employee;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The one place that decides whether a client was properly staffed in a month.
 * Attendance, overtime, salaries, the client page and the dashboards all read it, so the
 * same client never shows two different answers. Nothing here is typed in by hand: the
 * only input is the client's shift plan; the rest comes from postings and attendance.
 *
 *  Short       guards the plan needs minus guards posted (Roster::shortage), with "posted"
 *              taken as of the month's last day from PostingHistory - so a past month does
 *              not change when guards move later.
 *
 *  Each shift  every day so far (up to yesterday; today is still running) and each shift
 *  the plan    asks guards for, one state:
 *              staffed  enough guards present on their own shift
 *              relief   filled with help: an overtime cover / relief guard
 *              double   filled only because a guard worked back-to-back shifts
 *              vacant   fewer guards present than the plan needs
 *
 *  Double      a guard's present shifts, anywhere, in time order (day 1, night 1, day 2,
 *  duty        ...) form a chain wherever they follow each other with no gap. In a chain,
 *              the shifts that are not his own shift are double duty (night after his day,
 *              day after his night, or the day between two of his nights). When his own
 *              shift is not known, or he rotates, every second shift of a chain is.
 *              A guard posted on days who also works every night: one double duty a day.
 *
 *  Paid?       each double duty is matched with an overtime entry for that guard, date and
 *              shift: approved, in review, rejected, or missing (nobody entered it).
 *
 *  Status      the month's worst shift state (vacant > double > relief > staffed); "short"
 *              when guards are missing but no shift of the month has been counted yet;
 *              "no_plan" when the client has no shift plan; "no_data" when nothing at all was
 *              marked for the client that month (not on attendance yet): its shifts are not
 *              counted as vacant, and a "posted" that could only be estimated from attendance
 *              is not reported as short.
 */
class StaffingMonth
{
    public const STAFFED = 'staffed';
    public const RELIEF = 'relief';
    public const DOUBLE = 'double';
    public const VACANT = 'vacant';
    public const SHORT = 'short';
    public const NO_PLAN = 'no_plan';
    public const NO_DATA = 'no_data';

    /** Worst first. */
    public const SEVERITY = [self::VACANT => 4, self::DOUBLE => 3, self::RELIEF => 2, self::SHORT => 2, self::STAFFED => 1, self::NO_DATA => 0, self::NO_PLAN => 0];

    public const LABELS = [
        self::STAFFED => 'Staffed',
        self::RELIEF => 'Covered by relief',
        self::DOUBLE => 'Covered by double duty',
        self::VACANT => 'Vacant shifts',
        self::SHORT => 'Short',
        self::NO_PLAN => 'No plan',
        self::NO_DATA => 'No attendance marked',
    ];

    /**
     * @param  iterable<Client>|array<int>  $clients  models or ids
     * @return Collection<int, array> keyed by client id
     */
    public static function forClients(iterable $clients, CarbonInterface|string|null $month): Collection
    {
        $ids = collect($clients)->map(fn ($c) => (int) (is_object($c) ? $c->id : $c))->unique()->values()->all();
        $start = ShiftPlans::monthStart($month);
        $end = $start->copy()->endOfMonth()->startOfDay();
        $today = Carbon::today();
        $lastDay = $end->lt($today) ? $end : $today->copy()->subDay();
        $days = $lastDay->lt($start) ? [] : iterator_to_array(\Carbon\CarbonPeriod::create($start, $lastDay));

        $plans = ShiftPlans::forMonthMany($ids, $start);
        $posted = PostingHistory::postedForMonth($ids, $start);

        // Present shifts at these clients; then every present shift of those guards anywhere
        // (and the night before the 1st), for the back-to-back chains.
        $here = $ids && $days ? DB::table('attendances')->whereIn('client_id', $ids)->where('status', Attendance::PRESENT)
            ->whereBetween('work_date', [$start->toDateString(), $lastDay->toDateString()])
            ->get(['id', 'client_id', 'employee_id', 'work_date', 'shift', 'overtime_id', 'moved_from_client_id'])
            ->each(fn ($r) => $r->work_date = substr((string) $r->work_date, 0, 10)) : collect();
        // Approved covers by off-duty guards (their OFF stays on their own row): relief at the post covered.
        if ($ids && $days) {
            foreach (OvertimeAttendanceSync::offDutyCovers($ids, $start->toDateString(), $lastDay->toDateString()) as $l) {
                if ($l->status_3 === 'approved') {
                    $here->push((object) ['id' => 0, 'client_id' => (int) $l->client_id, 'employee_id' => (int) $l->employee_id,
                        'work_date' => $l->work_date->toDateString(), 'shift' => $l->shift, 'overtime_id' => (int) $l->overtime_id, 'moved_from_client_id' => null]);
                }
            }
        }
        $guardIds = $here->pluck('employee_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $extra = self::doubleDuties($guardIds, $start, $lastDay);
        $paid = self::overtimeFor($here, $extra);
        $names = $guardIds ? employee::whereIn('id', $guardIds)->pluck('name', 'id')->all() : [];

        $byClient = $here->groupBy('client_id');
        // Anything marked at all (present, absent, off, ...) for each client in the counted days.
        $marked = $ids && $days ? DB::table('attendances')->whereIn('client_id', $ids)
            ->whereBetween('work_date', [$start->toDateString(), $lastDay->toDateString()])
            ->selectRaw('client_id, COUNT(*) as n')->groupBy('client_id')->pluck('n', 'client_id')->all() : [];

        return collect($ids)->mapWithKeys(function (int $id) use ($plans, $posted, $byClient, $marked, $days, $extra, $paid, $names, $start) {
            $plan = $plans->get($id);
            $dayReq = (int) ($plan->day_guards ?? 0);
            $nightReq = (int) ($plan->night_guards ?? 0);
            $p = $posted['counts'][$id] ?? ['day' => 0, 'night' => 0, 'rotate' => 0, 'unset' => 0];
            $rows = ($byClient->get($id) ?? collect())->groupBy(fn ($r) => $r->work_date . '|' . $r->shift);

            $noData = $days && ! (int) ($marked[$id] ?? 0);
            $slots = [];
            $totals = [self::STAFFED => 0, self::RELIEF => 0, self::DOUBLE => 0, self::VACANT => 0, 'vacant_guard_shifts' => 0, 'required_shifts' => 0];
            $doubles = [];
            foreach ($days as $d) {
                $date = $d->toDateString();
                foreach (['day' => $dayReq, 'night' => $nightReq] as $shift => $required) {
                    $present = $rows->get($date . '|' . $shift) ?? collect();
                    $own = $relief = $double = 0;
                    foreach ($present as $r) {
                        $key = (int) $r->employee_id . '|' . $date . '|' . $shift;
                        if (isset($extra[$key])) {
                            $double++;
                            $doubles[] = [
                                'employee_id' => (int) $r->employee_id, 'name' => $names[(int) $r->employee_id] ?? ('Guard #' . $r->employee_id),
                                'date' => $date, 'shift' => $shift, 'attendance_id' => (int) $r->id,
                            ] + ($paid[$key] ?? ['overtime_id' => null, 'overtime_state' => 'missing']);
                        } elseif ($r->overtime_id || $r->moved_from_client_id) {
                            $relief++;
                        } else {
                            $own++;
                        }
                    }
                    if ($required <= 0 || $noData) {
                        continue;
                    }
                    $count = $own + $relief + $double;
                    $state = match (true) {
                        $count < $required => self::VACANT,
                        $own >= $required => self::STAFFED,
                        $own + $relief >= $required => self::RELIEF,
                        default => self::DOUBLE,
                    };
                    $slots[$date][$shift] = ['required' => $required, 'present' => $count, 'own' => $own, 'relief' => $relief, 'double' => $double, 'state' => $state];
                    $totals[$state]++;
                    $totals['required_shifts']++;
                    $totals['vacant_guard_shifts'] += max(0, $required - $count);
                }
            }

            // Not on attendance that month: an estimate from attendance has nothing to go on.
            $shortage = $noData && $posted['source'] === PostingHistory::SOURCE_ATTENDANCE ? 0 : Roster::shortage($dayReq, $nightReq, $p);
            $status = match (true) {
                ! $plan => self::NO_PLAN,
                $noData => self::NO_DATA,
                $totals['required_shifts'] === 0 => $shortage > 0 ? self::SHORT : self::STAFFED,
                default => collect([self::VACANT, self::DOUBLE, self::RELIEF])->first(fn ($s) => $totals[$s] > 0) ?? self::STAFFED,
            };
            $pay = collect($doubles)->countBy('overtime_state')->all();

            return [$id => [
                'client_id' => $id,
                'month' => $start->format('Y-m'),
                'plan' => $plan,
                'has_plan' => (bool) $plan,
                'required_day' => $dayReq,
                'required_night' => $nightReq,
                'required' => $dayReq + $nightReq,
                'posted' => array_sum($p),
                'posted_by_shift' => $p,
                'posted_source' => $posted['source'],
                'posted_as_of' => $posted['as_of'],
                'shortage' => $shortage,
                'status' => $status,
                'label' => self::label($status, $shortage),
                'counted_days' => count($days),
                'slots' => $slots,
                'totals' => $totals,
                'doubles' => $doubles,
                'double_pay' => ['approved' => $pay['approved'] ?? 0, 'review' => $pay['review'] ?? 0,
                    'rejected' => $pay['rejected'] ?? 0, 'missing' => $pay['missing'] ?? 0],
            ]];
        });
    }

    public static function forClient(Client|int $client, CarbonInterface|string|null $month): array
    {
        return self::forClients([$client], $month)->first();
    }

    /**
     * What the staffing panel shows for one client's month (JSON for the side panel).
     * Plain words and ready-made numbers, so every page shows exactly the same thing.
     */
    public static function panel(array $s, Client $client): array
    {
        $month = Carbon::parse($s['month'] . '-01');
        $source = [
            PostingHistory::SOURCE_ROSTER => 'today',
            PostingHistory::SOURCE_HISTORY => 'on ' . Carbon::parse($s['posted_as_of'])->format('j M'),
            PostingHistory::SOURCE_ATTENDANCE => 'estimated from attendance',
        ][$s['posted_source']] ?? '';
        $days = [];
        for ($d = $month->copy(); $d->month === $month->month; $d->addDay()) {
            $slot = $s['slots'][$d->toDateString()] ?? [];
            $days[] = ['d' => $d->day, 'w' => $d->format('D'),
                'day' => $slot['day']['state'] ?? null, 'night' => $slot['night']['state'] ?? null,
                'tip' => $d->format('D j M') . collect($slot)->map(fn ($x, $sh) => ' · ' . ucfirst($sh) . ': ' . $x['present'] . ' of ' . $x['required']
                    . ' (' . strtolower(self::LABELS[$x['state']]) . ')')->implode('')];
        }
        $ot = ['approved' => 'Approved', 'review' => 'In review', 'rejected' => 'Rejected', 'missing' => 'No overtime entry'];

        // Billing, for Finance: guards on this month's invoices against the plan. A flag only.
        $invoices = \App\Models\Invoice::where('client_id', $client->id)
            ->whereBetween('invoice_month', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])->pluck('id');
        $billed = $invoices->isEmpty() ? null : (float) \App\Support\InvoiceGuards::total($invoices);
        $billing = null;
        if ($billed !== null && $s['has_plan']) {
            $b = rtrim(rtrim(number_format($billed, 2, '.', ''), '0'), '.');
            $billing = match (true) {
                $billed > $s['required'] => ['warn' => true, 'text' => 'Billed ' . $b . ' guards on the invoice, but the plan is ' . $s['required'] . '.'],
                $billed < $s['required'] => ['warn' => true, 'text' => 'Billed ' . $b . ' guards on the invoice, fewer than the plan (' . $s['required'] . ').'],
                $s['totals']['vacant_guard_shifts'] > 0 => ['warn' => true, 'text' => 'Billed ' . $b . ' guards as planned, but ' . $s['totals']['vacant_guard_shifts'] . ' guard-shifts were not provided.'],
                default => ['warn' => false, 'text' => 'Billed ' . $b . ' guards on the invoice, as planned.'],
            };
        }
        $plan = $s['plan'];

        return [
            'client' => trim(($client->business_name ?: $client->name) . ($client->branch ? ' - ' . $client->branch : '')),
            'month' => $month->format('F Y'),
            'status' => $s['status'],
            'label' => $s['label'],
            'has_plan' => $s['has_plan'],
            'needs' => $s['has_plan'] ? $s['required'] . ' guard' . ($s['required'] === 1 ? '' : 's') . ' (' . $s['required_day'] . ' day, ' . $s['required_night'] . ' night)' : null,
            'posted' => $s['posted'] . ' posted ' . $source,
            'shortage' => $s['shortage'],
            'agreed' => $plan && $plan->isAgreedReduction()
                ? 'Temporary reduction agreed with the client' . ($plan->until_month ? ', until ' . $plan->until_month->format('F Y') : '') . ($plan->note ? ': ' . $plan->note : '') . '.'
                : null,
            'billing' => $billing,
            'counted_days' => $s['counted_days'],
            'days' => $days,
            'totals' => $s['totals'],
            'doubles' => collect($s['doubles'])->sortBy('date')->values()->map(fn ($x) => [
                'date' => Carbon::parse($x['date'])->format('D j M'), 'shift' => ucfirst($x['shift']), 'name' => $x['name'],
                'state' => $x['overtime_state'], 'state_label' => $ot[$x['overtime_state']] ?? $x['overtime_state'],
                'overtime_id' => $x['overtime_id'],
            ])->all(),
            'double_pay' => $s['double_pay'],
            'links' => [
                'sheet' => route('attendance.show', ['client' => $client->id, 'month' => $s['month']]),
                'missing' => route('overtime.shortages', ['month' => $s['month'], 'client' => $client->id]),
                'plan' => route('attendance.show', ['client' => $client->id, 'month' => $s['month']]) . '#shift-plan',
            ],
        ];
    }

    /**
     * Double duties with no overtime entry, for these clients and month: what the overtime page
     * offers to enter. Each: client, guard, date, shift (the extra shift).
     *
     * @return Collection<int, array>
     */
    public static function missingOvertime(iterable $clients, CarbonInterface|string|null $month): Collection
    {
        $clients = collect($clients)->keyBy('id');

        return self::forClients($clients->values(), $month)
            ->flatMap(fn ($s) => collect($s['doubles'])->where('overtime_state', 'missing')
                ->map(fn ($d) => $d + ['client_id' => $s['client_id'], 'client' => $clients->get($s['client_id'])]))
            ->sortBy(fn ($d) => $d['date'] . ($d['shift'] === 'night' ? '2' : '1') . $d['name'])
            ->values();
    }

    /** "Short 1 · covered by double duty", "Staffed", "No plan", ... */
    public static function label(string $status, int $shortage): string
    {
        if ($status === self::NO_PLAN) {
            return 'No plan';
        }
        if ($status === self::NO_DATA) {
            return ($shortage > 0 ? 'Short ' . $shortage . ' · ' : '') . 'No attendance marked';
        }
        $what = self::LABELS[$status] ?? ucfirst($status);
        if ($shortage <= 0 || $status === self::SHORT) {
            return $status === self::SHORT ? 'Short ' . $shortage : $what;
        }

        return 'Short ' . $shortage . ' · ' . lcfirst($what);
    }

    /**
     * Double-duty shifts of these guards between $from and $to: ["employee|date|shift" => true].
     * See the class notes for the rule.
     */
    public static function doubleDuties(array $employeeIds, CarbonInterface $from, CarbonInterface $to): array
    {
        if (! $employeeIds) {
            return [];
        }
        $base = Carbon::instance($from)->startOfDay()->subDay();
        $rows = DB::table('attendances')->whereIn('employee_id', $employeeIds)->where('status', Attendance::PRESENT)
            ->whereBetween('work_date', [$base->toDateString(), Carbon::instance($to)->toDateString()])
            ->get(['employee_id', 'work_date', 'shift']);
        $own = collect(PostingHistory::guardsForMonth($from, null, $employeeIds)['guards'])->map(fn ($g) => $g['shift'])->all();

        $slots = [];
        foreach ($rows as $r) {
            $date = substr((string) $r->work_date, 0, 10);
            $t = (int) round($base->diffInDays(Carbon::parse($date))) * 2 + ($r->shift === 'night' ? 1 : 0);
            $slots[(int) $r->employee_id][$t] = $r->shift;
        }

        $out = [];
        foreach ($slots as $eid => $line) {
            ksort($line);
            $mine = in_array($own[$eid] ?? null, ['day', 'night'], true) ? $own[$eid] : null;
            $chain = [];
            $prev = null;
            foreach ($line + [PHP_INT_MAX => null] as $t => $shift) {
                if ($prev !== null && $t !== $prev + 1) {
                    self::chainExtras($chain, $mine, $eid, $base, $out);
                    $chain = [];
                }
                if ($shift !== null) {
                    $chain[$t] = $shift;
                }
                $prev = $t;
            }
        }

        // Only the period asked for (the night before the 1st only starts a chain).
        $first = $from->toDateString();

        return array_filter($out, fn ($k) => explode('|', $k)[1] >= $first, ARRAY_FILTER_USE_KEY);
    }

    private static function chainExtras(array $chain, ?string $mine, int $eid, Carbon $base, array &$out): void
    {
        if (count($chain) < 2) {
            return;
        }
        $i = 0;
        foreach ($chain as $t => $shift) {
            $isExtra = $mine ? $shift !== $mine : $i % 2 === 1;
            if ($isExtra) {
                $out[$eid . '|' . $base->copy()->addDays(intdiv($t, 2))->toDateString() . '|' . $shift] = true;
            }
            $i++;
        }
    }

    /** Overtime entry for each double duty: from the attendance row's link, else by guard, date and shift. */
    private static function overtimeFor(Collection $here, array $extra): array
    {
        $want = $here->filter(fn ($r) => isset($extra[(int) $r->employee_id . '|' . $r->work_date . '|' . $r->shift]));
        if ($want->isEmpty()) {
            return [];
        }
        $dates = $want->map(fn ($r) => $r->work_date);
        $entries = Overtime::whereIn('ot_employee_id', $want->pluck('employee_id')->unique()->all())
            ->whereDate('entry_date', '>=', $dates->min())->whereDate('entry_date', '<=', $dates->max())
            ->get(['id', 'ot_employee_id', 'entry_date', 'shift', 'status_1', 'status_2', 'status_3']);
        $byId = $entries->keyBy('id');
        $bySlot = $entries->keyBy(fn ($o) => (int) $o->ot_employee_id . '|' . $o->entry_date->toDateString() . '|' . $o->shift);

        $out = [];
        foreach ($want as $r) {
            $key = (int) $r->employee_id . '|' . $r->work_date . '|' . $r->shift;
            $o = ($r->overtime_id ? $byId->get($r->overtime_id) : null) ?? $bySlot->get($key);
            $out[$key] = [
                'overtime_id' => $o?->id,
                'overtime_state' => ! $o ? 'missing' : ($o->isFullyApproved() ? 'approved' : ($o->isRejected() ? 'rejected' : 'review')),
            ];
        }

        return $out;
    }
}

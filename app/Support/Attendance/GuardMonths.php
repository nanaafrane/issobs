<?php

namespace App\Support\Attendance;

use App\Models\Attendance;
use App\Models\Client;
use App\Models\Overtime;
use App\Models\employee;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One guard's work, month by month, for his employee page: every shift on the attendance
 * sheet (wherever he worked it) and every overtime entry he is the O.T guard on.
 *
 *  months()  a line per calendar month with anything recorded, newest first: shifts present
 *            (day / night), double duties (StaffingMonth::doubleDuties) and how many have no
 *            overtime entry, absent / off / sick / pass, overtime approved and its amount.
 *  month()   that month day by day (both shifts, where, how it was recorded, double duty,
 *            the overtime entry on it), the clients he worked at, and all his overtime entries.
 *
 * Calendar months, like the attendance sheet (payroll months can start on another day).
 */
class GuardMonths
{
    /** How far back the list goes. */
    public const MAX_MONTHS = 24;

    private const OT_STATES = ['approved' => 'Approved', 'review' => 'In review', 'rejected' => 'Rejected'];

    /** @return Collection<int, array> newest month first */
    public static function months(employee $guard): Collection
    {
        $from = Carbon::today()->startOfMonth()->subMonths(self::MAX_MONTHS - 1);
        $marks = DB::table('attendances')->where('employee_id', $guard->id)->where('work_date', '>=', $from->toDateString())
            ->get(['client_id', 'work_date', 'shift', 'status']);
        $ots = Overtime::where('ot_employee_id', $guard->id)->whereDate('entry_date', '>=', $from->toDateString())
            ->get(['id', 'entry_date', 'shift', 'amount', 'status_1', 'status_2', 'status_3']);

        $ym = fn ($d) => substr((string) $d, 0, 7);
        $months = $marks->map(fn ($m) => $ym($m->work_date))->merge($ots->map(fn ($o) => $o->entry_date->format('Y-m')))
            ->unique()->sortDesc()->values();

        return $months->map(function ($m) use ($marks, $ots, $guard, $ym) {
            $start = Carbon::parse($m . '-01');
            $end = $start->copy()->endOfMonth();
            $mine = $marks->filter(fn ($r) => $ym($r->work_date) === $m);
            $present = $mine->where('status', Attendance::PRESENT);
            $monthOts = $ots->filter(fn ($o) => $o->entry_date->format('Y-m') === $m);
            $approved = $monthOts->filter(fn ($o) => $o->isFullyApproved());

            $doubles = array_keys(StaffingMonth::doubleDuties([$guard->id], $start, $end));
            $paidSlots = $monthOts->reject(fn ($o) => $o->isRejected())
                ->map(fn ($o) => $guard->id . '|' . $o->entry_date->toDateString() . '|' . $o->shift)->all();

            return [
                'month' => $m,
                'label' => $start->format('F Y'),
                'day' => $present->where('shift', 'day')->count(),
                'night' => $present->where('shift', 'night')->count(),
                'double' => count($doubles),
                'double_missing' => count(array_diff($doubles, $paidSlots)),
                'absent' => $mine->where('status', Attendance::ABSENT)->count(),
                'off' => $mine->where('status', Attendance::OFF)->count(),
                'sick' => $mine->whereIn('status', [Attendance::SICK, Attendance::PASS])->count(),
                'pending' => $mine->where('status', Attendance::PENDING)->count(),
                'clients' => $present->pluck('client_id')->unique()->count(),
                'ot_approved' => $approved->count(),
                'ot_amount' => round((float) $approved->sum('amount'), 2),
                'ot_review' => $monthOts->filter(fn ($o) => ! $o->isFullyApproved() && ! $o->isRejected())->count(),
                'ot_rejected' => $monthOts->filter(fn ($o) => $o->isRejected())->count(),
            ];
        });
    }

    /** One month, day by day (JSON for the panel on the employee page). */
    public static function month(employee $guard, string $month): array
    {
        $start = ShiftPlans::monthStart($month);
        $end = $start->copy()->endOfMonth()->startOfDay();
        $marks = Attendance::where('employee_id', $guard->id)->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
            ->get(['id', 'client_id', 'work_date', 'shift', 'status', 'source', 'overtime_id', 'moved_from_client_id', 'checked_in_at', 'reason']);
        $ots = Overtime::with('absentEmployee:id,name')->where('ot_employee_id', $guard->id)
            ->whereDate('entry_date', '>=', $start->toDateString())->whereDate('entry_date', '<=', $end->toDateString())
            ->orderBy('entry_date')->orderBy('shift')->get();
        $doubles = StaffingMonth::doubleDuties([$guard->id], $start, $end);
        $names = Client::whereIn('id', $marks->pluck('client_id')->merge($ots->pluck('client_id'))->filter()->unique()->all() ?: [0])
            ->get(['id', 'name', 'business_name'])->mapWithKeys(fn ($c) => [(int) $c->id => $c->business_name ?: $c->name])->all();
        $own = PostingHistory::guardsForMonth($start, null, [$guard->id])['guards'][$guard->id] ?? null;

        $state = fn (Overtime $o) => $o->isFullyApproved() ? 'approved' : ($o->isRejected() ? 'rejected' : 'review');
        $otBySlot = $ots->keyBy(fn ($o) => $o->entry_date->toDateString() . '|' . $o->shift);
        $otJson = fn (?Overtime $o) => $o ? [
            'id' => $o->id, 'type' => $o->typeLabel(), 'amount' => number_format((float) $o->amount, 2),
            'state' => $state($o), 'state_label' => self::OT_STATES[$state($o)],
        ] : null;

        $days = [];
        $bySlot = $marks->keyBy(fn ($r) => $r->work_date->toDateString() . '|' . $r->shift);
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $date = $d->toDateString();
            $row = ['date' => $d->format('D j'), 'iso' => $date, 'weekend' => $d->isWeekend()];
            $any = false;
            foreach (Attendance::SHIFTS as $shift) {
                $r = $bySlot->get($date . '|' . $shift);
                $o = $otBySlot->get($date . '|' . $shift);
                $double = isset($doubles[$guard->id . '|' . $date . '|' . $shift]);
                $row[$shift] = $r || $o ? [
                    'status' => $r?->status, 'label' => $r ? (Attendance::LABELS[$r->status] ?? $r->status) : 'Not on the sheet',
                    'client' => $r ? ($names[(int) $r->client_id] ?? 'Client #' . $r->client_id) : ($o && $o->client_id ? ($names[(int) $o->client_id] ?? '') : ($o?->client_site_note ?? '')),
                    'away' => $r && $own && (int) $r->client_id !== $own['client_id'],
                    'how' => $r ? match ($r->source) { 'scan' => 'QR scan' . ($r->checked_in_at ? ' ' . $r->checked_in_at->format('H:i') : ''), 'kiosk' => 'Supervisor kiosk', 'overtime' => 'From overtime', default => 'Marked by hand' } : null,
                    'double' => $double,
                    'overtime' => $otJson($o),
                ] : null;
                $any = $any || $r || $o;
            }
            if ($any) {
                $days[] = $row;
            }
        }

        $clients = [];
        foreach ($marks->where('status', Attendance::PRESENT) as $r) {
            $c = (int) $r->client_id;
            $clients[$c] ??= ['name' => $names[$c] ?? 'Client #' . $c, 'day' => 0, 'night' => 0, 'url' => route('attendance.show', ['client' => $c, 'month' => $start->format('Y-m')])];
            $clients[$c][$r->shift === 'night' ? 'night' : 'day']++;
        }
        uasort($clients, fn ($a, $b) => ($b['day'] + $b['night']) <=> ($a['day'] + $a['night']));

        $summary = self::months($guard)->firstWhere('month', $start->format('Y-m'));

        return [
            'name' => $guard->name,
            'month' => $start->format('F Y'),
            'own' => $own ? (($names[$own['client_id']] ?? Client::whereKey($own['client_id'])->value('business_name') ?? 'his client')
                . ($own['shift'] ? ', ' . (Roster::SHIFTS[$own['shift']] ?? $own['shift']) . ' shift' : '')) : null,
            'summary' => $summary,
            'missing_url' => route('overtime.shortages', ['month' => $start->format('Y-m')]),
            'days' => $days,
            'clients' => array_values($clients),
            'overtime' => $ots->map(fn ($o) => [
                'date' => $o->entry_date->format('D j M'), 'shift' => ucfirst((string) $o->shift),
                'client' => $names[(int) $o->client_id] ?? ($o->client_site_note ?: '-'),
                'type' => $o->typeLabel(), 'for' => $o->absentEmployee?->name ?: ($o->absent_employee_note ?: ''),
                'pay' => $o->pay_by === 'salary' ? 'With salary' : 'Cash', 'amount' => number_format((float) $o->amount, 2),
                'state' => $state($o), 'state_label' => self::OT_STATES[$state($o)],
                'url' => url('overtime') . '?date=' . $o->entry_date->toDateString() . '#ot-' . $o->id,
            ])->values()->all(),
        ];
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOvertimeRequest;
use App\Http\Requests\UpdateOvertimeRequest;
use App\Models\Client;
use App\Models\employee;
use App\Models\Field;
use App\Models\Attendance;
use App\Models\Overtime;
use App\Support\Attendance\OwnShift;
use App\Support\Attendance\Roster;
use App\Support\Attendance\SheetMarker;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class OvertimeController extends Controller
{
    /** Roles that can be picked as "Officer on duty" on an overtime entry (matched by name, any case). */
    public const OFFICER_ON_DUTY_ROLES = ['duty officer', 'site supervisor'];

    /** Active duty officers and site supervisors of a field office (and its sub-offices). */
    private static function officersOnDuty($fieldId)
    {
        $q = employee::query()
            ->whereRaw('LOWER(status) = ?', ['active'])
            ->whereHas('role', fn ($r) => $r->whereIn(DB::raw('LOWER(TRIM(name))'), self::OFFICER_ON_DUTY_ROLES));
        if ($fieldId) {
            $fieldIds = Field::where('id', $fieldId)->orWhere('parent_field_id', $fieldId)->pluck('id')->all() ?: [(int) $fieldId];
            $q->whereIn('field_id', $fieldIds);
        }
        return $q;
    }

    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Daily entry grid (the digitised version of the OVERTIME_TEMPLATE
     * sheet) - one working day, split Day/Night, with a running total per
     * shift and a "add another row" quick-entry form at the bottom of
     * each shift, matching how the paper/Excel sheet is actually filled
     * in daily by branch staff.
     */
    public function index(Request $request)
    {
        $date = $request->filled('date') ? Carbon::parse($request->date) : Carbon::today();
        $user = Auth::user();
        // dd($date);

        $fieldId = $request->input('field_id', $user->field_id);
        // dd($fieldId);

        // Every office when their overtime permission is for every office, else theirs and its sub-offices.
        $fields = $user->seesEveryOffice('overtime') ? Field::all() : Field::where('id', $fieldId)->orWhere('parent_field_id', $fieldId)->get();
     
        // dd($fields->pluck('id'));

        $query = Overtime::with(['absentEmployee', 'client', 'otEmployee', 'officer', 'field', 'attendanceLinks'])
            ->whereDate('entry_date', $date);
        // dd($query);

        if ($fieldId) {
            $query->whereIn('field_id', $fields->pluck('id'));
        }

        $day = (clone $query)->where('shift', 'day')->orderBy('id')->get();
        $night = (clone $query)->where('shift', 'night')->orderBy('id')->get();

        // Voided after Finance approval: still listed (struck through), never counted.
        $voided = Overtime::onlyTrashed()->with(['absentEmployee', 'client', 'otEmployee', 'voidedBy'])
            ->whereNotNull('voided_at')->whereDate('entry_date', $date)
            ->when($fieldId, fn ($q) => $q->whereIn('field_id', $fields->pluck('id')))
            ->orderBy('id')->get()->groupBy('shift');

        // dd($day, $night);

        $dayTotal = $day->sum('amount');
        $nightTotal = $night->sum('amount');

        $reasons = Overtime::REASONS;

        // O.T guards whose own shift that day is still not marked: asked for on the row.
        $ownOpen = collect(OwnShift::openForEntries($day->concat($night)))
            ->map(fn ($o) => $o + ['can_mark' => self::canMarkFor($user, $o['client'])])->all();

        // quick KPI strip: today / this week / this month for the visible field(s)
        $scopeIds = $fields->pluck('id');
        $weekTotal = Overtime::whereIn('field_id', $scopeIds)
            ->whereBetween('entry_date', [$date->copy()->startOfWeek(), $date->copy()->endOfWeek()])
            ->sum('amount');
        $monthTotal = Overtime::whereIn('field_id', $scopeIds)
            ->whereMonth('entry_date', $date->month)->whereYear('entry_date', $date->year)
            ->sum('amount');

        // Double duties this month on the attendance sheet with no overtime entry (banner).
        $missingDoubles = \App\Support\Attendance\StaffingMonth::missingOvertime(
            \App\Support\Attendance\Roster::clientsFor($user)->whereIn('field_id', $fields->pluck('id')->all() ?: [0])
                ->get(['id', 'name', 'business_name', 'branch', 'field_id']),
            $date
        )->count();

        // HR managers get the page in the HR layout.
        if($user->inDepartment(\App\Models\Department::HR) && $user->roleIs(\App\Models\Role::MANAGER))
            {
            return view('hr.index', compact(
            'date', 'fields', 'fieldId', 'day', 'night', 'dayTotal', 'nightTotal',
            'reasons', 'weekTotal', 'monthTotal', 'voided', 'ownOpen'
        ) + ['defaultAmount' => \App\Support\OvertimePay::defaultAmount(), 'missingDoubles' => $missingDoubles, 'missingMonth' => $date->format('Y-m')]);
            }
        return view('overtime.index', compact(
            'date', 'fields', 'fieldId', 'day', 'night', 'dayTotal', 'nightTotal',
            'reasons', 'weekTotal', 'monthTotal', 'voided', 'ownOpen'
        ) + ['defaultAmount' => \App\Support\OvertimePay::defaultAmount(), 'missingDoubles' => $missingDoubles, 'missingMonth' => $date->format('Y-m')]);
    }

    /**
     * Searchable employee lookup, used by the select2 fields for
     * EMPLOYEE NAME / O.T EMPLOYEE NAME / OFFICER ON DUTY.
     */
    public function employeeOptions(Request $request)
    {
        $term = $request->input('q', $request->input('term'));
        $selectName = $request->input('select_name');

        // Officer on duty: only duty officers and site supervisors of the entry's field office.
        $employees = ($selectName === 'officer_id'
                ? self::officersOnDuty($request->input('field_id'))
                : employee::query()
                    ->whereRaw('LOWER(status) = ?', ['active'])
                    ->when($request->input('field_id'), function ($q, $fid) {
                        $q->where('field_id', $fid);
                    }))
            ->when($term, function ($query, $value) {
                $query->where(function ($inner) use ($value) {
                    $inner->where('name', 'like', "%{$value}%")
                        ->orWhere('phone_number', 'like', "%{$value}%");
                });
            })
            ->orderBy('name')
            ->limit(25)
            ->get(['id', 'name', 'phone_number', 'field_id', 'role_id']);

        return response()->json($employees->map(fn ($e) => [
            'id' => $e->id,
            'text' => $e->name . ($e->phone_number ? " ({$e->phone_number})" : ''),
        ]));
    }

    /** Searchable client lookup, used by the CLIENTS select2 field. */
    public function clientOptions(Request $request)
    {
        $term = $request->input('q', $request->input('term'));

        $clients = Client::query()
            ->whereRaw('LOWER(status) = ?', ['active'])
            ->when($request->input('field_id'), function ($q, $fid) {
                $q->where('field_id', $fid);
            })
            ->when($term, function ($query, $value) {
                $query->where(function ($inner) use ($value) {
                    $inner->where('business_name', 'like', "%{$value}%")
                        ->orWhere('name', 'like', "%{$value}%");
                });
            })
            ->orderBy('business_name')
            ->limit(25)
            ->get(['id', 'name', 'business_name']);

        return response()->json($clients->map(fn ($c) => [
            'id' => $c->id,
            'text' => trim(($c->business_name ?: $c->name) . ($c->business_name && $c->name ? " - {$c->name}" : '')),
        ]));
    }

    /**
     * Step 2 of the entry form: the guards posted to the chosen client, with what the
     * attendance sheet already says for that date and shift, so it's clear who didn't show.
     */
    public function clientGuards(Request $request)
    {
        $data = $request->validate([
            'client_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'shift' => ['required', 'in:day,night'],
            'except' => ['nullable', 'integer'],   // overtime entry being edited
        ]);
        $client = Client::findOrFail($data['client_id']);
        $guards = Roster::guards($client);

        $records = Attendance::whereIn('employee_id', $guards->pluck('id')->all() ?: [0])
            ->where('work_date', $data['date'])->where('shift', $data['shift'])->get()->keyBy('employee_id');
        $onOvertime = Overtime::whereDate('entry_date', $data['date'])->where('shift', $data['shift'])
            ->whereIn('absent_employee_id', $guards->pluck('id')->all() ?: [0])
            ->when($data['except'] ?? null, fn ($q, $id) => $q->where('id', '!=', $id))
            ->pluck('id', 'absent_employee_id');

        $rows = $guards->map(function ($g) use ($records, $onOvertime, $data) {
            $r = $records->get($g->id);
            $status = match (true) {
                isset($onOvertime[$g->id]) => 'Already on overtime #' . $onOvertime[$g->id],
                ! $r => 'nothing recorded',
                $r->status === Attendance::PRESENT => 'present' . ($r->checked_in_at ? ' (signed in ' . $r->checked_in_at->format('H:i') . ')' : ''),
                default => strtolower(Attendance::LABELS[$r->status] ?? $r->status),
            };
            $shift = $g->attendance_shift;
            // Most likely missing first: rostered on this shift and not present.
            $rank = ($shift === $data['shift'] ? 0 : (in_array($shift, ['day', 'night'], true) ? 2 : 1))
                + ($r && $r->status === Attendance::PRESENT ? 3 : 0);

            return [
                'id' => $g->id,
                'text' => $g->name . ($g->phone_number ? ' (' . $g->phone_number . ')' : '') . ' · ' . ($shift ? ucfirst($shift) : 'no shift') . ' · ' . $status,
                'disabled' => isset($onOvertime[$g->id]),
                'rank' => $rank,
                'name' => $g->name,
            ];
        })->sortBy([['rank', 'asc'], ['name', 'asc']])->values();

        $group = fn ($label, $items) => $items->isEmpty() ? null : ['text' => $label, 'children' => $items->map(fn ($r) => array_intersect_key($r, array_flip(['id', 'text', 'disabled'])))->values()];

        return response()->json(array_values(array_filter([
            $group('On the ' . $data['shift'] . ' shift', $rows->where('rank', 0)),
            $group('Rotate / no shift set', $rows->where('rank', 1)),
            $group('Other shift, or already present', $rows->where('rank', '>=', 2)),
        ])));
    }

    /**
     * Step 3: guards who can fill the gap - active guards in this field (and its sub-fields)
     * who are not already working that date and shift (present / awaiting review on the
     * attendance sheet, or doing another overtime).
     */
    public function availableGuards(Request $request)
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'shift' => ['required', 'in:day,night'],
            'field_id' => ['nullable', 'integer'],
            'exclude' => ['nullable', 'string', 'max:20'],   // absent guard id; "vacant" / blank when nobody is named
            'except' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:50'],   // the absent guard's reason
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $busy = self::busyGuards($data['date'], $data['shift'], $data['except'] ?? null);
        // The absent guard can't cover his own absence - unless he is only off duty: then he can
        // work the shift himself (OFF on the sheet, and an O.T cover row below it).
        if (! empty($data['exclude']) && ctype_digit((string) $data['exclude']) && ! self::isOffDutyReason($data['reason'] ?? null)) {
            $busy[(int) $data['exclude']] = 'the absent guard';
        }

        $fieldIds = ! empty($data['field_id'])
            ? Field::where('id', $data['field_id'])->orWhere('parent_field_id', $data['field_id'])->pluck('id')->all()
            : [];

        $guards = employee::query()
            ->whereIn('status', Roster::ACTIVE_STATUSES)
            ->when($fieldIds, fn ($q) => $q->whereIn('field_id', $fieldIds))
            ->whereNotIn('id', array_keys($busy) ?: [0])
            ->when($data['q'] ?? null, fn ($q, $v) => $q->where(fn ($i) => $i->where('name', 'like', "%{$v}%")->orWhere('phone_number', 'like', "%{$v}%")))
            ->orderBy('name')
            ->limit(60)
            ->get(['id', 'name', 'phone_number', 'client_id']);

        $clients = Client::whereIn('id', $guards->pluck('client_id')->filter()->unique()->all() ?: [0])->get(['id', 'name', 'business_name'])->keyBy('id');
        $shifts = \Illuminate\Support\Facades\DB::table('client_employee')->whereIn('employee_id', $guards->pluck('id')->all() ?: [0])
            ->whereNotNull('shift')->orderBy('id')->get(['employee_id', 'client_id', 'shift'])
            ->mapWithKeys(fn ($r) => [$r->employee_id . ':' . $r->client_id => $r->shift]);

        // Guards already on duty at their own post this shift (signed in / marked present there).
        $atPost = Attendance::whereIn('employee_id', $guards->pluck('id')->all() ?: [0])
            ->where('work_date', $data['date'])->where('shift', $data['shift'])->whereNull('overtime_id')
            ->whereIn('status', [Attendance::PRESENT, Attendance::PENDING])->get(['employee_id', 'client_id'])
            ->filter(fn ($r) => (int) $r->client_id === (int) $guards->firstWhere('id', $r->employee_id)?->client_id)
            ->pluck('employee_id')->flip();

        // Marked Off Duty that date and shift: free to cover (an extra shift, not a move).
        $offDuty = Attendance::whereIn('employee_id', $guards->pluck('id')->all() ?: [0])
            ->where('work_date', $data['date'])->where('shift', $data['shift'])
            ->where('status', Attendance::OFF)->pluck('employee_id')->flip();
        if (! empty($data['exclude']) && ctype_digit((string) $data['exclude']) && self::isOffDutyReason($data['reason'] ?? null)) {
            $offDuty[(int) $data['exclude']] = true;
        }

        $rows = $guards->map(function ($g) use ($clients, $shifts, $data, $atPost, $offDuty) {
            $own = $shifts[$g->id . ':' . $g->client_id] ?? null;
            $c = $clients->get($g->client_id);

            $off = isset($offDuty[$g->id]);
            $onDuty = ! $off && ($own === $data['shift'] || isset($atPost[$g->id]));

            return [
                'id' => $g->id,
                'text' => $g->name . ($g->phone_number ? ' · ' . $g->phone_number : '') . ' · ' . ($c ? ($c->business_name ?: $c->name) : 'no client') . ($own ? ' (' . $own . ')' : '') . ($off ? ' · off duty' : ''),
                'phone' => $g->phone_number,
                'group' => $off ? -1 : ($onDuty ? 2 : ($own === null || $own === 'rotate' ? 1 : 0)),
                // Taking him means moving him off his own post for this shift.
                'moved_from' => $onDuty && $c ? ($c->business_name ?: $c->name) : null,
            ];
        });

        $labels = [-1 => 'Off duty this shift (free to cover)', 0 => 'Off this shift (works the other shift)', 1 => 'Rotate / no shift set', 2 => 'On duty this shift at his own post (will be moved)'];

        return response()->json($rows->groupBy('group')->sortKeys()->map(fn ($items, $g) => [
            'text' => $labels[$g],
            'children' => $items->map(fn ($r) => ['id' => $r['id'], 'text' => $r['text'], 'moved_from' => $r['moved_from'], 'phone' => $r['phone']])->values(),
        ])->values());
    }

    /** May this user set marks on that client's attendance sheet? */
    private static function canMarkFor($user, Client $client): bool
    {
        return $user->canDo('attendance.edit') && Roster::canManage($user, $client);
    }

    /**
     * Step 3, once a guard is picked: is his own shift that day still not marked? Then the form
     * asks, so the day is not left open on his own client's sheet. {"ask": null} = nothing to ask.
     */
    public function ownShift(Request $request)
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'shift' => ['required', 'in:day,night'],
        ]);
        $guard = employee::findOrFail($data['employee_id']);
        $ask = OwnShift::toAsk($guard, $data['date'], $data['shift']);

        return response()->json(['ask' => $ask ? [
            'name' => $guard->name,
            'client' => $ask['client']->business_name ?: $ask['client']->name,
            'shift' => $ask['shift'],
            'fixed' => $ask['fixed'],
            'started' => $ask['started'],
            'can_mark' => self::canMarkFor(Auth::user(), $ask['client']),
        ] : null]);
    }

    /**
     * Mark the O.T guard's own shift, from the form (with the entry) or from the entry's row.
     * Returns why it was refused, or null.
     */
    private static function markOwn(employee $guard, Client $client, Carbon $date, string $shift, string $status): ?string
    {
        if (! self::canMarkFor(Auth::user(), $client)) {
            return 'You cannot take attendance for ' . ($client->business_name ?: $client->name) . ': leave his own shift for them to mark.';
        }

        return SheetMarker::mark($client, $guard, $date, $shift, $status, Auth::id(), 'Own shift, marked from the overtime page');
    }

    /** An entry already saved: mark its O.T guard's own shift that day. */
    public function markOwnShift(Request $request, Overtime $overtime)
    {
        $data = $request->validate(['own_status' => ['required', \Illuminate\Validation\Rule::in(StoreOvertimeRequest::OWN_STATUSES)]]);
        $open = OwnShift::openForEntries(collect([$overtime]))[$overtime->id] ?? null;
        if (! $open) {
            return redirect()->route('overtime.open', $overtime->id)->with('error', 'His own shift that day is already marked.');
        }
        if ($why = self::markOwn($overtime->otEmployee, $open['client'], $overtime->entry_date, $open['shift'], $data['own_status'])) {
            return redirect()->route('overtime.open', $overtime->id)->with('error', $why);
        }
        $overtime->touch();   // its warnings look at his own shift ("No own shift found ..."): work them out again

        return redirect()->route('overtime.open', $overtime->id)->with('success', $overtime->otEmployee->name . ': ' . $open['shift'] . ' shift at '
            . ($open['client']->business_name ?: $open['client']->name) . ' marked ' . strtolower(Attendance::LABELS[$data['own_status']]) . '.');
    }

    /** The O.T guard can't already be working that date and shift. */
    private function ensureOtGuardIsFree(array $data, ?int $exceptOvertime = null): void
    {
        $busy = self::busyGuards(Carbon::parse($data['entry_date'])->toDateString(), $data['shift'], $exceptOvertime);
        if (isset($busy[(int) $data['ot_employee_id']])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'ot_employee_id' => 'This guard is ' . $busy[(int) $data['ot_employee_id']] . '. Pick a guard who is free for this shift.',
            ]);
        }
        if (! empty($data['absent_employee_id']) && (int) $data['absent_employee_id'] === (int) $data['ot_employee_id']
            && ! self::isOffDutyReason($data['reason'] ?? null)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['ot_employee_id' => 'The O.T guard can\'t be the absent guard (unless he was only off duty).']);
        }
    }

    private static function isOffDutyReason(?string $reason): bool
    {
        return \App\Support\Attendance\ShiftReasons::normalise($reason) === 'Off Duty';
    }

    /**
     * The guard named as off duty may be the one who worked the shift: he stays OFF on the
     * attendance sheet and shows again below it as an O.T cover (OvertimeAttendanceSync).
     * Saved as it is: absent guard = O.T guard, reason Off Duty.
     */
    private static function offDutySelfCover(array $data): array
    {
        return $data;
    }

    /**
     * [employee_id => why] for guards already working this date and shift:
     * present or awaiting review on the attendance sheet, or the O.T guard on another entry.
     */
    public static function busyGuards(string $date, string $shift, ?int $exceptOvertime = null): array
    {
        $busy = [];
        Attendance::query()
            ->join('employees', 'employees.id', '=', 'attendances.employee_id')
            ->where('attendances.work_date', $date)->where('attendances.shift', $shift)
            ->whereIn('attendances.status', [Attendance::PRESENT, Attendance::PENDING])
            ->whereNull('attendances.overtime_id')   // cells written by overtime are covered by the overtime query below
            // On duty at his own post is not "busy": taking him is a move (his post shows M).
            ->where(fn ($q) => $q->whereNull('employees.client_id')->orWhereColumn('attendances.client_id', '!=', 'employees.client_id'))
            ->get(['attendances.employee_id', 'attendances.status'])
            ->each(function ($r) use (&$busy) {
                $busy[(int) $r->employee_id] = 'already ' . ($r->status === Attendance::PRESENT ? 'present' : 'signed in (awaiting review)') . ' at another client for this shift';
            });
        Overtime::whereDate('entry_date', $date)->where('shift', $shift)
            ->when($exceptOvertime, fn ($q) => $q->where('id', '!=', $exceptOvertime))
            ->get(['id', 'ot_employee_id'])
            ->each(function ($o) use (&$busy) {
                $busy[(int) $o->ot_employee_id] = 'already doing overtime #' . $o->id;
            });

        return $busy;
    }

    /** Daily page on the entry's own date and field, scrolled to and highlighting the entry. */
    public function open(int $id)
    {
        $overtime = Overtime::withTrashed()->find($id);
        if (! $overtime || ($overtime->trashed() && ! $overtime->isVoided())) {
            return redirect('overtime')->with('error', "Overtime entry #{$id} was deleted.");
        }

        return redirect(url('overtime') . '?' . http_build_query([
            'date' => $overtime->entry_date->format('Y-m-d'),
            'field_id' => $overtime->field_id,
            'highlight' => $overtime->id,
        ]) . '#ot-' . $overtime->id);
    }

    public function store(StoreOvertimeRequest $request)
    {
        $data = self::offDutySelfCover($request->validated());
        $this->ensureOtGuardIsFree($data);
        $ownStatus = $data['own_status'] ?? null;
        unset($data['own_status']);
        $overtime = DB::transaction(function () use ($data, $ownStatus) {
            // His own shift that day, as answered in step 3. Before the entry: its checks look at it.
            if ($ownStatus && $ownStatus !== 'later') {
                $guard = employee::findOrFail($data['ot_employee_id']);
                $date = Carbon::parse($data['entry_date']);
                $ask = OwnShift::toAsk($guard, $date->toDateString(), $data['shift']);   // null: marked by someone else meanwhile
                if ($ask && $ask['started'] && ($why = self::markOwn($guard, $ask['client'], $date, $ask['shift'], $ownStatus))) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['own_status' => $why]);
                }
            }

            return Overtime::create(array_merge($data, [
                'user_1' => Auth::id(),
                'status_1' => 'approved', // creator's own confirmation, same convention as Expense
                'date_1' => now(),
            ]));
        });

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'row' => $overtime->load(['absentEmployee', 'client', 'otEmployee', 'officer']),
            ]);
        }

        return back()->with('success', 'Overtime entry added.');
    }

    /**
     * Edit an entry. As JSON for the pop-up on the daily page; as a page of its own when the
     * Edit link is opened directly (the pop-up could not open, or JavaScript is off). The page
     * needs no JavaScript: plain lists, a normal form.
     */
    public function edit(Request $request, Overtime $overtime)
    {
        if (! $request->expectsJson()) {
            if (! $overtime->isEditableBy(Auth::user())) {
                return redirect()->route('overtime.open', $overtime->id)->with('error', $overtime->isFinanceApproved()
                    ? 'Finance has approved entry #' . $overtime->id . ': it can only be voided now.'
                    : 'You can no longer edit entry #' . $overtime->id . ' (it is on a pay-out, paid, or not yours to change).');
            }
            $overtime->load(['client', 'absentEmployee', 'otEmployee', 'officer']);
            $fieldIds = Field::where('id', $overtime->field_id)->orWhere('parent_field_id', $overtime->field_id)->pluck('id')->all() ?: [(int) $overtime->field_id];
            $clients = Client::whereRaw('LOWER(status) = ?', ['active'])->whereIn('field_id', $fieldIds)
                ->orderByRaw('COALESCE(business_name, name)')->get(['id', 'name', 'business_name', 'branch']);
            if ($overtime->client && ! $clients->contains('id', $overtime->client_id)) {
                $clients->push($overtime->client);
            }
            $guards = employee::whereIn('status', Roster::ACTIVE_STATUSES)->whereIn('field_id', $fieldIds)
                ->orderBy('name')->get(['id', 'name', 'phone_number', 'client_id', 'role_id']);
            foreach (['absentEmployee', 'otEmployee', 'officer'] as $rel) {
                if ($overtime->$rel && ! $guards->contains('id', $overtime->$rel->id)) {
                    $guards->push($overtime->$rel);
                }
            }
            $officers = self::officersOnDuty($overtime->field_id)->orderBy('name')->get(['id', 'name', 'phone_number', 'client_id', 'role_id']);
            if ($overtime->officer && ! $officers->contains('id', $overtime->officer->id)) {
                $officers->push($overtime->officer);   // keep the one already on the entry
            }
            $clientNames = $clients->mapWithKeys(fn ($c) => [$c->id => trim(($c->business_name ?: $c->name) . ($c->branch ? ' - ' . $c->branch : ''))]);
            $hrLayout = Auth::user()->inDepartment(\App\Models\Department::HR) && Auth::user()->roleIs(\App\Models\Role::MANAGER);

            return view('overtime.edit', [
                'ot' => $overtime, 'clients' => $clients, 'clientNames' => $clientNames,
                'guardsByClient' => $guards->sortBy('name')->groupBy(fn ($g) => $clientNames[$g->client_id] ?? 'Not posted / other offices')->sortKeys(),
                'guards' => $guards->sortBy('name')->values(), 'reasons' => Overtime::REASONS, 'hrLayout' => $hrLayout,
                'officers' => $officers,
            ]);
        }
        if (! $overtime->isEditableBy(Auth::user())) {
            return response()->json(['message' => $overtime->isFinanceApproved()
                ? 'Finance has approved entry #' . $overtime->id . ': it can only be voided now. Reload the page.'
                : 'You can no longer edit entry #' . $overtime->id . ' (it is on a pay-out, paid, or not yours to change).'], 403);
        }
        $overtime->load(['client', 'absentEmployee', 'otEmployee', 'officer']);
        $person = fn ($e) => $e ? $e->name . ($e->phone_number ? ' (' . $e->phone_number . ')' : '') : null;

        return response()->json([
            'id' => $overtime->id,
            'entry_date' => $overtime->entry_date->format('Y-m-d'),
            'shift' => $overtime->shift,
            'field_id' => $overtime->field_id,
            'type' => $overtime->type,
            'reason' => $overtime->reason,
            'client_id' => $overtime->client_id,
            'client_text' => $overtime->client ? $overtime->clientLabel() : null,
            'client_site_note' => $overtime->client_site_note,
            'absent_employee_id' => $overtime->absent_employee_id,
            'absent_text' => $person($overtime->absentEmployee),
            'absent_employee_note' => $overtime->absent_employee_note,
            'ot_employee_id' => $overtime->ot_employee_id,
            'ot_text' => $person($overtime->otEmployee),
            'officer_id' => $overtime->officer_id,
            'officer_text' => $person($overtime->officer),
            'amount' => number_format((float) $overtime->amount, 2, '.', ''),
            'phone_number' => $overtime->phone_number,
            'pay_by' => $overtime->pay_by,
            'pay_note' => $overtime->pay_note,
            'reviewed' => $overtime->status_2 !== null || $overtime->status_3 !== null,
        ]);
    }

    /**
     * Change an entry on the daily page: allowed until Finance approves it (Overtime::isEditableBy).
     * An entry already reviewed goes back to Branch Review, so the change is looked at again.
     */
    public function update(UpdateOvertimeRequest $request, Overtime $overtime)
    {
        abort_unless($overtime->isEditableBy(Auth::user()), 403, $overtime->isFinanceApproved()
            ? 'Finance has approved this entry: it can only be voided now.'
            : 'This entry can no longer be edited (it is on a pay-out or paid).');

        $data = self::offDutySelfCover($request->validated());
        $this->ensureOtGuardIsFree($data, $overtime->id);
        // Type and pay route left out of the request stay as they are.
        $data = array_filter($data, fn ($v, $k) => ! in_array($k, ['type', 'pay_by'], true) || $v !== null, ARRAY_FILTER_USE_BOTH);

        $reviewed = $overtime->status_2 !== null || $overtime->status_3 !== null;
        if ($reviewed) {
            $data += ['user_2' => null, 'status_2' => null, 'date_2' => null, 'user_3' => null, 'status_3' => null, 'date_3' => null];
        }
        $overtime->update($data);

        $msg = 'Overtime entry #' . $overtime->id . ' updated.' . ($reviewed ? ' It goes back to Branch Review.' : '');
        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => $msg]);
        }

        return redirect()->route('overtime.open', $overtime->id)->with('success', $msg);
    }

    /** Delete an entry: until Finance approves it. After that it is voided instead. */
    public function destroy(Overtime $overtime)
    {
        abort_unless($overtime->isEditableBy(Auth::user()), 403, $overtime->isFinanceApproved()
            ? 'Finance has approved this entry: void it instead of deleting it.'
            : 'This entry can no longer be deleted (it is on a pay-out or paid).');

        $overtime->delete();

        return back()->with('success', 'Overtime entry #' . $overtime->id . ' deleted.');
    }

    /** The Void page: the reason, for when the pop-up on the daily page could not open. */
    public function voidForm(Overtime $overtime)
    {
        if (! $overtime->isVoidableBy(Auth::user())) {
            return redirect()->route('overtime.open', $overtime->id)->with('error', $overtime->isLockedForPay()
                ? 'Entry #' . $overtime->id . ' is on a pay-out or already paid. Take it off the pay-out first, then void it.'
                : 'Only Finance / head office can void an entry approved by Finance.');
        }
        $overtime->load(['client', 'absentEmployee', 'otEmployee']);
        $hrLayout = Auth::user()->inDepartment(\App\Models\Department::HR) && Auth::user()->roleIs(\App\Models\Role::MANAGER);

        return view('overtime.void', ['ot' => $overtime, 'hrLayout' => $hrLayout]);
    }

    /**
     * Void a Finance-approved entry (Finance / head office). It stays on the daily page struck
     * through, with the reason; it no longer counts, is never paid, and the attendance sheet goes back.
     */
    public function void(Request $request, Overtime $overtime)
    {
        $data = $request->validate(['void_reason' => ['required', 'string', 'min:5', 'max:255']], [
            'void_reason.required' => 'Give a reason for voiding this entry.',
            'void_reason.min' => 'Give a reason for voiding this entry (at least 5 characters).',
        ]);
        if (! $overtime->isFinanceApproved()) {
            return back()->with('error', 'Finance has not approved this entry yet: edit or delete it instead.');
        }
        if ($overtime->isLockedForPay()) {
            return back()->with('error', 'Entry #' . $overtime->id . ' is on pay-out #' . ($overtime->payout_id ?: '?')
                . ' or already paid. Take it off the pay-out first, then void it.');
        }
        abort_unless($overtime->isVoidableBy(Auth::user()), 403, 'Only Finance / head office can void an approved overtime entry.');

        $overtime->voidBy(Auth::user(), trim($data['void_reason']));

        return redirect()->route('overtime.open', $overtime->id)->with('success', 'Overtime entry #' . $overtime->id . ' voided.');
    }

    public function approve(Overtime $overtime)
    {
        $stage = $overtime->currentStage();
        abort_if(is_null($stage), 404, 'There is no pending approval stage on this entry.');
        abort_unless($overtime->canActOnStage(Auth::user(), $stage), 403);

        $overtime->update([
            "user_{$stage}" => Auth::id(),
            "status_{$stage}" => 'approved',
            "date_{$stage}" => now(),
        ]);

        return back()->with('success', 'Overtime entry approved.');
    }

    public function reject(Overtime $overtime)
    {
        $stage = $overtime->currentStage();
        abort_if(is_null($stage), 404, 'There is no pending approval stage on this entry.');
        abort_unless($overtime->canActOnStage(Auth::user(), $stage), 403);

        $overtime->update([
            "user_{$stage}" => Auth::id(),
            "status_{$stage}" => 'rejected',
            "date_{$stage}" => now(),
        ]);

        return back()->with('success', 'Overtime entry rejected.');
    }

    // -----------------------------------------------------------------
    // Reporting: daily / weekly / monthly / yearly, with breakdowns by
    // field office, client and OT employee, plus a trend chart feed for
    // ApexCharts (already used elsewhere in ISSOBS).
    // -----------------------------------------------------------------

    public function report(Request $request)
    {
        $period = $request->input('period', 'monthly'); // daily|weekly|monthly|yearly
        $anchor = $request->filled('date') ? Carbon::parse($request->date) : Carbon::today();
        $user = Auth::user();
        [$from, $to] = match ($period) {
            'daily' => [$anchor->copy()->startOfDay(), $anchor->copy()->endOfDay()],
            'weekly' => [$anchor->copy()->startOfWeek(), $anchor->copy()->endOfWeek()],
            'monthly' => [$anchor->copy()->startOfMonth(), $anchor->copy()->endOfMonth()],
            'quarterly' => [$anchor->copy()->startOfQuarter(), $anchor->copy()->endOfQuarter()],
            'semiannual' => ($anchor->month <= 6)
                ? [$anchor->copy()->startOfYear(), $anchor->copy()->startOfYear()->addMonths(5)->endOfMonth()]
                : [$anchor->copy()->startOfYear()->addMonths(6), $anchor->copy()->endOfYear()],
            'yearly' => [$anchor->copy()->startOfYear(), $anchor->copy()->endOfYear()],
            default => [$anchor->copy()->startOfMonth(), $anchor->copy()->endOfMonth()],
        };

        $base = Overtime::whereBetween('entry_date', [$from, $to]);

        $total = (clone $base)->sum('amount');
        $count = (clone $base)->count();

        $byField = (clone $base)->join('fields', 'fields.id', '=', 'overtimes.field_id')
            ->select('fields.id as field_id', 'fields.name as field_name', DB::raw('SUM(amount) as total'), DB::raw('COUNT(*) as cnt'))
            ->groupBy('fields.id', 'fields.name')->orderByDesc('total')->get();

        $byShift = (clone $base)->select('shift', DB::raw('SUM(amount) as total'), DB::raw('COUNT(*) as cnt'))
            ->groupBy('shift')->get();

        // For reasons, count distinct absent employees (people who didn't go to work)
        $byReason = (clone $base)
            ->whereNotNull('absent_employee_id')
            ->select('reason', DB::raw('COUNT(DISTINCT absent_employee_id) as cnt'), DB::raw('SUM(amount) as total'))
            ->groupBy('reason')
            ->orderByDesc('cnt')
            ->get();

        $topClients = (clone $base)->join('clients', 'clients.id', '=', 'overtimes.client_id')
            ->select('clients.id', 'clients.business_name', 'clients.name', DB::raw('SUM(amount) as total'), DB::raw('COUNT(*) as cnt'))
            ->groupBy('clients.id', 'clients.business_name', 'clients.name')
            ->orderByDesc('total')->limit(10)->get();

        $topEmployees = (clone $base)->join('employees', 'employees.id', '=', 'overtimes.ot_employee_id')
            ->select('employees.id', 'employees.name', DB::raw('SUM(amount) as total'), DB::raw('COUNT(*) as cnt'))
            ->groupBy('employees.id', 'employees.name')
            ->orderByDesc('total')->limit(10)->get();

        // Trend line: daily buckets across the selected window, for the chart
        $trend = (clone $base)->select('entry_date', DB::raw('SUM(amount) as total'))
            ->groupBy('entry_date')->orderBy('entry_date')->get();
        $trendLabels = $trend->map(fn ($point) => Carbon::parse($point->entry_date)->format('D, j M Y'));

        // Simple next-period projection: average of the last 4 comparable
        // periods, so a branch head can anticipate next month/week's overtime
        // exposure at a glance (see DESIGN.md for the reasoning).
        $projection = $this->projectNextPeriod($period, $anchor);

         if($user->inDepartment(\App\Models\Department::HR) && $user->roleIs(\App\Models\Role::MANAGER))
            {
                return view('hr.report', compact(
                    'period', 'anchor', 'from', 'to', 'total', 'count',
                    'byField', 'byShift', 'byReason', 'topClients', 'topEmployees', 'trend', 'trendLabels', 'projection'
                ));
            }

        return view('overtime.report', compact(
            'period', 'anchor', 'from', 'to', 'total', 'count',
            'byField', 'byShift', 'byReason', 'topClients', 'topEmployees', 'trend', 'trendLabels', 'projection'
        ));
    }

    /**
     * Return clients for a field and employees involved in shortage/absent
     * (used by the report's modal drilldowns).
     */
    public function fieldDetails(Request $request, $fieldId)
    {
        // Accept optional period + date (anchor) to match the report window
        $period = $request->input('period', 'monthly');
        $anchor = $request->filled('date') ? Carbon::parse($request->date) : Carbon::today();

        [$from, $to] = match ($period) {
            'daily' => [$anchor->copy()->startOfDay(), $anchor->copy()->endOfDay()],
            'weekly' => [$anchor->copy()->startOfWeek(), $anchor->copy()->endOfWeek()],
            'monthly' => [$anchor->copy()->startOfMonth(), $anchor->copy()->endOfMonth()],
            'quarterly' => [$anchor->copy()->startOfQuarter(), $anchor->copy()->endOfQuarter()],
            'semiannual' => ($anchor->month <= 6)
                ? [$anchor->copy()->startOfYear(), $anchor->copy()->startOfYear()->addMonths(5)->endOfMonth()]
                : [$anchor->copy()->startOfYear()->addMonths(6), $anchor->copy()->endOfYear()],
            'yearly' => [$anchor->copy()->startOfYear(), $anchor->copy()->endOfYear()],
            default => [$anchor->copy()->startOfMonth(), $anchor->copy()->endOfMonth()],
        };

        // Clients with counts within the same window for this field
        $clients = (clone Overtime::query())
            ->join('clients', 'clients.id', '=', 'overtimes.client_id')
            ->where('overtimes.field_id', $fieldId)
            ->whereBetween('overtimes.entry_date', [$from, $to])
            ->select('clients.id', 'clients.business_name', 'clients.name', DB::raw('COUNT(*) as cnt'), DB::raw('SUM(overtimes.amount) as total'))
            ->groupBy('clients.id', 'clients.business_name', 'clients.name')
            ->orderByDesc('cnt')
            ->get()
            ->map(fn($c) => [
                'id' => $c->id,
                'business_name' => $c->business_name,
                'name' => $c->name,
                'entries' => (int) $c->cnt,
                'total' => (float) $c->total,
            ]);

        // Employees involved in Shortage/Absent within the same window for this field
        $entries = Overtime::with(['otEmployee', 'absentEmployee'])
            ->where('field_id', $fieldId)
            ->whereIn('reason', ['Shortage', 'Absent'])
            ->whereBetween('entry_date', [$from, $to])
            ->get();

        $employeeNames = collect();
        foreach ($entries as $e) {
            if ($e->otEmployee) $employeeNames->push($e->otEmployee->name);
            if ($e->absentEmployee) $employeeNames->push($e->absentEmployee->name);
        }

        $employees = $employeeNames->unique()->values()->map(fn($n) => ['name' => $n]);

        return response()->json(['clients' => $clients, 'employees' => $employees]);
    }

    /**
     * Return clients and employees related to a specific reason (drilldown).
     */
    public function reasonDetails(Request $request, $reason)
    {
        // Return only employees who didn't go to work for this reason within the same report window
        $period = $request->input('period', 'monthly');
        $anchor = $request->filled('date') ? Carbon::parse($request->date) : Carbon::today();

        [$from, $to] = match ($period) {
            'daily' => [$anchor->copy()->startOfDay(), $anchor->copy()->endOfDay()],
            'weekly' => [$anchor->copy()->startOfWeek(), $anchor->copy()->endOfWeek()],
            'monthly' => [$anchor->copy()->startOfMonth(), $anchor->copy()->endOfMonth()],
            'quarterly' => [$anchor->copy()->startOfQuarter(), $anchor->copy()->endOfQuarter()],
            'semiannual' => ($anchor->month <= 6)
                ? [$anchor->copy()->startOfYear(), $anchor->copy()->startOfYear()->addMonths(5)->endOfMonth()]
                : [$anchor->copy()->startOfYear()->addMonths(6), $anchor->copy()->endOfYear()],
            'yearly' => [$anchor->copy()->startOfYear(), $anchor->copy()->endOfYear()],
            default => [$anchor->copy()->startOfMonth(), $anchor->copy()->endOfMonth()],
        };

        $employees = (clone Overtime::query())
            ->join('employees', 'employees.id', '=', 'overtimes.absent_employee_id')
            ->where('overtimes.reason', $reason)
            ->whereBetween('overtimes.entry_date', [$from, $to])
            ->whereNotNull('overtimes.absent_employee_id')
            ->select('employees.id', 'employees.name', DB::raw('COUNT(*) as occurrences'))
            ->groupBy('employees.id', 'employees.name')
            ->orderByDesc('occurrences')
            ->get()
            ->map(fn($e) => ['id' => $e->id, 'name' => $e->name, 'occurrences' => (int) $e->occurrences]);

        return response()->json(['employees' => $employees]);
    }

    /**
     * Return absent employees and replacement employees for a client in the selected window.
     */
    public function clientDetails(Request $request, $clientId)
    {
        $period = $request->input('period', 'monthly');
        $anchor = $request->filled('date') ? Carbon::parse($request->date) : Carbon::today();

        [$from, $to] = match ($period) {
            'daily' => [$anchor->copy()->startOfDay(), $anchor->copy()->endOfDay()],
            'weekly' => [$anchor->copy()->startOfWeek(), $anchor->copy()->endOfWeek()],
            'monthly' => [$anchor->copy()->startOfMonth(), $anchor->copy()->endOfMonth()],
            'quarterly' => [$anchor->copy()->startOfQuarter(), $anchor->copy()->endOfQuarter()],
            'semiannual' => ($anchor->month <= 6)
                ? [$anchor->copy()->startOfYear(), $anchor->copy()->startOfYear()->addMonths(5)->endOfMonth()]
                : [$anchor->copy()->startOfYear()->addMonths(6), $anchor->copy()->endOfYear()],
            'yearly' => [$anchor->copy()->startOfYear(), $anchor->copy()->endOfYear()],
            default => [$anchor->copy()->startOfMonth(), $anchor->copy()->endOfMonth()],
        };

        // Absent employees for this client
        $absent = (clone Overtime::query())
            ->join('employees', 'employees.id', '=', 'overtimes.absent_employee_id')
            ->where('overtimes.client_id', $clientId)
            ->whereBetween('overtimes.entry_date', [$from, $to])
            ->whereNotNull('overtimes.absent_employee_id')
            ->select('employees.id', 'employees.name')
            ->distinct()
            ->orderBy('employees.name')
            ->get()
            ->map(fn($e) => ['id' => $e->id, 'name' => $e->name]);

        // Replacement employees (who worked overtime for this client where someone was absent)
        $replacements = (clone Overtime::query())
            ->join('employees', 'employees.id', '=', 'overtimes.ot_employee_id')
            ->where('overtimes.client_id', $clientId)
            ->whereBetween('overtimes.entry_date', [$from, $to])
            ->whereNotNull('overtimes.absent_employee_id')
            ->whereNotNull('overtimes.ot_employee_id')
            ->select('employees.id', 'employees.name', DB::raw('COUNT(*) as entries'), DB::raw('SUM(overtimes.amount) as total'))
            ->groupBy('employees.id', 'employees.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn($r) => ['id' => $r->id, 'name' => $r->name, 'entries' => (int)$r->entries, 'total' => (float)$r->total]);

        return response()->json(['absent' => $absent, 'replacements' => $replacements]);
    }

    /**
     * Return clients where an employee worked overtime in the selected window.
     */
    public function employeeDetails(Request $request, $employeeId)
    {
        $period = $request->input('period', 'monthly');
        $anchor = $request->filled('date') ? Carbon::parse($request->date) : Carbon::today();

        [$from, $to] = match ($period) {
            'daily' => [$anchor->copy()->startOfDay(), $anchor->copy()->endOfDay()],
            'weekly' => [$anchor->copy()->startOfWeek(), $anchor->copy()->endOfWeek()],
            'monthly' => [$anchor->copy()->startOfMonth(), $anchor->copy()->endOfMonth()],
            'quarterly' => [$anchor->copy()->startOfQuarter(), $anchor->copy()->endOfQuarter()],
            'semiannual' => ($anchor->month <= 6)
                ? [$anchor->copy()->startOfYear(), $anchor->copy()->startOfYear()->addMonths(5)->endOfMonth()]
                : [$anchor->copy()->startOfYear()->addMonths(6), $anchor->copy()->endOfYear()],
            'yearly' => [$anchor->copy()->startOfYear(), $anchor->copy()->endOfYear()],
            default => [$anchor->copy()->startOfMonth(), $anchor->copy()->endOfMonth()],
        };

        $clients = (clone Overtime::query())
            ->join('clients', 'clients.id', '=', 'overtimes.client_id')
            ->where('overtimes.ot_employee_id', $employeeId)
            ->whereBetween('overtimes.entry_date', [$from, $to])
            ->select('clients.id', 'clients.business_name', 'clients.name', DB::raw('COUNT(*) as entries'), DB::raw('SUM(overtimes.amount) as total'))
            ->groupBy('clients.id', 'clients.business_name', 'clients.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn($c) => ['id' => $c->id, 'business_name' => $c->business_name, 'name' => $c->name, 'entries' => (int)$c->entries, 'total' => (float)$c->total]);

        return response()->json(['clients' => $clients]);
    }

    protected function projectNextPeriod(string $period, Carbon $anchor): float
    {
        $samples = [];

        for ($i = 1; $i <= 4; $i++) {
            if ($period === 'daily') {
                $from = $anchor->copy()->subDays($i)->startOfDay();
                $to = $anchor->copy()->subDays($i)->endOfDay();
            } elseif ($period === 'weekly') {
                $from = $anchor->copy()->subWeeks($i)->startOfWeek();
                $to = $anchor->copy()->subWeeks($i)->endOfWeek();
            } elseif ($period === 'monthly') {
                $from = $anchor->copy()->subMonths($i)->startOfMonth();
                $to = $anchor->copy()->subMonths($i)->endOfMonth();
            } elseif ($period === 'quarterly') {
                $sub = $anchor->copy()->subMonths(3 * $i);
                $from = $sub->copy()->startOfQuarter();
                $to = $sub->copy()->endOfQuarter();
            } elseif ($period === 'semiannual') {
                $sub = $anchor->copy()->subMonths(6 * $i);
                if ($sub->month <= 6) {
                    $from = $sub->copy()->startOfYear();
                    $to = $sub->copy()->startOfYear()->addMonths(5)->endOfMonth();
                } else {
                    $from = $sub->copy()->startOfYear()->addMonths(6);
                    $to = $sub->copy()->endOfYear();
                }
            } elseif ($period === 'yearly') {
                $from = $anchor->copy()->subYears($i)->startOfYear();
                $to = $anchor->copy()->subYears($i)->endOfYear();
            } else {
                $from = $anchor->copy()->subMonths($i)->startOfMonth();
                $to = $anchor->copy()->subMonths($i)->endOfMonth();
            }

            $samples[] = Overtime::whereBetween('entry_date', [$from, $to])->sum('amount');
        }

        return $samples ? round(array_sum($samples) / count($samples), 2) : 0.0;
    }
}

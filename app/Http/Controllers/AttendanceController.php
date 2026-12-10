<?php

namespace App\Http\Controllers;

use App\Exports\AttendanceSheetExport;
use App\Models\Attendance;
use App\Models\Client;
use App\Models\employee;
use App\Support\Attendance\KioskRecorder;
use App\Support\Attendance\MarkingWeek;
use App\Support\Attendance\MonthOverview;
use App\Support\Attendance\MonthSheet;
use App\Support\Attendance\OverviewCells;
use App\Support\Attendance\Roster;
use App\Support\Attendance\ScanRecorder;
use App\Support\Attendance\ShiftClock;
use App\Support\Attendance\ShiftPlans;
use App\Support\Attendance\ShiftReasons;
use App\Support\Attendance\StaffingMonth;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Operations -> Attendance.
 *
 * Who can use it: anyone who can see the client in their field (head office roles
 * see every client), same as the client list. Everything here is scoped through
 * Roster::clientsFor(), so a branch can never read or mark another branch's client.
 */
class AttendanceController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    // ---------------------------------------------------------------- overview

    /**
     * The page: month totals and filter counts. The client rows are loaded by the
     * server-side DataTable (data()), so search, paging and sorting happen on the server.
     */
    public function index(Request $request)
    {
        $month = $this->month($request);
        $date = $this->markingDate($request, $month);
        $clients = Roster::clientsFor(Auth::user())
            ->with('field:id,name')
            ->orderByRaw('COALESCE(business_name, name)')
            ->get();

        $rows = MonthOverview::rows($clients, $month);
        $staffing = StaffingMonth::forClients($clients, $month);
        $pending = Attendance::where('status', Attendance::PENDING)->whereNull('overtime_id')
            ->whereIn('client_id', $clients->pluck('id')->all() ?: [0])->count();

        $staffCounts = array_fill_keys(array_keys(self::STAFF_FILTERS), 0);
        foreach ($staffing as $st) {
            foreach (self::staffKeys($st) as $k) {
                $staffCounts[$k]++;
            }
        }
        $fields = $clients->pluck('field')->filter()->unique('id')->sortBy('name')->pluck('name', 'id');

        return view('attendance.index', compact('rows', 'month', 'date', 'pending', 'staffing', 'staffCounts', 'fields'));
    }

    /** Staffing filter chips on the overview: key => label. */
    public const STAFF_FILTERS = [
        'short' => 'Short',
        'vacant' => 'Vacant shifts',
        'double' => 'Double duty',
        'missing' => 'Double duty not on overtime',
        'no_plan' => 'No plan',
    ];

    /** Marking filter chips on the overview: key => label. */
    public const MARKING_FILTERS = [
        'unmarked' => 'Not marked',
        'partial' => 'Partly marked',
        'marked' => 'Fully marked',
    ];

    /** Which staffing filters one StaffingMonth row falls under (a client can be short and double). */
    public static function staffKeys(array $st): array
    {
        return array_keys(array_filter([
            'short' => $st['has_plan'] && $st['shortage'] > 0,
            'vacant' => $st['status'] === StaffingMonth::VACANT,
            'double' => $st['totals']['double'] > 0,
            'missing' => $st['double_pay']['missing'] > 0,
            'no_plan' => $st['status'] === StaffingMonth::NO_PLAN,
        ]));
    }

    /**
     * Server-side DataTable for the overview. Column indexes match the <thead> in
     * attendance.index. Clients are searched in SQL; marking (cheap) is worked out for
     * every matching client so the table can sort and filter on it; the month figures and
     * staffing are only worked out for every client when a sort or filter needs them,
     * otherwise just for the page shown.
     */
    public function data(Request $request)
    {
        $month = $this->month($request);
        $date = $this->markingDate($request, $month);
        $base = Roster::clientsFor(Auth::user())->with('field:id,name');
        $recordsTotal = (clone $base)->count();

        if ($fieldId = (int) $request->input('field_id')) {
            $base->where('field_id', $fieldId);
        }
        $q = trim((string) data_get($request->input('search'), 'value', ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '\\%_') . '%';
            $base->where(fn ($w) => $w->where('business_name', 'like', $like)->orWhere('name', 'like', $like)
                ->orWhere('branch', 'like', $like)->orWhereHas('field', fn ($f) => $f->where('name', 'like', $like)));
        }
        $clients = $base->orderByRaw('COALESCE(business_name, name)')->get()->keyBy('id');
        $marking = MarkingWeek::forClients($clients->keys()->all(), $date);

        // Marking chip counts follow the search and field, not the other chips.
        $markCounts = array_fill_keys(array_keys(self::MARKING_FILTERS), 0);
        foreach ($marking as $m) {
            if ($k = MarkingWeek::filterKey($m['today']['state'])) {
                $markCounts[$k]++;
            }
        }

        $staffing = null;
        $staff = (string) $request->input('staff', '');
        if (isset(self::STAFF_FILTERS[$staff])) {
            $staffing = StaffingMonth::forClients($clients->values(), $month);
            $clients = $clients->filter(fn ($c) => in_array($staff, self::staffKeys($staffing[$c->id]), true));
        }
        $mark = (string) $request->input('marking', '');
        if (isset(self::MARKING_FILTERS[$mark])) {
            $clients = $clients->filter(fn ($c) => MarkingWeek::filterKey($marking[$c->id]['today']['state']) === $mark);
        }

        // Sorting. Month-figure columns need MonthOverview for every client; the rest do not.
        $col = (int) data_get($request->input('order'), '0.column', 1);
        $dir = strtolower((string) data_get($request->input('order'), '0.dir', 'asc')) === 'desc' ? -1 : 1;
        $monthCols = [6 => 'required', 7 => 'posted', 8 => 'shortage', 9 => 'worked', 10 => 'absent'];
        $overview = isset($monthCols[$col]) ? MonthOverview::rows($clients->values(), $month)->keyBy(fn ($r) => $r['client']->id) : null;
        $name = fn ($c) => mb_strtolower(trim(($c->business_name ?: $c->name) . ' ' . $c->branch));
        $key = match (true) {
            $col === 0 => fn ($c) => [$name($c)],
            $col === 1 => fn ($c) => [self::markRank($marking[$c->id]['today']), $name($c)],
            $col === 2 => fn ($c) => [self::weekRank($marking[$c->id]['week']), $name($c)],
            $col === 4 => fn ($c) => [mb_strtolower($c->field->name ?? ''), $name($c)],
            isset($monthCols[$col]) => fn ($c) => [$overview[$c->id][$monthCols[$col]], $name($c)],
            default => fn ($c) => [$name($c)],
        };
        $sorted = $clients->values()->sort(fn ($a, $b) => $dir * ($key($a)[0] <=> $key($b)[0]) ?: ($key($a)[1] ?? '') <=> ($key($b)[1] ?? ''))->values();

        $recordsFiltered = $sorted->count();
        $length = (int) $request->input('length', 25);
        $page = $length < 0 ? $sorted : $sorted->slice(max(0, (int) $request->input('start', 0)), max(1, min($length, 2000)))->values();

        $ids = $page->pluck('id')->all();
        $overview = $overview ?: MonthOverview::rows($page, $month)->keyBy(fn ($r) => $r['client']->id);
        $staffing = $staffing ?: StaffingMonth::forClients($page, $month);
        $pending = $ids ? Attendance::where('status', Attendance::PENDING)->whereNull('overtime_id')->whereIn('client_id', $ids)
            ->selectRaw('client_id, COUNT(*) as n')->groupBy('client_id')->pluck('n', 'client_id')->all() : [];

        $data = $page->map(fn (Client $c) => OverviewCells::row(
            $c, $overview[$c->id], $staffing[$c->id], $marking[$c->id], $month, (int) ($pending[$c->id] ?? 0)
        ))->values();

        return response()->json([
            'draw' => (int) $request->input('draw', 1),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
            'counts' => $markCounts,
            'date' => $date->toDateString(),
        ]);
    }

    /** Sort key for "Today": nothing marked first, then the least marked, finished and empty last. */
    private static function markRank(array $day): float
    {
        $order = [MarkingWeek::NONE => 0, MarkingWeek::PART => 1, MarkingWeek::REVIEW => 2, MarkingWeek::DONE => 3, MarkingWeek::EMPTY => 4];

        return ($order[$day['state']] ?? 5) + ($day['posted'] ? $day['marked'] / $day['posted'] / 2 : 0);
    }

    /** Sort key for "This week": days so far not fully marked, most first (ascending). */
    private static function weekRank(array $week): int
    {
        return -count(array_filter($week, fn ($d) => in_array($d['state'], [MarkingWeek::NONE, MarkingWeek::PART], true)));
    }

    /**
     * The day the overview checks marking for: ?date=YYYY-MM-DD inside the chosen month, never
     * after today. With no date, or one outside the month: today for this month, the month's
     * last day for a past month (a future month has nothing to mark yet: today).
     */
    private function markingDate(Request $request, Carbon $month): Carbon
    {
        $today = Carbon::today();
        [$first, $last] = self::markingBounds($month);
        $d = (string) $request->query('date', $request->input('date', ''));
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) ? Carbon::parse($d)->startOfDay() : null;

        if (! $date || $date->lt($first) || $date->gt($last)) {
            $date = $last->copy();
        }

        return $date->gt($today) ? $today : $date;
    }

    /** First and last day the "Marking for" picker allows for a month (never past today). */
    public static function markingBounds(Carbon $month): array
    {
        $today = Carbon::today();
        $first = $month->copy()->startOfMonth()->startOfDay();
        $last = $month->copy()->endOfMonth()->startOfDay();
        if ($last->gt($today)) {
            $last = $today->copy();
        }

        return [$first->gt($last) ? $last->copy() : $first, $last];
    }

    // ---------------------------------------------------------------- one client's month

    public function show(Request $request, Client $client)
    {
        $this->authorizeClient($client);
        $month = $this->month($request);
        $sheet = new MonthSheet($client, $month);
        $staffing = \App\Support\Attendance\StaffingMonth::forClient($client, $month);
        $plans = $client->shiftPlans()->with('user:id,name')->get();
        $newPin = session('new_pin');
        // Clients a guard can be moved to for a shift (the ones this user takes attendance for).
        $moveTargets = Roster::clientsFor(Auth::user())->whereKeyNot($client->id)
            ->orderByRaw('COALESCE(business_name, name)')->get(['id', 'name', 'business_name', 'branch'])
            ->map(fn ($c) => ['id' => $c->id, 'name' => trim(($c->business_name ?: $c->name) . ($c->branch ? ' - ' . $c->branch : ''))])->values();

        return view('attendance.sheet', compact('client', 'sheet', 'month', 'plans', 'newPin', 'moveTargets', 'staffing'));
    }

    /** Set or clear one guard / date / shift. Called by the grid (JSON). */
    public function mark(Request $request, Client $client)
    {
        $this->authorizeClient($client);
        $data = $request->validate([
            'employee_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'shift' => ['required', Rule::in(Attendance::SHIFTS)],
            'status' => ['required', Rule::in(array_merge(array_keys(Attendance::LABELS), ['clear']))],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $date = Carbon::parse($data['date']);
        $guard = employee::findOrFail($data['employee_id']);

        if ($data['status'] === Attendance::PENDING) {
            return response()->json(['message' => 'Awaiting review is set by scans only.'], 422);
        }
        if (in_array($data['status'], [Attendance::PRESENT, Attendance::ABSENT], true) && $date->isAfter(Carbon::today())) {
            return response()->json(['message' => 'Present / absent cannot be marked for a future date.'], 422);
        }
        // Employed that day? After the last day employed (a "T", or a termination) only "T" and
        // Clear; before joining, nothing. docs/guard-attendance.md
        if ($why = \App\Support\Attendance\Employment::whyNot($guard, $date)) {
            if (! in_array($data['status'], [Attendance::TERMINATED, 'clear'], true)) {
                return response()->json(['message' => $why . ' Nothing can be marked for them on ' . $date->format('j M Y') . '.'], 422);
            }
        }
        // Posted here THAT day (a guard moved mid-month belongs to the other sheet before / after),
        // or correcting a record already here for that day.
        $recordedHere = Attendance::where('client_id', $client->id)->where('employee_id', $guard->id)
            ->where('work_date', $date->toDateString())->exists();
        if (! $recordedHere && $data['status'] !== Attendance::TERMINATED && $data['status'] !== 'clear'
            && ! \App\Support\Attendance\Postings::postedOn($guard, $client, $date)) {
            $at = \App\Support\Attendance\Postings::clientOn($guard, $date);
            $name = $at ? (Client::find($at)?->business_name ?: Client::find($at)?->name) : null;

            return response()->json(['message' => $guard->name . ' was not posted to this client on ' . $date->format('j M Y')
                . ($name ? ' (posted at ' . $name . ': mark them on that sheet, or use Move for a shift here).' : '.')], 422);
        }

        $existing = Attendance::where('employee_id', $guard->id)->where('work_date', $date->toDateString())->where('shift', $data['shift'])->first();
        if ($existing?->overtime_id) {
            return response()->json(['message' => 'This shift comes from overtime entry #' . $existing->overtime_id
                . '. Change or delete the overtime entry instead.'], 422);
        }
        if ($existing && (int) $existing->client_id !== (int) $client->id) {
            return response()->json(['message' => 'This guard is already recorded at another client for that shift.'], 422);
        }

        if ($data['status'] === 'clear') {
            $existing?->delete();
        } elseif ($existing) {
            $existing->fill([
                'status' => $data['status'],
                'reason' => ShiftReasons::FOR_STATUS[$data['status']] ?? null,
                'marked_by' => Auth::id(),
                'note' => $data['note'] ?? $existing->note,
            ])->save();
        } else {
            Attendance::create([
                'client_id' => $client->id, 'employee_id' => $guard->id,
                'work_date' => $date->toDateString(), 'shift' => $data['shift'],
                'status' => $data['status'], 'reason' => ShiftReasons::FOR_STATUS[$data['status']] ?? null, 'source' => 'manual',
                'marked_by' => Auth::id(), 'note' => $data['note'] ?? null,
            ]);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Send a guard posted here to another client for one shift ("moved" / relief).
     * The shift is recorded as Present at the other client with moved_from_client_id = this
     * client, so this sheet shows "M - moved to ..." and the guard gets no absent deduction.
     * action=cancel undoes it.
     */
    public function move(Request $request, Client $client)
    {
        $this->authorizeClient($client);
        $data = $request->validate([
            'employee_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'shift' => ['required', Rule::in(Attendance::SHIFTS)],
            'to_client_id' => ['nullable', 'integer', 'required_without:action'],
            'action' => ['nullable', Rule::in(['cancel'])],
        ]);
        $guard = employee::findOrFail($data['employee_id']);
        $date = Carbon::parse($data['date']);
        $existing = Attendance::where('employee_id', $guard->id)->where('work_date', $date->toDateString())->where('shift', $data['shift'])->first();

        if (($data['action'] ?? null) === 'cancel') {
            if (! $existing || (int) $existing->moved_from_client_id !== (int) $client->id || $existing->overtime_id || $existing->source === 'scan') {
                return response()->json(['message' => 'There is no move from this client to cancel for that shift.'], 422);
            }
            $existing->delete();

            return response()->json(['ok' => true]);
        }

        if ($why = \App\Support\Attendance\Employment::whyNot($guard, $date)) {
            return response()->json(['message' => $why], 422);
        }
        if (! \App\Support\Attendance\Postings::postedOn($guard, $client, $date)) {
            return response()->json(['message' => 'Only guards posted to this client that day can be moved from here.'], 422);
        }
        if ($date->isAfter(Carbon::today())) {
            return response()->json(['message' => 'A move can only be recorded for today or earlier.'], 422);
        }
        $to = Client::find($data['to_client_id']);
        if (! $to || (int) $to->id === (int) $client->id || ! Roster::canManage(Auth::user(), $to)) {
            return response()->json(['message' => 'Choose another client you can take attendance for.'], 422);
        }
        if ($existing?->overtime_id) {
            return response()->json(['message' => 'This shift comes from overtime entry #' . $existing->overtime_id . '. Change the overtime entry instead.'], 422);
        }
        if ($existing && (int) $existing->client_id !== (int) $client->id) {
            return response()->json(['message' => 'This guard is already recorded at another client for that shift.'], 422);
        }
        if ($existing && $existing->source === 'scan' && $existing->status === Attendance::PRESENT) {
            return response()->json(['message' => 'This guard signed in here for that shift, so they weren\'t moved.'], 422);
        }

        DB::transaction(function () use ($existing, $guard, $client, $to, $date, $data) {
            $existing?->delete();   // e.g. an absence marked here before the move was known
            Attendance::create([
                'client_id' => $to->id, 'moved_from_client_id' => $client->id,
                'employee_id' => $guard->id, 'work_date' => $date->toDateString(), 'shift' => $data['shift'],
                'status' => Attendance::PRESENT, 'reason' => 'Present', 'source' => 'manual', 'marked_by' => Auth::id(),
                'note' => 'Moved from ' . ($client->business_name ?: $client->name) . ' for the shift',
            ]);
        });

        return response()->json(['ok' => true, 'to' => $to->business_name ?: $to->name]);
    }

    /** Mark every unmarked day so far this month as present (one guard, or everyone with a day/night shift). */
    public function fill(Request $request, Client $client)
    {
        $this->authorizeClient($client);
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'employee_id' => ['nullable', 'integer'],
            // The guards ticked on the sheet; none = every guard posted here.
            'employee_ids' => ['nullable', 'array', 'max:2000'],
            'employee_ids.*' => ['integer'],
            // Optional range inside the month; never past today.
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $monthStart = ShiftPlans::monthStart($data['month']);
        $start = $monthStart->copy();
        $last = $monthStart->copy()->endOfMonth()->startOfDay();
        if (! empty($data['from']) && Carbon::parse($data['from'])->isAfter($start)) {
            $start = Carbon::parse($data['from'])->startOfDay();
        }
        if (! empty($data['to']) && Carbon::parse($data['to'])->isBefore($last)) {
            $last = Carbon::parse($data['to'])->startOfDay();
        }
        if ($last->isAfter(Carbon::today())) {
            $last = Carbon::today();
        }
        if ($start->isAfter($last) || ! $start->isSameMonth($monthStart)) {
            return back()->with('error', 'Choose dates in ' . $monthStart->format('F Y') . ', up to today, with "From" on or before "To".');
        }

        $guards = Roster::guards($client);
        $ids = array_map('intval', $data['employee_ids'] ?? []);
        if (! empty($data['employee_id'])) {
            $ids[] = (int) $data['employee_id'];
        }
        if ($ids) {
            $guards = $guards->whereIn('id', $ids);
            if ($guards->isEmpty()) {
                return back()->with('error', 'None of the ticked guards is posted to this client.');
            }
        }

        $added = 0;
        $skipped = [];
        $postings = \App\Support\Attendance\Postings::month($client, $start, $guards->pluck('id')->all());
        DB::transaction(function () use ($guards, $client, $start, $last, $postings, &$added, &$skipped) {
            foreach ($guards as $guard) {
                if (! in_array($guard->attendance_shift, Attendance::SHIFTS, true)) {
                    $skipped[] = $guard->name;
                    continue;
                }
                $have = Attendance::where('employee_id', $guard->id)
                    ->whereBetween('work_date', [$start->toDateString(), $last->toDateString()])
                    ->pluck('work_date')->map(fn ($d) => $d->toDateString())->flip();
                // Only the days the guard was posted HERE and employed (joined / moved / left mid-month).
                $here = $postings[$guard->id]['here'] ?? [];
                for ($d = $start->copy(); $d->lte($last); $d->addDay()) {
                    if (! isset($have[$d->toDateString()]) && isset($here[$d->day])) {
                        Attendance::create([
                            'client_id' => $client->id, 'employee_id' => $guard->id,
                            'work_date' => $d->toDateString(), 'shift' => $guard->attendance_shift,
                            'status' => Attendance::PRESENT, 'source' => 'manual', 'marked_by' => Auth::id(),
                        ]);
                        $added++;
                    }
                }
            }
        });

        $range = $start->isSameDay($last) ? $start->format('j M') : $start->format('j') . '–' . $last->format('j M');
        $filled = $guards->count() - count($skipped);
        $msg = "Marked {$added} blank day(s) present for {$filled} guard(s), {$range}. Days already marked were left as they were.";
        if ($skipped) {
            $msg .= ' Skipped (set Day or Night first): ' . implode(', ', $skipped) . '.';
        }

        return back()->with('success', $msg);
    }

    public function setShift(Request $request, Client $client)
    {
        $this->authorizeClient($client);
        $data = $request->validate([
            'employee_id' => ['required', 'integer'],
            'shift' => ['nullable', Rule::in(array_keys(Roster::SHIFTS))],
        ]);
        $guard = employee::findOrFail($data['employee_id']);
        abort_unless(Roster::isPosted($guard, $client), 422, 'This guard is not posted to this client.');
        Roster::setShift($client, $guard, $data['shift'] ?? null);

        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('success', 'Shift updated for ' . $guard->name . '.');
    }

    public function savePlan(Request $request, Client $client)
    {
        $this->authorizeClient($client);
        $data = $request->validate(ShiftPlans::rules() + ['effective_month' => ['required', 'date_format:Y-m']]);
        $agreed = ($data['plan_reason'] ?? null) === \App\Models\ClientShiftPlan::AGREED_REDUCTION;
        if ($agreed && $data['until_month'] < $data['effective_month']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['until_month' => 'The reduction has to end in or after the month it starts.']);
        }
        $plan = ShiftPlans::save($client, $data, $data['effective_month'], Auth::id());

        return back()->with('success', 'Shift plan saved from ' . $plan->effective_month->format('F Y') . ': '
            . $plan->day_guards . ' day, ' . $plan->night_guards . ' night guard(s)'
            . ($agreed ? ', agreed with the client until ' . $plan->until_month->format('F Y') . '. The usual plan comes back after that.' : '.'));
    }

    public function saveSite(Request $request, Client $client)
    {
        $this->authorizeClient($client);
        $data = $request->validate([
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'attendance_radius_m' => ['required', 'integer', 'min:30', 'max:5000'],
        ]);
        $client->forceFill($data)->save();

        return back()->with('success', 'Site location saved.');
    }

    /** New secret for the QR poster: old posters stop working at once. */
    public function regenerateToken(Client $client)
    {
        $this->authorizeClient($client);
        $client->forceFill(['attendance_token' => self::newToken()])->save();

        return back()->with('success', 'New QR code created. Print the new poster and replace the old one; the old QR no longer works.');
    }

    public function poster(Client $client)
    {
        $this->authorizeClient($client);
        if (! $client->attendance_token) {
            $client->forceFill(['attendance_token' => self::newToken()])->save();
        }
        $url = route('attend.show', $client->attendance_token);
        $plan = ShiftPlans::forMonth($client->id, now());

        return view('attendance.poster', compact('client', 'url', 'plan'));
    }

    public function resetPin(Client $client, employee $employee)
    {
        $this->authorizeClient($client);
        abort_unless(Roster::isPosted($employee, $client), 422, 'This guard is not posted to this client.');

        $pin = (string) random_int(1000, 9999);
        $employee->forceFill(['attendance_pin' => Hash::make($pin)])->saveQuietly();

        return back()->with('new_pin', ['name' => $employee->name, 'id' => $employee->id, 'pin' => $pin]);
    }

    /**
     * Issue PINs to many guards at once and show printable slips (the only time the PINs are visible).
     * mode=missing: guards without a PIN; mode=all: every guard posted here (old PINs stop working).
     */
    public function issuePins(Request $request, Client $client)
    {
        $this->authorizeClient($client);
        $mode = $request->validate(['mode' => ['required', Rule::in(['missing', 'all'])]])['mode'];

        $guards = Roster::guards($client)->filter(fn ($g) => $mode === 'all' || ! $g->attendance_pin)->values();
        $slips = [];
        DB::transaction(function () use ($guards, &$slips) {
            foreach ($guards as $g) {
                $pin = (string) random_int(1000, 9999);
                employee::whereKey($g->id)->update(['attendance_pin' => Hash::make($pin)]);
                $slips[] = ['id' => $g->id, 'name' => $g->name, 'shift' => $g->attendance_shift, 'pin' => $pin];
            }
        });

        return response()
            ->view('attendance.pin-slips', ['client' => $client, 'slips' => $slips, 'mode' => $mode, 'url' => $client->attendance_token ? route('attend.show', $client->attendance_token) : null])
            ->header('Cache-Control', 'no-store, private');
    }

    public function forgetPhone(Client $client, employee $employee)
    {
        $this->authorizeClient($client);
        abort_unless(Roster::isPosted($employee, $client), 422, 'This guard is not posted to this client.');
        $employee->forceFill(['attendance_device' => null])->saveQuietly();

        return back()->with('success', $employee->name . '\'s phone was cleared. The next phone they sign in with becomes their phone.');
    }

    public function export(Request $request, Client $client)
    {
        $this->authorizeClient($client);
        $sheet = new MonthSheet($client, $this->month($request));
        $name = Str::slug(($client->business_name ?: $client->name) . ' ' . $sheet->month->format('Y-m')) . '-attendance.xlsx';

        return Excel::download(new AttendanceSheetExport($sheet), $name);
    }

    // ---------------------------------------------------------------- supervisor kiosk

    /** Phone page for a supervisor at the site: mark guards by tapping them or scanning their ID card. */
    public function kiosk(Request $request, Client $client)
    {
        $this->authorizeClient($client);
        $plan = ShiftPlans::forMonth($client->id, now());
        $slot = ShiftClock::resolve(now(), $plan);
        if (in_array($request->query('shift'), Attendance::SHIFTS, true) && $request->query('shift') !== $slot['shift']) {
            // Supervisor switched shift: same rules as a guard of that shift signing in now.
            $slot = ShiftClock::resolve(now(), $plan, $request->query('shift'));
            $slot['shift'] = $request->query('shift');
        }
        $date = $slot['date']->toDateString();

        $guards = Roster::guards($client);
        $records = Attendance::where('client_id', $client->id)->where('work_date', $date)->where('shift', $slot['shift'])
            ->get()->keyBy('employee_id');
        [$onShift, $others] = $guards->partition(fn ($g) => ! in_array($g->attendance_shift, ['day', 'night'], true) || $g->attendance_shift === $slot['shift']);

        return view('attendance.kiosk', [
            'client' => $client, 'plan' => $plan, 'date' => $slot['date'], 'shift' => $slot['shift'],
            'onShift' => $onShift->values(), 'others' => $others->values(), 'records' => $records,
            'required' => (int) ($plan?->{$slot['shift'] . '_guards'} ?? 0),
        ]);
    }

    public function kioskMark(Request $request, Client $client)
    {
        $this->authorizeClient($client);
        $data = $request->validate([
            'employee' => ['required', 'string', 'max:30'],   // id, an employee number ("FWSS 45") or the ID-card QR text "ISSOBS-GUARD:45"
            'date' => ['required', 'date_format:Y-m-d'],
            'shift' => ['required', Rule::in(Attendance::SHIFTS)],
            'status' => ['required', Rule::in([Attendance::PRESENT, Attendance::ABSENT])],
            'latitude' => ['nullable', 'numeric'],
            'longitude' => ['nullable', 'numeric'],
            'accuracy' => ['nullable', 'numeric'],
            'device_id' => ['nullable', 'string', 'max:64'],
        ]);
        $date = Carbon::parse($data['date']);
        if ($date->lt(Carbon::yesterday()) || $date->gt(Carbon::today())) {
            return response()->json(['ok' => false, 'message' => 'The kiosk only marks the current shift. Use the monthly sheet for other days.'], 422);
        }

        $id = ScanRecorder::employeeId(preg_replace('/^ISSOBS-GUARD:/i', '', trim($data['employee'])));
        $guard = $id ? employee::find($id) : null;
        if (! $guard) {
            return response()->json(['ok' => false, 'message' => 'Guard not found. Check the ID card or number.'], 422);
        }

        $result = KioskRecorder::record($client, $guard, $date->toDateString(), $data['shift'], $data['status'], Auth::user(), $data);
        unset($result['attendance']);

        return response()->json($result + ['employee_id' => $guard->id], $result['ok'] ? 200 : 422);
    }

    /**
     * A long-lived upload token for this supervisor's phone, so marks made offline can still be
     * uploaded after the login session has expired (POST api/attendance/kiosk-sync). One token per
     * phone: asking again replaces it. It can only upload kiosk marks.
     */
    public function kioskToken(Request $request)
    {
        abort_unless(config('attendance.offline.enabled'), 404);
        $data = $request->validate(['device_id' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{16,64}$/']]);
        $user = Auth::user();
        $name = 'attendance-kiosk:' . $data['device_id'];
        $user->tokens()->where('name', $name)->delete();
        $expires = now()->addDays((int) config('attendance.offline.kiosk_token_days'));
        $token = $user->createToken($name, ['attendance-kiosk'], $expires);

        return response()->json(['token' => $token->plainTextToken, 'expires_at' => $expires->getTimestampMs(), 'user_id' => $user->id]);
    }

    /** Printable ID cards with a QR for the kiosk to scan (one per guard posted here). */
    public function idCards(Client $client)
    {
        $this->authorizeClient($client);

        return view('attendance.id-cards', ['client' => $client, 'guards' => Roster::guards($client)]);
    }

    // ---------------------------------------------------------------- review queue

    public function review(Request $request)
    {
        $clientIds = Roster::clientsFor(Auth::user())->pluck('id')->all();
        $items = Attendance::with(['client:id,name,business_name,branch', 'employee:id,name,phone_number,client_id'])
            ->where('status', Attendance::PENDING)
            ->whereNull('overtime_id')   // overtime entries are approved on the overtime page
            ->whereIn('client_id', $clientIds ?: [0])
            ->orderBy('work_date')->orderBy('checked_in_at')
            ->paginate(50);

        return view('attendance.review', compact('items'));
    }

    public function decide(Request $request, Attendance $attendance)
    {
        $this->authorizeClient($attendance->client);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'trust_phone' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        abort_unless($attendance->status === Attendance::PENDING, 422, 'This sign-in was already reviewed.');
        abort_if((bool) $attendance->overtime_id, 422, 'This comes from an overtime entry: approve or reject the overtime instead.');

        $guard = $attendance->employee;
        $fromElsewhere = $guard && $guard->client_id && (int) $guard->client_id !== (int) $attendance->client_id;

        // A guard from another post: rejecting means they weren't here, which is not an absence at
        // this client (their own post's sheet decides that), so the sign-in is just removed.
        if ($data['decision'] === 'reject' && $fromElsewhere) {
            $attendance->delete();

            return back()->with('success', 'Rejected: the sign-in by ' . $guard->name . ' was removed. They are not posted here, so no absence was recorded.');
        }

        $note = trim(implode('; ', array_filter([$attendance->note, $data['note'] ?? null])));
        $attendance->fill([
            // Approving a guard from another post records them as moved here for the shift.
            'moved_from_client_id' => $data['decision'] === 'approve' && $fromElsewhere ? $guard->client_id : $attendance->moved_from_client_id,
            'status' => $data['decision'] === 'approve' ? Attendance::PRESENT : Attendance::ABSENT,
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
            'note' => $note ?: null,
        ])->save();

        if ($data['decision'] === 'approve' && ! empty($data['trust_phone']) && $attendance->device_id) {
            employee::where('attendance_device', $attendance->device_id)->where('id', '!=', $attendance->employee_id)
                ->update(['attendance_device' => null]);
            employee::whereKey($attendance->employee_id)->update(['attendance_device' => $attendance->device_id]);
        }

        return back()->with('success', ($data['decision'] === 'approve' ? 'Approved: ' : 'Rejected (marked absent): ')
            . ($attendance->employee->name ?? 'guard') . ', ' . $attendance->work_date->format('D j M') . ' ' . $attendance->shift . ' shift.');
    }

    // ---------------------------------------------------------------- helpers

    /**
     * The staffing side panel (JSON): one client's month from StaffingMonth. Read only, so
     * Accounts can open it from the salary pages as well as whoever takes the attendance.
     */
    public function staffing(Request $request, Client $client)
    {
        $user = Auth::user();
        abort_unless(Roster::canManage($user, $client) || $user->canDo('payroll.view'), 403, 'You cannot see this client.');
        $month = $this->month($request);

        return response()->json(\App\Support\Attendance\StaffingMonth::panel(
            \App\Support\Attendance\StaffingMonth::forClient($client, $month), $client));
    }

    private function authorizeClient(?Client $client): void
    {
        abort_unless($client && Roster::canManage(Auth::user(), $client), 403, 'You cannot take attendance for this client.');
    }

    private function month(Request $request): Carbon
    {
        $m = (string) $request->query('month', '');

        return ShiftPlans::monthStart(preg_match('/^\d{4}-\d{2}$/', $m) ? $m : now());
    }

    public static function newToken(): string
    {
        do {
            $token = Str::random(32);
        } while (Client::where('attendance_token', $token)->exists());

        return $token;
    }
}

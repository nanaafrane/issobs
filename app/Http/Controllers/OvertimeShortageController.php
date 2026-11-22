<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Overtime;
use App\Support\Attendance\Roster;
use App\Support\Attendance\ShiftPlans;
use App\Support\Attendance\StaffingMonth;
use App\Support\OvertimePay;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Double duties with no overtime entry (StaffingMonth::missingOvertime): the guard worked the
 * extra shift - it is on the attendance sheet - but nobody entered the overtime that pays it.
 * Here they are listed and, with one click, entered as "Shortage (double duty)" entries paid
 * with the salary. The entries then go through the usual overtime approvals; nothing is paid
 * from this page.
 */
class OvertimeShortageController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        $month = $this->month($request);
        $clients = $this->clients($request);
        $missing = StaffingMonth::missingOvertime($clients, $month);

        return view('overtime.shortages', [
            'month' => $month,
            'missing' => $missing,
            'client' => $request->filled('client') ? $clients->first() : null,
            'amount' => OvertimePay::defaultAmount(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'pick' => ['required', 'array', 'min:1'],
            'pick.*' => ['string', 'regex:/^\d+\|\d+\|\d{4}-\d{2}-\d{2}\|(day|night)$/'],
            'amount' => ['required', 'numeric', 'min:0'],
        ], ['pick.required' => 'Tick at least one double duty to enter.']);

        // Only what this page still lists for this user: nothing can be entered for a client he
        // can't manage, a shift that isn't a double duty, or one that already has an entry.
        $month = ShiftPlans::monthStart($data['month']);
        $allowed = StaffingMonth::missingOvertime($this->clients($request), $month)
            ->keyBy(fn ($d) => $d['client_id'] . '|' . $d['employee_id'] . '|' . $d['date'] . '|' . $d['shift']);

        $made = 0;
        DB::transaction(function () use ($data, $allowed, &$made) {
            foreach (array_unique($data['pick']) as $key) {
                $d = $allowed->get($key);
                if (! $d) {
                    continue;
                }
                $taken = Overtime::where('ot_employee_id', $d['employee_id'])->whereDate('entry_date', $d['date'])
                    ->where('shift', $d['shift'])->lockForUpdate()->exists();
                if ($taken) {
                    continue;
                }
                Overtime::create([
                    'entry_date' => $d['date'], 'shift' => $d['shift'], 'field_id' => $d['client']->field_id,
                    'client_id' => $d['client_id'], 'ot_employee_id' => $d['employee_id'],
                    'absent_employee_note' => 'SHORTAGE', 'reason' => 'Shortage', 'type' => 'shortage',
                    'amount' => $data['amount'], 'pay_by' => 'salary',
                    'notes' => 'Double duty found on the attendance sheet.',
                    'user_1' => Auth::id(), 'status_1' => 'approved', 'date_1' => now(),
                ]);
                $made++;
            }
        });

        if (! $made) {
            throw ValidationException::withMessages(['pick' => 'Those double duties already have overtime entries, or are no longer on the list.']);
        }

        return redirect()->route('overtime.shortages', array_filter(['month' => $data['month'], 'client' => $request->input('client')]))
            ->with('success', $made . ' overtime ' . ($made === 1 ? 'entry' : 'entries') . ' added as "Shortage (double duty)", paid with the salary. They now go through the usual approvals.');
    }

    /** Clients this user takes attendance for (one, if asked). */
    private function clients(Request $request)
    {
        $q = Roster::clientsFor(Auth::user())->orderByRaw('COALESCE(business_name, name)');
        if ($request->filled('client')) {
            $q->whereKey((int) $request->input('client'));
        }

        return $q->get(['id', 'name', 'business_name', 'branch', 'field_id']);
    }

    private function month(Request $request): Carbon
    {
        $m = (string) $request->query('month', '');

        return ShiftPlans::monthStart(preg_match('/^\d{4}-\d{2}$/', $m) ? $m : now());
    }
}

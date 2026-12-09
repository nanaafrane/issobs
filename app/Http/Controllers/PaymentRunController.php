<?php

namespace App\Http\Controllers;

use App\Exports\SalaryPaymentsExport;
use App\Support\PaymentRuns;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Salary payments of a payroll month: the numbered payments (runs) the Finance Manager
 * opens and closes, and the report in the layout of the old "salary payment report" sheet.
 */
class PaymentRunController extends Controller
{

    public function __construct()
    {
        $this->middleware('auth');
    }

    private function authorizeView(): void
    {
        abort_unless(Auth::user()?->canDo('payroll.view') || Auth::user()?->canDo('payroll.reports'), 403);
    }

    private function authorizeManage(): void
    {
        abort_unless(Auth::user()?->canDo('payroll.pay'), 403, 'You need "Pay out" (Payroll) to manage payments.');
    }

    private function monthFrom(Request $request)
    {
        $month = $request->input('month');
        if (! $month || ! preg_match('/^\d{4}-\d{2}(-\d{2})?$/', (string) $month)) {
            $month = DB::table('salaries')->max('salary_month') ?: now()->toDateString();
        }

        return PaymentRuns::month(strlen($month) === 7 ? $month . '-01' : $month);
    }

    public function index(Request $request)
    {
        $this->authorizeView();
        $month = $this->monthFrom($request);
        $report = PaymentRuns::report($month);
        $ymSql = DB::getDriverName() === 'sqlite' ? "strftime('%Y-%m', salary_month)" : 'DATE_FORMAT(salary_month, "%Y-%m")';
        $months = DB::table('salaries')->selectRaw("DISTINCT {$ymSql} as ym")
            ->whereNotNull('salary_month')->where('salary_month', '>', '2000-01-01')->orderByDesc('ym')->limit(36)->pluck('ym');
        $canManage = Auth::user()->canDo('payroll.pay');

        return view('salaries.payments', compact('report', 'month', 'months', 'canManage'));
    }

    public function start(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate([
            'month' => ['required', 'date'],
            'run_date' => ['nullable', 'date'],
            'funds_released' => ['nullable', 'numeric', 'min:0'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $previous = PaymentRuns::openRun($data['month']);
        $run = PaymentRuns::start($data['month'], $data['run_date'] ?? null, isset($data['funds_released']) ? (float) $data['funds_released'] : null,
            $data['reference'] ?? null, $data['notes'] ?? null);

        return redirect()->route('salary-payments.index', ['month' => PaymentRuns::month($data['month'])->format('Y-m')])
            ->with('success', ($previous ? 'Closed Payment ' . $previous->number . '. ' : '') . 'Started ' . PaymentRuns::label($run)
                . '. Every approval from now on is recorded in it.');
    }

    public function close(Request $request, int $run)
    {
        $this->authorizeManage();
        $row = DB::table('payment_runs')->find($run) ?? abort(404);
        if ($row->status !== 'open') {
            return back()->with('error', PaymentRuns::label($row) . ' is already closed.');
        }
        // What is left goes back to the accounts, or on to the next payment of the channel.
        $request->validate(['bank_reported' => ['nullable', 'numeric', 'min:0'], 'bank_note' => ['nullable', 'string', 'max:255']]);
        $result = \App\Support\SalaryFunding::close($row, $request->input('close_choice'), $request->input('close_reason'),
            $request->filled('bank_reported') ? (float) $request->input('bank_reported') : null, $request->input('bank_note'));
        $done = match ($result['choice']) {
            'release' => ' GH₵ ' . number_format($result['left'], 2) . ' no longer reserved: it stays in the account(s).',
            'return' => ' GH₵ ' . number_format($result['left'], 2) . ' returned to the account(s) it came from.',
            'carry' => ' GH₵ ' . number_format($result['left'], 2) . ' carried to the next ' . (\App\Support\SalaryFunding::CHANNELS[$row->channel] ?? '') . ' payment.',
            default => '',
        };

        if (($result['difference'] ?? null) !== null) {
            $done .= abs($result['difference']) > 0.004 ? ' Bank statement differs by GH₵ ' . number_format($result['difference'], 2) . ' (noted).' : ' Bank statement agrees.';
        }

        return back()->with('success', 'Closed ' . PaymentRuns::label($row) . '.' . $done . ' Fund salaries again to start the next payment.');
    }

    public function update(Request $request, int $run)
    {
        $this->authorizeManage();
        $row = DB::table('payment_runs')->find($run) ?? abort(404);
        $data = $request->validate([
            'run_date' => ['required', 'date'],
            'funds_released' => ['nullable', 'numeric', 'min:0'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
        // Date, funds and reference are details of the payment; what was paid in it never changes here.
        DB::table('payment_runs')->where('id', $row->id)->update([
            'run_date' => $data['run_date'],
            'funds_released' => $data['funds_released'] ?? null,
            'reference' => $data['reference'] ?? null,
            'notes' => $data['notes'] ?? null,
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Updated Payment ' . $row->number . '.');
    }

    public function payDifferences(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate([
            'month' => ['required', 'date'],
            'salary' => ['nullable', 'array'],
            'salary.*' => ['integer'],
        ]);
        $ids = isset($data['salary']) ? array_map('intval', $data['salary']) : null;
        if ($ids === []) {
            return back()->with('error', 'No salaries selected.');
        }
        $result = PaymentRuns::payDifferences($data['month'], $ids);
        if (! $result['count']) {
            return back()->with('error', 'Nothing to pay: no approved salary is owed a difference.');
        }

        return back()->with('success', 'Paid the difference for ' . $result['count'] . ' salar' . ($result['count'] === 1 ? 'y' : 'ies')
            . ' (GH₵ ' . number_format($result['amount'], 2) . ') in ' . PaymentRuns::label($result['run']) . '.');
    }

    /** Who makes up one cell of the report. */
    public function cell(Request $request)
    {
        $this->authorizeView();
        $month = $this->monthFrom($request);
        $row = in_array($request->input('row'), [PaymentRuns::ROW_MAIN, PaymentRuns::ROW_HOLD, PaymentRuns::ROW_TOPUP], true) ? $request->input('row') : PaymentRuns::ROW_MAIN;
        $run = $request->input('run') === 'before' ? 'before' : (string) (int) $request->input('run');
        $field = $request->filled('field') ? (int) $request->input('field') : null;

        $people = PaymentRuns::cell($month, $run, $field, $row);

        return response()->json([
            'count' => $people->count(),
            'total' => round($people->sum('amount'), 2),
            'people' => $people->map(fn ($p) => [
                'employee_id' => $p->employee_id, 'name' => $p->name ?? 'Unknown', 'kind' => $p->kind, 'amount' => round((float) $p->amount, 2),
            ])->values(),
        ]);
    }

    /**
     * The people behind a number: a summary card (paid, outstanding, hold, total), a staff
     * count in the report, or a field office. Each with client, shift and how they are paid,
     * and totals per bank and for MoMo.
     */
    public function people(Request $request)
    {
        $this->authorizeView();
        $month = $this->monthFrom($request);
        $row = in_array($request->input('row'), [PaymentRuns::ROW_MAIN, PaymentRuns::ROW_HOLD, PaymentRuns::ROW_TOPUP], true) ? $request->input('row') : null;
        $filter = in_array($request->input('filter'), ['paid', 'outstanding'], true) ? $request->input('filter') : null;
        $f = $request->input('field');
        $field = $f === 'none' ? 'none' : (is_numeric($f) ? (int) $f : null);

        $runKey = $request->input('run');
        $runKey = $runKey === 'before' ? 'before' : (is_numeric($runKey) ? (string) (int) $runKey : null);

        $channel = in_array($request->input('channel'), ['bank', 'momo'], true) ? $request->input('channel') : null;
        $b = $request->input('bank');
        $bank = $b === 'none' ? 'none' : (is_numeric($b) ? (int) $b : null);

        $people = PaymentRuns::people($month, $field, $row, $filter, null, $runKey, $channel, $bank);
        $sums = function ($in) {
            return ['staff' => $in->count(), 'net' => round($in->sum('net'), 2), 'paid' => round($in->sum('paid'), 2), 'outstanding' => round($in->sum('outstanding'), 2),
                'brought_forward' => round($in->sum('brought_forward'), 2), 'paid_in' => round($in->sum('paid_in'), 2),
                'paid_staff' => $in->filter(fn ($p) => abs((float) ($p->paid_in ?? 0)) >= 0.005)->count(),
                'outstanding_after' => round($in->sum('outstanding_after'), 2)];
        };
        $rows = [];
        foreach ([PaymentRuns::ROW_MAIN, PaymentRuns::ROW_HOLD, PaymentRuns::ROW_TOPUP] as $rk) {
            $rows[$rk] = $sums($people->where('row', $rk));
        }
        // For one office: each bank / MoMo across all offices too, to see the office's share.
        $all = $field !== null ? PaymentRuns::channels(PaymentRuns::people($month, null, $row, $filter, null, $runKey, $channel)) : null;

        $runInfo = null;
        if ($runKey !== null) {
            $r = $runKey === 'before' ? null : DB::table('payment_runs')->find((int) $runKey);
            $runInfo = ['key' => $runKey, 'label' => $r ? PaymentRuns::label($r) : 'Approved before payment runs', 'number' => $r?->number ?? 0,
                'status' => $r?->status, 'channel' => $r?->channel];
        }

        return response()->json([
            'run' => $runInfo,
            'field' => $field,
            'count' => $people->count(),
            'totals' => $sums($people),
            'net' => round($people->sum('net'), 2),
            'paid' => round($people->sum('paid'), 2),
            'outstanding' => round($people->sum('outstanding'), 2),
            'rows' => $rows,
            'channels' => PaymentRuns::channels($people),
            'channels_all' => $all,
            // For one bank: which field offices its staff are in.
            'offices' => $bank !== null ? PaymentRuns::offices($people) : null,
            'scope' => ['channel' => $channel, 'bank' => $bank, 'field' => $field],
            'people' => $people->map(fn ($p) => [
                'id' => $p->id, 'employee_id' => $p->employee_id, 'name' => $p->name ?? 'Unknown', 'row' => $p->row, 'kind' => $p->kind,
                'status' => $p->status, 'net' => $p->net, 'paid' => $p->paid, 'outstanding' => $p->outstanding,
                'brought_forward' => $p->brought_forward ?? null, 'paid_in' => $p->paid_in ?? null, 'outstanding_after' => $p->outstanding_after ?? null,
                'client' => $p->client, 'shift' => $p->shift, 'office' => $p->office,
                'channel' => $p->channel, 'bank_id' => $p->bank_id ? (int) $p->bank_id : null, 'bank' => $p->channel === 'bank' ? ($p->bank_name ?: 'Bank not set') : 'MoMo',
            ])->values(),
        ]);
    }

    public function export(Request $request)
    {
        $this->authorizeView();
        $month = $this->monthFrom($request);

        return Excel::download(new SalaryPaymentsExport(PaymentRuns::report($month)), strtoupper($month->format('F_Y')) . '_SALARY_PAYMENT_REPORT.xlsx');
    }
}

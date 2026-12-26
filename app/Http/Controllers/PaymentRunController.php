<?php

namespace App\Http\Controllers;

use App\Exports\SalaryPaymentPeopleExport;
use App\Exports\SalaryPaymentReportExport;
use App\Exports\SalaryPaymentsExport;
use App\Support\BankSalaryFile;
use App\Support\PaymentRuns;
use App\Support\SalaryActions;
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
        // Receipts that were waiting for this month's salaries: paid with them now.
        app(\App\Services\Receipts\ReceiptSalaries::class)->linkAwaiting($month);
        $report = PaymentRuns::report($month);
        $byReceipt = \App\Services\Receipts\ReceiptSalaries::forMonth($month);
        $byCreditor = \App\Services\Banking\CreditorBook::salariesOf($month);
        $ymSql = DB::getDriverName() === 'sqlite' ? "strftime('%Y-%m', salary_month)" : 'DATE_FORMAT(salary_month, "%Y-%m")';
        $months = DB::table('salaries')->selectRaw("DISTINCT {$ymSql} as ym")
            ->whereNotNull('salary_month')->where('salary_month', '>', '2000-01-01')->orderByDesc('ym')->limit(36)->pluck('ym');
        $canManage = Auth::user()->canDo('payroll.pay');

        return view('salaries.payments', compact('report', 'month', 'months', 'canManage', 'byReceipt', 'byCreditor') + [
            'can' => SalaryActions::can(Auth::user()),
            'categories' => \App\Support\CategoryPayroll::latestCategorySub($month)->pluck('name', 'client_id'),
        ]);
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

        // Guards not approved yet stay on its pay list until they are moved to the next payment.
        $waiting = collect(\App\Support\PayList::listed($row))->sum('n');
        $next = $waiting ? ' ' . $waiting . ' guard(s) are still on its pay list: after funding, open that Pay list and move them to the new payment.' : '';

        return back()->with('success', 'Closed ' . PaymentRuns::label($row) . '.' . $done . ' Fund salaries again to start the next payment.' . $next);
    }

    /** A closed payment: take out a guard ticked by mistake and put in the one really paid. */
    public function replaceForm(int $run)
    {
        abort_unless(\App\Support\SalaryReplacement::allowed(Auth::user()), 403, 'Only a Finance Manager can replace a guard in a payment.');
        $row = DB::table('payment_runs')->find($run) ?? abort(404);

        return view('salaries.payment_replace', [
            'run' => $row,
            'label' => PaymentRuns::label($row),
            'problem' => \App\Support\SalaryReplacement::runProblem($row),
            'outs' => \App\Support\SalaryReplacement::outCandidates($row),
            'ins' => \App\Support\SalaryReplacement::inCandidates($row),
            'done' => \App\Support\SalaryUnapproval::history((int) $row->id)->whereNotNull('replaced_by'),
        ]);
    }

    public function replace(Request $request, int $run)
    {
        abort_unless(\App\Support\SalaryReplacement::allowed(Auth::user()), 403, 'Only a Finance Manager can replace a guard in a payment.');
        $row = DB::table('payment_runs')->find($run) ?? abort(404);
        $data = $request->validate([
            'out_salary' => ['required', 'integer'],
            'in_salary' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:' . \App\Support\SalaryUnapproval::MAX_NOTE],
        ], ['out_salary.required' => 'Choose the guard paid by mistake.', 'in_salary.required' => 'Choose the guard who was really paid.']);
        $r = \App\Support\SalaryReplacement::replace($row, (int) $data['out_salary'], (int) $data['in_salary'], (string) ($data['note'] ?? ''));
        $diff = round($r['in_amount'] - $r['out_amount'], 2);

        return redirect()->route('salary-payments.replace', $row->id)->with('success', ($r['out']->employee?->name ?? 'Salary ' . $r['out']->id)
            . ' (GH₵ ' . number_format($r['out_amount'], 2) . ') taken out of ' . PaymentRuns::label($row) . ' and pending again; '
            . ($r['in']->employee?->name ?? 'Salary ' . $r['in']->id) . ' (GH₵ ' . number_format($r['in_amount'], 2) . ') recorded as paid in it instead.'
            . (abs($diff) >= 0.005 ? ' The payment paid GH₵ ' . number_format(abs($diff), 2) . ($diff > 0 ? ' more' : ' less') . '.' : ''));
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
        $run = in_array($request->input('run'), ['before', PaymentRuns::RECEIPT, PaymentRuns::CREDITOR], true) ? $request->input('run') : (string) (int) $request->input('run');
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
    /**
     * The people behind a number (a card, a cell, a field office) as the modal loads them,
     * with the payment they belong to (if any) and the column labels.
     */
    private function peopleFor(Request $request): array
    {
        $month = $this->monthFrom($request);
        $row = in_array($request->input('row'), [PaymentRuns::ROW_MAIN, PaymentRuns::ROW_HOLD, PaymentRuns::ROW_TOPUP], true) ? $request->input('row') : null;
        $filter = in_array($request->input('filter'), ['paid', 'outstanding'], true) ? $request->input('filter') : null;
        $f = $request->input('field');
        $field = $f === 'none' ? 'none' : (is_numeric($f) ? (int) $f : null);

        $runKey = $request->input('run');
        $runKey = in_array($runKey, ['before', PaymentRuns::RECEIPT, PaymentRuns::CREDITOR], true) ? $runKey : (is_numeric($runKey) ? (string) (int) $runKey : null);

        $channel = in_array($request->input('channel'), ['bank', 'momo'], true) ? $request->input('channel') : null;
        $b = $request->input('bank');
        $bank = $b === 'none' ? 'none' : (is_numeric($b) ? (int) $b : null);

        $payment = $runKey !== null;
        $people = SalaryActions::decorate(PaymentRuns::measure(PaymentRuns::people($month, $field, $row, $filter, null, $runKey, $channel, $bank), $payment), $month);

        $runInfo = null;
        if ($payment) {
            $r = in_array($runKey, ['before', PaymentRuns::RECEIPT, PaymentRuns::CREDITOR], true) ? null : DB::table('payment_runs')->find((int) $runKey);
            $runInfo = ['key' => $runKey, 'label' => $r ? PaymentRuns::label($r) : (PaymentRuns::OTHERS[$runKey][1] ?? 'Approved before payment runs'), 'number' => $r?->number ?? 0,
                'status' => $r?->status, 'channel' => $r?->channel];
        }
        // The same three figures everywhere: base, paid, left (with staff counts).
        $labels = $payment
            ? ['base' => $runInfo['number'] > 0 ? 'Brought forward' : 'Owed', 'paid' => 'Paid in this payment', 'left' => 'Outstanding after']
            : ['base' => 'Total salaries', 'paid' => 'Paid', 'left' => 'Outstanding'];

        return compact('month', 'row', 'filter', 'field', 'runKey', 'channel', 'bank', 'payment', 'people', 'runInfo', 'labels');
    }

    public function people(Request $request)
    {
        $this->authorizeView();
        ['month' => $month, 'row' => $row, 'filter' => $filter, 'field' => $field, 'runKey' => $runKey, 'channel' => $channel, 'bank' => $bank,
            'payment' => $payment, 'people' => $people, 'runInfo' => $runInfo, 'labels' => $labels] = $this->peopleFor($request);
        // For one office: each bank / MoMo across all offices too, to see the office's share.
        $all = $field !== null
            ? collect(PaymentRuns::byChannel(PaymentRuns::measure(PaymentRuns::people($month, null, $row, $filter, null, $runKey, $channel), $payment)))->keyBy('key')
            : null;

        return response()->json([
            'run' => $runInfo,
            'labels' => $labels,
            'totals' => PaymentRuns::tally($people),
            'by_office' => PaymentRuns::byOffice($people),
            'by_channel' => PaymentRuns::byChannel($people),
            // Bank and MoMo apart: banks (Bank staff only), and offices for each channel.
            'by_bank' => PaymentRuns::byChannel($people->where('channel', 'bank')),
            'by_office_bank' => PaymentRuns::byOffice($people->where('channel', 'bank')),
            'by_office_momo' => PaymentRuns::byOffice($people->where('channel', 'momo')),
            'by_channel_all' => $all,
            'funds' => SalaryActions::funds($month),
            'scope' => ['channel' => $channel, 'bank' => $bank, 'field' => $field, 'row' => $row, 'filter' => $filter],
            'people' => $people->map(fn ($p) => [
                'id' => $p->id, 'employee_id' => $p->employee_id, 'name' => $p->name ?? 'Unknown', 'row' => $p->row, 'kind' => $p->kind,
                'status' => $p->status, 'net' => $p->net, 'base' => round($p->base, 2), 'paid' => round($p->paid_amt, 2), 'left' => round($p->left, 2),
                'client' => $p->client, 'role' => $p->role, 'shift' => $p->shift, 'office' => $p->office, 'field_id' => $p->field_id ? (int) $p->field_id : null,
                'channel' => $p->channel, 'bank_id' => $p->bank_id ? (int) $p->bank_id : null, 'bank' => $p->channel === 'bank' ? ($p->bank_name ?: 'Bank not set') : 'MoMo',
                // What can be done to him here (App\Support\SalaryActions), and what decides who is paid first.
                'state' => $p->state, 'list' => $p->list, 'list_run' => $p->list_run, 'budget' => $p->budget, 'to_pay' => $p->to_pay, 'no_net' => $p->no_net,
                'priority' => $p->priority, 'priority_html' => \App\Support\PayPriority::badge($p->priority, $p->priority_reason),
                'client_id' => $p->client_id, 'category' => $p->category, 'note' => $p->note,
            ])->values(),
        ]);
    }

    /**
     * Loaded after a list, so the list itself opens at once: has each client paid its invoice
     * (clients=1), and what the guards on the page on screen worked (ids=1,2,3).
     */
    public function peopleDetails(Request $request)
    {
        $this->authorizeView();
        $month = $this->monthFrom($request);
        $span = \App\Support\PayrollMonth::span($month);
        $worked = [];
        $ids = array_slice(\App\Support\ServerTable::ids($request->input('ids')), 0, 100);
        if ($ids) {
            $salaries = \App\Models\Salary::with('employee:id,name')->whereIn('id', $ids)->whereBetween('salary_month', $span)->get();
            foreach (\App\Support\SalaryShifts::forSalaries($salaries) as $id => $i) {
                $worked[$id] = \App\Support\SalaryShifts::worked($i['worked'], $i['shift']);
            }
        }

        return response()->json([
            'invoices' => $request->boolean('clients')
                ? (object) SalaryActions::invoices(DB::table('salaries')->whereBetween('salary_month', $span)->whereNotNull('client_id')->distinct()->pluck('client_id')->all(), $month)
                : null,
            'worked' => (object) $worked,
        ]);
    }

    /** One action on the guards ticked in a list (App\Support\SalaryActions). Answers {level, message}. */
    public function act(Request $request)
    {
        $data = $request->validate([
            'act' => ['required', \Illuminate\Validation\Rule::in(array_keys(SalaryActions::ACTS))],
            'reason' => ['nullable', 'string', 'max:255'],
            'amounts' => ['nullable', 'array'],
        ]);
        abort_unless(SalaryActions::can(Auth::user())[$data['act']] ?? false, 403, 'You are not allowed to do this. Ask a Finance Manager.');
        $ids = \App\Support\ServerTable::ids($request->input('ids'));
        if (! $ids) {
            return response()->json(['level' => 'error', 'message' => 'Tick at least one guard.'], 422);
        }

        return response()->json(SalaryActions::run($data['act'], $ids, $data));
    }

    /**
     * The staff list of the people modal as Excel, filtered the way it is on screen:
     * the Main / Hold / Top-ups tab, All / Paid / Outstanding, a clicked bank or office, and the search.
     */
    public function exportPeople(Request $request)
    {
        $this->authorizeView();
        ['month' => $month, 'people' => $people, 'runInfo' => $runInfo, 'labels' => $labels, 'bank' => $bank, 'filter' => $filter, 'field' => $field] = $this->peopleFor($request);

        $rowNames = [PaymentRuns::ROW_MAIN => 'Main', PaymentRuns::ROW_HOLD => 'Hold', PaymentRuns::ROW_TOPUP => 'Top-ups'];
        $tab = array_key_exists((string) $request->input('tab'), $rowNames) ? $request->input('tab') : null;
        $show = in_array($request->input('show'), ['paid', 'left'], true) ? $request->input('show') : null;
        $pickType = in_array($request->input('pick_type'), ['bank', 'office', 'bankOffice', 'momoOffice'], true) ? $request->input('pick_type') : null;
        $pickKey = $pickType ? (string) $request->input('pick_key') : null;
        $search = mb_strtolower(trim((string) $request->input('search')));
        // The "Filters" row (state, pay priority, client category, client's invoice).
        $extra = array_map(fn ($k) => is_string($request->input($k)) ? $request->input($k) : '', ['state' => 'state', 'priority' => 'priority', 'category' => 'category', 'invoice' => 'invoice']);
        $people = SalaryActions::filter($people, $extra, $extra['invoice'] !== '' ? SalaryActions::invoices($people->pluck('client_id')->all(), $month) : []);

        // The same tests as keep() / picked() on the page.
        $list = $people->filter(function ($p) use ($tab, $show, $pickType, $pickKey, $search) {
            if ($tab && $p->row !== $tab) {
                return false;
            }
            if ($pickType) {
                if ($pickType === 'bank') {
                    $chan = $p->channel === 'momo' ? 'momo' : 'b' . ((int) $p->bank_id);
                    if ($chan !== $pickKey) {
                        return false;
                    }
                } else {
                    if ('f' . ((int) $p->field_id) !== $pickKey) {
                        return false;
                    }
                    if (($pickType === 'momoOffice' && $p->channel !== 'momo') || ($pickType === 'bankOffice' && $p->channel !== 'bank')) {
                        return false;
                    }
                }
            }
            if ($show === 'paid' && abs((float) $p->paid_amt) < 0.005) {
                return false;
            }
            if ($show === 'left' && abs((float) $p->left) < 0.005) {
                return false;
            }
            if ($search !== '' && ! str_contains(mb_strtolower(($p->name ?? 'Unknown') . ' ' . ($p->employee_id ?? '') . ' ' . ($p->client ?? '')), $search)) {
                return false;
            }

            return true;
        })->values();

        // What the list is, in words, for the sheet's second line.
        $title = trim(preg_replace('/^[=+\-@\t\r]+/', '', (string) $request->input('title'))) ?: 'Salary payments · ' . $month->format('F Y');
        $first = $list->first();
        $what = array_filter([
            $runInfo['label'] ?? null,
            $tab ? $rowNames[$tab] : 'All',
            $show ? $labels[$show] : null,
            $pickType === 'bank' && $first ? ($first->channel === 'bank' ? ($first->bank_name ?: 'Bank not set') : 'MoMo') : null,
            $pickType && $pickType !== 'bank' && $first ? $first->office . ($pickType === 'momoOffice' ? ' (MoMo)' : ($pickType === 'bankOffice' ? ' (Bank)' : '')) : null,
            ...array_map(fn ($v) => str_replace(['inv-', '_'], ['client invoice: ', ' '], $v), array_values(array_filter($extra))),
            $search !== '' ? 'search "' . $request->input('search') . '"' : null,
        ]);

        // file=bank: the salary file of the one bank listed, for these same guards.
        if ($request->input('file') === 'bank') {
            if (in_array($runInfo['key'] ?? null, [PaymentRuns::RECEIPT, PaymentRuns::CREDITOR], true)) {
                return back()->with('error', 'These salaries were not paid through a bank, so there is no bank file for them.');
            }
            $bankId = $pickType === 'bank' ? BankSalaryFile::bankId($pickKey) : BankSalaryFile::bankId($bank);
            $showing = $show ?? ['paid' => 'paid', 'outstanding' => 'left'][$filter] ?? null;
            // Nothing chosen but the bank: its whole month, which needs no note.
            $words = $showing || $runInfo || $tab || $search !== '' || $field !== null || array_filter($extra) || ($pickType && $pickType !== 'bank');

            return BankSalaryFile::download($bankId, $month, $bankId ? BankSalaryFile::linesForPeople($list, $bankId, $showing, $runInfo['key'] ?? null) : [],
                $words ? implode(' · ', array_unique([...($showing ? [$labels[$showing]] : []), ...array_diff($what, ['All'])])) : '');
        }

        return Excel::download(new SalaryPaymentPeopleExport($list, $labels, $title, implode(' · ', $what)),
            strtoupper(\Illuminate\Support\Str::slug($title, '_')) . '.xlsx');
    }

    public function export(Request $request)
    {
        $this->authorizeView();
        $month = $this->monthFrom($request);
        // The "Payment report" table as it is on the page.
        if ($request->input('table') === 'report') {
            return Excel::download(new SalaryPaymentReportExport(PaymentRuns::report($month)), strtoupper($month->format('F_Y')) . '_PAYMENT_REPORT.xlsx');
        }

        return Excel::download(new SalaryPaymentsExport(PaymentRuns::report($month)), strtoupper($month->format('F_Y')) . '_SALARY_PAYMENT_REPORT.xlsx');
    }
}

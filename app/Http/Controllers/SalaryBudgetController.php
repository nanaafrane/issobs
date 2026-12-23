<?php

namespace App\Http\Controllers;

use App\Support\PayList;
use App\Support\PaymentRuns;
use App\Support\SalaryBudget;
use App\Support\SalaryFunding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Payroll > Salary budget: the guards chosen for the next payment and what it needs per bank and
 * for MoMo, before it is funded (App\Support\SalaryBudget).
 */
class SalaryBudgetController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        $m = $request->input('month');
        $month = PaymentRuns::month(is_string($m) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) ? $m . '-01' : (DB::table('salaries')->max('salary_month') ?: now()->toDateString()));
        $salaries = SalaryBudget::salaries($month);
        $plans = [];
        foreach (array_keys(SalaryFunding::CHANNELS) as $c) {
            $plans[$c] = SalaryBudget::plan($month, $c);
        }

        return view('salaries.budget', [
            'month' => $month,
            'salaries' => $salaries,
            'groups' => SalaryBudget::groups($salaries),
            'plans' => $plans,
            'wallets' => SalaryFunding::wallets()->map(fn ($w) => (object) ['name' => $w->name, 'free' => SalaryFunding::free($w)]),
            'canSave' => PayList::canSave(Auth::user()),
            'canDecide' => PayList::canDecide(Auth::user()),
            'canFund' => (bool) Auth::user()?->canDo('banking.create'),
        ]);
    }

    /** Take guards off the budget, or move a channel's guards to the pay list once it is funded. */
    public function act(Request $request)
    {
        abort_unless(PayList::canSave(Auth::user()), 403, 'Only Accounts can change the salary budget.');
        $data = $request->validate([
            'act' => ['required', 'in:remove,pay_list'],
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'channel' => ['required_if:act,pay_list', Rule::in(array_keys(SalaryFunding::CHANNELS))],
            'ids' => ['required_if:act,remove', 'array'],
            'ids.*' => ['integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], ['ids.required_if' => 'Tick at least one guard.']);

        if ($data['act'] === 'remove') {
            $n = SalaryBudget::remove(array_map('intval', $data['ids']));

            return back()->with('success', $n . ' taken off the budget. Their salaries have not changed.');
        }

        $r = SalaryBudget::toPayList($data['month'] . '-01', $data['channel'], $data['reason'] ?? null);
        if ($r['problems']) {
            return back()->withInput()->with('error', implode(' ', $r['problems']) . (PayList::canDecide(Auth::user()) ? ' To move them anyway, give a reason.' : ''));
        }
        if (! $r['saved']) {
            return back()->with('error', 'Nothing moved: no ' . SalaryFunding::CHANNELS[$data['channel']] . ' guard in the budget can go on the pay list.');
        }

        return redirect()->route('pay-list.show', array_key_first($r['runs']))
            ->with('success', $r['saved'] . ' (GH₵ ' . number_format($r['amount'], 2) . ') moved from the budget to the pay list of ' . implode('; ', $r['runs']) . ' as Saved. A Finance Manager or Director confirms and approves them.');
    }
}

<?php

namespace App\Http\Controllers;

use App\Support\PayList;
use App\Support\PaymentRuns;
use App\Support\SalaryFunding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Salary payments > Pay list: the guards saved to a payment, confirmed and approved by a
 * Finance Manager or Director with one button (Confirm for saved, Approve for confirmed).
 */
class PayListController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware(function ($request, $next) {
            abort_unless(PayList::canSave(Auth::user()), 403, 'Only Accounts can open the pay list.');

            return $next($request);
        });
    }

    private function run(int $run): object
    {
        return DB::table('payment_runs')->find($run) ?? abort(404);
    }

    public function show(int $run)
    {
        $run = $this->run($run);
        $rows = PayList::rows($run);
        $funded = SalaryFunding::isFunded($run);

        return view('salaries.pay_list', [
            'run' => $run,
            'label' => PaymentRuns::label($run),
            'rows' => $rows,
            'removed' => PayList::removedToday($run),
            'funded' => $funded ? SalaryFunding::funded($run) : 0.0,
            'paid' => SalaryFunding::paid($run),
            'left' => $funded ? SalaryFunding::left($run) : 0.0,
            'isFunded' => $funded,
            'canDecide' => PayList::canDecide(Auth::user()),
        ]);
    }

    public function act(Request $request, int $run)
    {
        $run = $this->run($run);
        $data = $request->validate([
            'act' => ['required', 'in:confirm,approve,remove,add_back'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], ['ids.required' => 'Tick at least one guard.']);
        $ids = array_map('intval', $data['ids']);
        if (in_array($data['act'], ['confirm', 'approve'], true) && ! PayList::canDecide(Auth::user())) {
            abort(403, 'Only a Finance Manager or Director confirms and approves salaries.');
        }
        if ($run->status !== 'open' && $data['act'] !== 'remove') {
            return back()->with('error', PaymentRuns::label($run) . ' is closed.');
        }

        switch ($data['act']) {
            case 'confirm':
                $n = PayList::confirm($run, $ids);

                return back()->with('success', $n . ' confirmed. Tick them (Confirmed) and press Approve to pay them.');
            case 'approve':
                $r = PayList::approve($run, $ids, $data['reason'] ?? null);
                if ($r['problem']) {
                    return back()->withInput()->with('error', $r['problem']);
                }
                $msg = $r['approved'] . ' approved and paid in ' . PaymentRuns::label($run) . ' (GH₵ ' . number_format($r['amount'], 2) . ').';
                if ($r['changed']) {
                    $msg .= ' Changed since confirmed, so back to Saved: ' . implode(', ', $r['changed']) . '.';
                }

                return back()->with($r['approved'] ? 'success' : 'error', $msg);
            case 'remove':
                $n = PayList::remove($run, $ids);

                return back()->with('success', $n . ' taken off the pay list: back to pending on the Bank / MoMo pages.');
            default:   // add_back
                $r = PayList::save($ids, $data['reason'] ?? null);
                if ($r['problems']) {
                    return back()->with('error', implode(' ', $r['problems']));
                }

                return back()->with('success', $r['saved'] . ' added back to the pay list.');
        }
    }
}

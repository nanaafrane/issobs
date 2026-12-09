<?php

namespace App\Http\Controllers;

use App\Support\PaymentRuns;
use App\Support\SalaryFunding;
use App\Support\SubmissionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Accounts > Fund salaries. Bank: choose the bank(s) already holding the salary money. MoMo:
 * send money from bank(s) into the wallet (a transfer). Either opens (or adds to) the month's
 * Bank or MoMo salary payment, which the pay list then draws on.
 */
class SalaryFundingController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    private function allow(): void
    {
        // Funding salaries is paying out from a bank.
        abort_unless(Auth::user()?->canDo('banking.create'), 403);
    }

    public function create(Request $request)
    {
        $this->allow();
        $channel = $request->input('channel') === 'momo' ? 'momo' : 'bank';
        $m = $request->input('month');
        $month = PaymentRuns::month(is_string($m) && preg_match('/^\d{4}-\d{2}$/', $m) ? $m . '-01' : (DB::table('salaries')->max('salary_month') ?: now()->toDateString()));
        // Bank: the salary banks themselves. MoMo: the banks money is sent from, plus the wallet.
        $sources = ['bank' => SalaryFunding::sources('bank'), 'momo' => SalaryFunding::walletSources()];
        $wallets = SalaryFunding::wallets();
        $bankNeeds = SalaryFunding::bankNeeds($month);

        // What the month still needs, per channel: pending net salaries.
        $need = [];
        foreach (array_keys(SalaryFunding::CHANNELS) as $c) {
            $run = SalaryFunding::openRun($month, $c);
            $pending = (float) DB::table('salaries')->whereBetween('salary_month', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])
                ->where('payment_status', 'pending')
                ->where(fn ($q) => $c === 'bank' ? $q->where('payment_type', 'Bank') : $q->where(fn ($w) => $w->where('payment_type', '!=', 'Bank')->orWhereNull('payment_type')))
                ->sum('net_salary');
            // No open payment for this channel: it can join another open payment of the month.
            $own = $run && (($run->channel ?? null) === $c || SalaryFunding::isFunded($run));
            $join = $own ? collect() : DB::table('payment_runs')->where('salary_month', $month->toDateString())->where('status', 'open')
                ->orderByDesc('number')->get()->filter(fn ($r) => SalaryFunding::isFunded($r))->map(fn ($r) => ['id' => $r->id, 'label' => PaymentRuns::label($r)])->values();
            $need[$c] = [
                'pending' => round($pending, 2),
                'left' => $own && SalaryFunding::isFunded($run, $c) ? SalaryFunding::left($run, $c) : 0.0,
                'run' => $own ? PaymentRuns::label($run) : null,
                'join' => $join,
                'carry' => round((float) DB::table('payment_runs')->where('channel', $c)->where('carried_out', '>', 0)->whereNull('carried_to_run_id')->sum('carried_out'), 2),
            ];
        }

        return view('salaries.funding_create', compact('channel', 'month', 'sources', 'need', 'wallets', 'bankNeeds'));
    }

    public function store(Request $request, SubmissionGuard $guard)
    {
        $this->allow();
        $data = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'channel' => ['required', Rule::in(array_keys(SalaryFunding::CHANNELS))],
            'payment_date' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:200'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.bank_id' => ['nullable', 'integer'],
            'wallet_id' => ['nullable', 'integer'],
            'join_run_id' => ['nullable', 'integer'],
            'lines.*.reference' => ['nullable', 'string', 'max:60'],
            'lines.*.amount' => ['nullable', 'numeric', 'min:0'],
        ], ['lines.required' => 'Add the bank(s) the money comes from.']);

        return $guard->once($request, 'salary_funding', function () use ($data) {
            $run = SalaryFunding::fund($data['month'] . '-01', $data['channel'], $data['lines'], $data['payment_date'], $data['notes'] ?? null,
                isset($data['wallet_id']) ? (int) $data['wallet_id'] : null, ! empty($data['join_run_id']) ? (int) $data['join_run_id'] : null);
            $total = array_sum(array_map(fn ($l) => (float) ($l['amount'] ?? 0), $data['lines']));

            return redirect()->route('salary-payments.index', ['month' => $data['month']])
                ->with('success', 'GH₵ ' . number_format($total, 2) . ($data['channel'] === 'momo' ? ' moved into the MoMo wallet and reserved' : ' reserved in the bank') . ' for ' . SalaryFunding::CHANNELS[$data['channel']] . ' salaries: '
                    . PaymentRuns::label($run) . ' now has GH₵ ' . number_format(SalaryFunding::left($run, $data['channel']), 2) . ' to approve against for ' . SalaryFunding::CHANNELS[$data['channel']] . '. The money leaves the account as salaries are approved.');
        });
    }
}

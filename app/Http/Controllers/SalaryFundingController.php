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
            $pending = (float) \App\Support\SalaryBalance::withPaid(DB::table('salaries'))->whereBetween('salaries.salary_month', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])
                ->where('salaries.payment_status', 'pending')
                ->where(fn ($q) => $c === 'bank' ? $q->where('salaries.payment_type', 'Bank') : $q->where(fn ($w) => $w->where('salaries.payment_type', '!=', 'Bank')->orWhereNull('salaries.payment_type')))
                ->sum(DB::raw(\App\Support\SalaryBalance::TO_PAY));   // less what clients paid with receipts
            // No open payment for this channel: it can join another open payment of the month.
            $own = $run && (($run->channel ?? null) === $c || SalaryFunding::isFunded($run));
            $join = $own ? collect() : DB::table('payment_runs')->where('salary_month', $month->toDateString())->where('status', 'open')
                ->orderByDesc('number')->get()->filter(fn ($r) => SalaryFunding::isFunded($r))->map(fn ($r) => ['id' => $r->id, 'label' => PaymentRuns::label($r)])->values();
            $need[$c] = [
                'pending' => round($pending, 2),
                'left' => $own && SalaryFunding::isFunded($run, $c) ? SalaryFunding::left($run, $c) : 0.0,
                'run' => $own ? PaymentRuns::label($run) : null,
                'join' => $join,
                'budget' => \App\Support\SalaryBudget::plan($month, $c),
                'carry' => round((float) DB::table('payment_runs')->where('channel', $c)->where('carried_out', '>', 0)->whereNull('carried_to_run_id')->sum('carried_out'), 2),
            ];
        }

        // Guards chosen before funding (Payroll > Salary budget), per staff bank.
        $budgetByBank = \App\Support\SalaryBudget::byBank($month);

        return view('salaries.funding_create', compact('channel', 'month', 'sources', 'need', 'wallets', 'bankNeeds', 'budgetByBank'));
    }

    public function store(Request $request, SubmissionGuard $guard)
    {
        $this->allow();
        $data = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'channel' => ['required', Rule::in(array_keys(SalaryFunding::CHANNELS))],
            'payment_date' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:200'],
            'lines' => ['nullable', 'array'],
            'lines.*.bank_id' => ['nullable', 'integer'],
            'lines.*.reference' => ['nullable', 'string', 'max:60'],
            'lines.*.amount' => ['nullable', 'numeric', 'min:0'],
            'wallet_id' => ['nullable', 'integer'],
            // MoMo: money already in the wallet, used as it is (no transfer).
            'wallet_amount' => ['nullable', 'numeric', 'min:0'],
            'join_run_id' => ['nullable', 'integer'],
            // Put the budgeted guards of this channel on the pay list once it is funded: the month whose budget was shown.
            'budget_to_list' => ['nullable', 'string', 'max:7'],
        ]);

        // Blank lines (no bank, no amount) are just unused rows on the form.
        $lines = array_values(array_filter($data['lines'] ?? [], fn ($l) => ! empty($l['bank_id']) || (float) ($l['amount'] ?? 0) > 0));
        $fromWallet = $data['channel'] === 'momo' ? round((float) ($data['wallet_amount'] ?? 0), 2) : 0.0;
        $walletId = isset($data['wallet_id']) ? (int) $data['wallet_id'] : null;
        if ($data['channel'] === 'momo') {
            $wallets = SalaryFunding::wallets();
            $walletId ??= $wallets->count() === 1 ? $wallets->first()->id : null;
            // The wallet itself is "money already in it"; on a bank line it is the same thing.
            foreach ($lines as $i => $l) {
                if ($walletId && (int) ($l['bank_id'] ?? 0) === $walletId) {
                    $fromWallet = round($fromWallet + (float) ($l['amount'] ?? 0), 2);
                    unset($lines[$i]);
                }
            }
            $lines = array_values($lines);
            if ($fromWallet > 0 && $walletId) {
                array_unshift($lines, ['bank_id' => $walletId, 'amount' => $fromWallet, 'reference' => null]);
            }
        }
        if (! $lines) {
            throw \Illuminate\Validation\ValidationException::withMessages(['lines' => $data['channel'] === 'momo'
                ? 'Enter how much to use from the money already in the wallet, or add a bank to move money from (or both).'
                : 'Add the bank(s) the salaries are paid from, with an amount.']);
        }

        return $guard->once($request, 'salary_funding', function () use ($data, $lines, $walletId, $fromWallet) {
            $run = SalaryFunding::fund($data['month'] . '-01', $data['channel'], $lines, $data['payment_date'], $data['notes'] ?? null,
                $walletId, ! empty($data['join_run_id']) ? (int) $data['join_run_id'] : null);
            $total = array_sum(array_map(fn ($l) => (float) ($l['amount'] ?? 0), $lines));
            $moved = round($total - $fromWallet, 2);
            $how = $data['channel'] === 'bank' ? ' reserved in the bank'
                : ' reserved in the MoMo wallet (' . implode(' + ', array_filter([
                    $fromWallet > 0 ? 'GH₵ ' . number_format($fromWallet, 2) . ' already in it' : null,
                    $moved > 0 ? 'GH₵ ' . number_format($moved, 2) . ' moved in from the bank' : null,
                ])) . ')';

            $listed = '';
            if (($data['budget_to_list'] ?? null) === $data['month'] && \App\Support\PayList::canSave(Auth::user())) {
                $b = \App\Support\SalaryBudget::toPayList($data['month'] . '-01', $data['channel']);
                $listed = $b['saved'] ? ' ' . $b['saved'] . ' guard(s) (GH₵ ' . number_format($b['amount'], 2) . ') moved from the budget to the pay list, to be confirmed and approved.' : '';
                if ($b['problems']) {
                    SalaryFunding::warn('Funded, but the budgeted guards were not put on the pay list: ' . implode(' ', $b['problems']) . ' They are still in the budget.');
                }
            }

            return redirect()->route('salary-payments.index', ['month' => $data['month']])
                ->with('success', 'GH₵ ' . number_format($total, 2) . $how . ' for ' . SalaryFunding::CHANNELS[$data['channel']] . ' salaries: '
                    . PaymentRuns::label($run) . ' now has GH₵ ' . number_format(SalaryFunding::left($run, $data['channel']), 2) . ' to approve against for ' . SalaryFunding::CHANNELS[$data['channel']] . '. The money leaves the account as salaries are approved.' . $listed);
        });
    }
}

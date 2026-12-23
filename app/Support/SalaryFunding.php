<?php

namespace App\Support;

use App\Models\AccountPayment;
use App\Models\Bank;
use App\Models\Expense;
use App\Models\ExpenseType;
use App\Models\Field;
use App\Models\Salary;
use App\Services\Banking\AccountBook;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Salary funding: money is set aside first, then each approval pays salaries out of it.
 *
 *  fund()    Accounts > Fund salaries RESERVES money for the month's Bank or MoMo payment.
 *            Bank: in the salary bank(s), where the money already is (nothing moves).
 *            MoMo: the money is first moved bank(s) -> wallet (a transfer under Money >
 *            Transfers), then reserved in the wallet. Never more than an account has free
 *            (its balance less what open payments have already reserved).
 *  settle()  approving salaries (pay list, top-ups, differences) takes exactly the approved
 *            amount out of the reserved account(s): one Accounts payment (category Salaries,
 *            with its Salaries expense) per account per approval. The bank balance always
 *            shows what is really there.
 *  unsettle() unapproving in an open payment puts the money back on the account.
 *  check()   before approving: the open payment of the channel, what is left, how far over.
 *            Approving with no funded payment, or beyond what is left, is blocked unless a
 *            Finance Manager gives a reason (override(), kept in payment_run_overrides).
 *  close()   what is still reserved is released: it never left the account, so nothing is
 *            returned or carried. A bank payment can be checked against the total the bank
 *            statement shows; a difference is flagged.
 *
 *  Balances never stop salaries: the system is in use while staff learn to keep bank and
 *  wallet balances up to date. Funding beyond what is free, or paying out more than an
 *  account shows, goes ahead with a warning (warn()), and the salary payments page lists the
 *  accounts to correct (balanceAlerts()) before the next salary payment.
 *
 *  Payments funded before reserving (money paid out at funding) keep the old rules: what is
 *  left is returned to the accounts, or carried to the next payment.
 *  One open payment per month and channel. Salaries paid by "Bank" are the bank channel;
 *  everything else (Cash = MoMo) is the momo channel.
 */
class SalaryFunding
{
    public const CHANNELS = ['bank' => 'Bank', 'momo' => 'MoMo'];

    public static function channelOf(Salary|string|null $salaryOrType): string
    {
        $type = $salaryOrType instanceof Salary ? $salaryOrType->payment_type : $salaryOrType;

        return strtolower(trim((string) $type)) === 'bank' ? 'bank' : 'momo';
    }

    /** The accounts a channel is funded from. */
    public static function sources(string $channel)
    {
        return Bank::operating()->get()->filter(fn (Bank $b) => $channel === 'momo' ? $b->isWallet() : (! $b->isCash() && ! $b->isWallet()))
            ->sortBy('name')->values();
    }

    // ------------------------------------------------------------------ amounts

    /**
     * The funding lines of a payment, optionally of one channel. A line's channel is the account
     * it is in: the MoMo wallet is MoMo, a bank account is Bank. Money carried in belongs to the
     * channel of the payment it came from.
     */
    private static function fundLines(int $id, ?string $channel)
    {
        $q = DB::table('payment_run_funds')->where('payment_run_funds.payment_run_id', $id);
        if ($channel === null) {
            return $q;
        }
        $kind = $channel === 'momo' ? "= 'momo'" : "<> 'momo'";

        return $q->leftJoin('banks as fb', 'fb.id', '=', 'payment_run_funds.bank_id')
            ->leftJoin('payment_runs as fr', 'fr.id', '=', 'payment_run_funds.from_run_id')
            ->where(fn ($w) => $w->where(fn ($x) => $x->whereNotNull('payment_run_funds.bank_id')->whereRaw("COALESCE(fb.kind,'bank') {$kind}"))
                ->orWhere(fn ($x) => $x->whereNull('payment_run_funds.bank_id')->where('fr.channel', $channel)));
    }

    /** Salary payment rows of a payment, optionally of one channel (the salary's payment type). */
    private static function paidRows(int $id, ?string $channel)
    {
        $q = DB::table('salary_payments')->where('salary_payments.payment_run_id', $id);
        if ($channel === null) {
            return $q;
        }
        $type = "COALESCE(ps.payment_type, pts.payment_type, '')";
        $q->leftJoin('salaries as ps', 'ps.id', '=', 'salary_payments.salary_id')
            ->leftJoin('salary_top_ups as pt', 'pt.id', '=', 'salary_payments.salary_top_up_id')
            ->leftJoin('salaries as pts', 'pts.id', '=', 'pt.salary_id');

        return $channel === 'bank' ? $q->whereRaw("LOWER(TRIM({$type})) = 'bank'") : $q->whereRaw("LOWER(TRIM({$type})) <> 'bank'");
    }

    /** Money in the payment (of one channel, or all): funds less returned, plus money carried in. */
    public static function funded(object|int $run, ?string $channel = null): float
    {
        $id = is_object($run) ? $run->id : $run;

        return round((float) self::fundLines($id, $channel)->sum(DB::raw('payment_run_funds.amount - payment_run_funds.returned')), 2);
    }

    /** Salaries, top-ups and differences recorded as paid in the payment (of one channel, or all). */
    public static function paid(object|int $run, ?string $channel = null): float
    {
        $id = is_object($run) ? $run->id : $run;

        return round((float) self::paidRows($id, $channel)->sum('salary_payments.amount'), 2);
    }

    public static function left(object|int $run, ?string $channel = null): float
    {
        return round(self::funded($run, $channel) - self::paid($run, $channel), 2);
    }

    public static function isFunded(?object $run, ?string $channel = null): bool
    {
        return $run && self::fundLines($run->id, $channel)->exists();
    }

    /** The channels a payment is funded for: ['bank'], ['momo'] or both. */
    public static function channelsOf(?object $run): array
    {
        if (! $run) {
            return [];
        }

        return array_values(array_filter(array_keys(self::CHANNELS), fn ($c) => self::isFunded($run, $c)));
    }

    /** "Bank", "MoMo" or "Bank + MoMo". */
    public static function channelLabel(?object $run): string
    {
        $cs = self::channelsOf($run) ?: (! empty($run?->channel) ? [$run->channel] : []);

        return implode(' + ', array_map(fn ($c) => self::CHANNELS[$c], $cs));
    }

    /** The open payment of a month and channel (a payment from before funding serves both). */
    public static function openRun($month, string $channel): ?object
    {
        return PaymentRuns::openRun($month, $channel);
    }

    /**
     * Before approving salaries of one month and channel for $amount.
     *
     * @return array{run: ?object, funded: bool, left: float, over: float, problem: ?string}
     */
    public static function check($month, string $channel, float $amount): array
    {
        $run = self::openRun($month, $channel);
        $m = PaymentRuns::month($month)->format('F Y');
        $label = self::CHANNELS[$channel];
        if (! $run || ! self::isFunded($run, $channel)) {
            return ['run' => $run, 'funded' => false, 'left' => 0.0, 'over' => round($amount, 2),
                'problem' => 'No funds for ' . $label . ' salaries of ' . $m . ': fund them in Accounts > Fund salaries first.'];
        }
        $left = self::left($run, $channel);
        $over = round($amount - $left, 2);

        return ['run' => $run, 'funded' => true, 'left' => $left, 'over' => max(0, $over),
            'problem' => $over > 0.004 ? 'These ' . $label . ' salaries (GH₵ ' . number_format($amount, 2) . ') are GH₵ ' . number_format($over, 2)
                . ' more than the GH₵ ' . number_format($left, 2) . ' left for ' . $label . ' in ' . PaymentRuns::label($run) . '. Untick some guards, or add funds.' : null];
    }

    /** A Finance Manager approved beyond the funds: keep who, how much and why. */
    public static function override($month, string $channel, float $amount, float $over, string $reason, array $salaryIds): void
    {
        DB::table('payment_run_overrides')->insert([
            'payment_run_id' => self::openRun($month, $channel)?->id,
            'salary_month' => PaymentRuns::month($month)->toDateString(),
            'channel' => $channel,
            'amount' => round($amount, 2),
            'over_by' => round($over, 2),
            'reason' => mb_substr(trim($reason), 0, 255),
            'salary_ids' => json_encode(array_values($salaryIds)),
            'user_id' => Auth::id(),
            'created_at' => now(),
        ]);
    }

    // ------------------------------------------------------------------ fund

    /** MoMo wallets salaries can be sent from. */
    public static function wallets()
    {
        return Bank::operating()->get()->filter(fn (Bank $b) => $b->isWallet())->sortBy('name')->values();
    }

    /** Bank accounts that can send money into a MoMo wallet. */
    public static function walletSources()
    {
        return Bank::operating()->get()->filter(fn (Bank $b) => ! $b->isCash() && ! $b->isWallet())->sortBy('name')->values();
    }

    /**
     * Fund a salary payment.
     *
     *  Bank  The salary money is already in the bank account(s) the staff are paid from (money
     *        gets there through Money > Transfers). Funding reserves it there: which bank(s) and
     *        how much this payment uses. No cheque, no cash, nothing moves yet.
     *  MoMo  The money is sent from one or more bank accounts into the MoMo wallet for this
     *        payment: each line is a real transfer bank -> wallet (listed under Money > Transfers),
     *        then reserved in the wallet. A line from the wallet itself reserves money already in it.
     *  Either way the money leaves the account only as salaries are approved (settle()).
     *
     *  It adds to the open payment of the channel. With none, $joinRunId adds it to another
     *  open payment of the month (which then pays Bank + MoMo); else a new payment starts.
     *
     * @param array<int, array{bank_id: int, amount: float, reference?: ?string}> $lines
     */
    public static function fund($month, string $channel, array $lines, ?string $date = null, ?string $notes = null, ?int $walletId = null, ?int $joinRunId = null): object
    {
        $month = PaymentRuns::month($month);
        if (! isset(self::CHANNELS[$channel])) {
            throw ValidationException::withMessages(['channel' => 'Choose Bank or MoMo salaries.']);
        }
        $lines = array_values(array_filter($lines, fn ($l) => ! empty($l['bank_id']) || (float) ($l['amount'] ?? 0) > 0));
        if (! $lines) {
            throw ValidationException::withMessages(['lines' => $channel === 'momo' ? 'Enter how much to use from the wallet, or add a bank to move money from.' : 'Add the bank(s) the salaries are paid from.']);
        }

        $wallet = null;
        if ($channel === 'momo') {
            $wallets = self::wallets()->keyBy('id');
            $wallet = $walletId ? $wallets->get($walletId) : ($wallets->count() === 1 ? $wallets->first() : null);
            if (! $wallet) {
                throw ValidationException::withMessages(['wallet_id' => $wallets->isEmpty()
                    ? 'No MoMo wallet is set up. Add one under Accounts > Bank & cash first.'
                    : 'Choose the MoMo wallet the salaries are sent from.']);
            }
            $allowed = self::walletSources()->keyBy('id')->put($wallet->id, $wallet);
        } else {
            $allowed = self::sources('bank')->keyBy('id');
        }

        $seen = [];
        foreach ($lines as $i => $l) {
            $bank = $allowed->get((int) ($l['bank_id'] ?? 0));
            if (! $bank) {
                throw ValidationException::withMessages(["lines.$i.bank_id" => $channel === 'momo'
                    ? 'Choose the bank the money is moved from into the wallet (for money already in the wallet, use the "Use from the wallet" box).'
                    : 'Choose the bank the salaries are paid from.']);
            }
            if (isset($seen[$bank->id])) {
                throw ValidationException::withMessages(["lines.$i.bank_id" => $bank->name . ' is on two lines: put the whole amount on one.']);
            }
            $seen[$bank->id] = true;
            if ((float) ($l['amount'] ?? 0) <= 0) {
                throw ValidationException::withMessages(["lines.$i.amount" => 'Enter the amount from ' . $bank->name . '.']);
            }
        }

        return DB::transaction(function () use ($month, $channel, $lines, $date, $notes, $allowed, $wallet, $joinRunId) {
            // Fresh, locked balances: the money has to be in the account and not reserved already.
            $banks = Bank::whereIn('id', $allowed->keys())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($lines as $i => $l) {
                $bank = $banks[(int) $l['bank_id']];
                $amount = round((float) $l['amount'], 2);
                $free = self::free($bank);
                if ($amount - $free > 0.004) {
                    // Not a stop: the balance in the system may simply not be up to date yet.
                    self::warn($bank->name . ' shows GH₵ ' . number_format($free, 2) . ' free in the system'
                        . (self::reserved($bank->id) > 0 ? ' (balance GH₵ ' . number_format((float) $bank->total, 2) . ', GH₵ ' . number_format(self::reserved($bank->id), 2) . ' already reserved)' : '')
                        . ' but GH₵ ' . number_format($amount, 2) . ' was reserved. Funding went ahead: please bring ' . $bank->name
                        . "'s balance up to date (Money › Transfers, or an adjustment) before the next salary payment.");
                }
            }

            $run = self::openRun($month, $channel);
            // A payment of this channel, or one that already pays both, takes it.
            if ($run && ($run->channel ?? null) !== $channel && ! self::isFunded($run)) {
                $run = null;   // an old payment from before funding: a new one starts (and closes it)
            }
            if (! $run && $joinRunId) {
                $run = DB::table('payment_runs')->where('id', $joinRunId)->where('status', 'open')
                    ->where('salary_month', $month->toDateString())->first();
                if (! $run) {
                    throw ValidationException::withMessages(['join_run_id' => 'That payment is no longer open. Choose again.']);
                }
            }
            if (! $run) {
                $run = PaymentRuns::start($month, $date, null, null, $notes, false, $channel);
            }
            $label = PaymentRuns::label($run);
            $book = app(AccountBook::class);
            $day = ($date ? Carbon::parse($date) : now())->toDateString();

            foreach ($lines as $l) {
                $source = $banks[(int) $l['bank_id']];
                $amount = round((float) $l['amount'], 2);
                $reference = trim((string) ($l['reference'] ?? '')) ?: null;
                $transferId = null;

                if ($channel === 'momo' && $source->id !== $wallet->id) {
                    // Bank -> wallet: recorded as a transfer like any other money movement.
                    $made = $book->transfer([
                        'to_bank_id' => $wallet->id,
                        'transfer_date' => $day,
                        'notes' => 'For MoMo salaries · ' . $label . ($notes ? ' · ' . $notes : ''),
                        'lines' => [['from_bank_id' => $source->id, 'method' => 'transfer', 'reference' => $reference, 'amount' => $amount]],
                    ]);
                    $transferId = $made->first()?->id;
                }

                // Reserved in the account that pays: the salary bank, or the wallet.
                DB::table('payment_run_funds')->insert([
                    'payment_run_id' => $run->id, 'kind' => 'fund', 'reserve' => true,
                    'bank_id' => ($channel === 'momo' ? $wallet : $source)->id,
                    'account_transfer_id' => $transferId, 'source_bank_id' => $source->id,
                    'method' => $channel === 'momo' ? 'momo' : 'bank', 'reference' => $reference, 'amount' => $amount, 'used' => 0,
                    'user_id' => Auth::id(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            // Money left in older (paid-out) payments of this channel and carried forward joins this one.
            foreach (DB::table('payment_runs')->where('channel', $channel)->where('carried_out', '>', 0)->whereNull('carried_to_run_id')->where('id', '!=', $run->id)->get() as $old) {
                DB::table('payment_run_funds')->insert([
                    'payment_run_id' => $run->id, 'kind' => 'carry', 'from_run_id' => $old->id,
                    'amount' => $old->carried_out, 'reference' => 'Carried from ' . PaymentRuns::label($old),
                    'user_id' => Auth::id(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('payment_runs')->where('id', $old->id)->update(['carried_to_run_id' => $run->id, 'updated_at' => now()]);
            }

            // Bank, MoMo, or both (null): what the payment is funded for now.
            $cs = self::channelsOf($run);
            DB::table('payment_runs')->where('id', $run->id)->update(['channel' => count($cs) === 1 ? $cs[0] : null, 'updated_at' => now()]);
            $run = DB::table('payment_runs')->find($run->id);

            // Salaries approved in this payment before it was funded are paid now.
            self::settle($run);

            return DB::table('payment_runs')->find($run->id);
        });
    }

    // ------------------------------------------------------------------ balance warnings

    /** A balance that does not add up: shown after the action, never stops it. */
    public static function warn(string $message): void
    {
        if (! app()->bound('session')) {
            return;
        }
        $now = (string) session()->get('warning', '');
        if (! str_contains($now, $message)) {
            session()->flash('warning', trim($now . ' ' . $message));
        }
    }

    /**
     * Accounts used for salaries whose balance in the system does not cover what they are
     * doing: below zero, or less than what open salary payments have reserved in them.
     *
     * @return array<int, array{bank: string, kind: string, balance: float, reserved: float, short: float}>
     */
    public static function balanceAlerts(): array
    {
        $ids = DB::table('payment_run_funds')->join('payment_runs', 'payment_runs.id', '=', 'payment_run_funds.payment_run_id')
            ->where('payment_run_funds.reserve', true)
            ->where(fn ($q) => $q->where('payment_runs.status', 'open')->orWhere('payment_runs.updated_at', '>=', now()->subDays(45)))
            ->whereNotNull('payment_run_funds.bank_id')->distinct()->pluck('payment_run_funds.bank_id');
        $out = [];
        foreach (Bank::whereIn('id', $ids)->orderBy('name')->get() as $b) {
            $reserved = self::reserved($b->id);
            $balance = round((float) $b->total, 2);
            $short = round(max(-$balance, $reserved - $balance, 0), 2);
            if ($short > 0.004) {
                $out[] = ['bank' => $b->name, 'kind' => $b->isWallet() ? 'wallet' : 'bank', 'balance' => $balance, 'reserved' => $reserved, 'short' => $short];
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ reserve / settle

    /** What open salary payments still hold reserved in an account. */
    public static function reserved(int $bankId, ?int $exceptRun = null): float
    {
        return round((float) DB::table('payment_run_funds')->join('payment_runs', 'payment_runs.id', '=', 'payment_run_funds.payment_run_id')
            ->where('payment_run_funds.bank_id', $bankId)->where('payment_run_funds.reserve', true)->where('payment_runs.status', 'open')
            ->when($exceptRun, fn ($q) => $q->where('payment_runs.id', '!=', $exceptRun))
            ->sum(DB::raw('CASE WHEN payment_run_funds.amount - payment_run_funds.used - payment_run_funds.returned > 0 THEN payment_run_funds.amount - payment_run_funds.used - payment_run_funds.returned ELSE 0 END')), 2);
    }

    /** Balance an account has free for salaries: what it holds less what is reserved. */
    public static function free(Bank $bank): float
    {
        return round((float) $bank->total - self::reserved($bank->id), 2);
    }

    public static function isReserve(object|int|null $run): bool
    {
        $id = is_object($run) ? $run->id : $run;

        return $id && DB::table('payment_run_funds')->where('payment_run_id', $id)->where('reserve', true)->exists();
    }

    /** Settle every open payment of a month that has approvals not yet paid out. */
    public static function settleMonth($month): void
    {
        foreach (DB::table('payment_runs')->where('salary_month', PaymentRuns::month($month)->toDateString())->where('status', 'open')->get() as $run) {
            self::settle($run);
        }
    }

    /**
     * Pay out what was approved in a reserving payment and not paid out yet: each payment row
     * goes to the first funding line with enough left (else the one with most left - an
     * approval a Finance Manager pushed beyond the funds), then one Accounts payment per line.
     *
     * @return float the amount paid out now
     */
    public static function settle(object $run): float
    {
        if (! self::isReserve($run)) {
            return 0.0;
        }
        $rows = DB::table('salary_payments')->where('salary_payments.payment_run_id', $run->id)->whereNull('salary_payments.account_payment_id')
            ->where('salary_payments.amount', '>', 0)
            ->leftJoin('salaries as ps', 'ps.id', '=', 'salary_payments.salary_id')
            ->leftJoin('salary_top_ups as pt', 'pt.id', '=', 'salary_payments.salary_top_up_id')
            ->leftJoin('salaries as pts', 'pts.id', '=', 'pt.salary_id')
            ->orderBy('salary_payments.id')
            ->get(['salary_payments.*', DB::raw('COALESCE(ps.payment_type, pts.payment_type) as pay_type'), DB::raw('COALESCE(ps.bank_id, pts.bank_id) as staff_bank_id')]);
        if ($rows->isEmpty()) {
            return 0.0;
        }
        $lines = DB::table('payment_run_funds')->leftJoin('banks', 'banks.id', '=', 'payment_run_funds.bank_id')
            ->where('payment_run_funds.payment_run_id', $run->id)->where('payment_run_funds.reserve', true)->orderBy('payment_run_funds.id')
            ->get(['payment_run_funds.*', 'banks.kind as bank_kind'])->keyBy('id');
        $left = $lines->map(fn ($l) => round((float) $l->amount - (float) $l->used - (float) $l->returned, 2))->all();
        $byLine = [];
        foreach ($rows as $r) {
            $amount = round((float) $r->amount, 2);
            // MoMo salaries from the wallet, Bank salaries from a bank line - the staff's own bank first.
            $channel = self::channelOf($r->pay_type);
            $mine = $lines->filter(fn ($l) => ($l->bank_kind === 'momo') === ($channel === 'momo'))->keys();
            if ($mine->isEmpty()) {
                $mine = $lines->keys();   // a payment funded only for the other channel: still paid, from what it has
            }
            $fits = fn ($id) => $left[$id] - $amount > -0.004;
            $pick = $mine->first(fn ($id) => $r->staff_bank_id && (int) $lines[$id]->bank_id === (int) $r->staff_bank_id && $fits($id))
                ?? $mine->first($fits)
                ?? $mine->sortByDesc(fn ($id) => $left[$id])->first();
            $left[$pick] = round($left[$pick] - $amount, 2);
            $byLine[$pick][] = $r;
        }

        return DB::transaction(function () use ($run, $lines, $byLine) {
            $book = app(AccountBook::class);
            $type = ExpenseType::named('Salaries');
            $fieldId = Auth::user()?->field_id ?: Field::min('id');
            $label = PaymentRuns::label($run);
            $month = PaymentRuns::month($run->salary_month);
            $total = 0.0;
            foreach ($byLine as $lineId => $rows) {
                $line = $lines[$lineId];
                $bank = Bank::findOrFail($line->bank_id);
                $amount = round(collect($rows)->sum('amount'), 2);
                $n = count($rows);
                $expense = Expense::create([
                    'description' => 'Salaries ' . $label . ' · ' . $n . ' approved (from ' . $bank->name . ')',
                    'amount' => $amount,
                    'expense_date' => now()->toDateString(),
                    'field_id' => $fieldId,
                    'expense_type_id' => $type->id,
                    'user_1' => Auth::id(), 'status_1' => 'approved', 'date_1' => now(),
                    'user_2' => Auth::id(), 'status_2' => 'approved', 'date_2' => now(),
                    'user_3' => Auth::id(), 'status_3' => 'approved',
                    'date_3' => now(), 'source_type' => 'salary', 'source_id' => $run->id,
                ]);
                $payment = $book->pay([
                    'bank_id' => $bank->id,
                    'payee' => ($bank->isWallet() ? 'MoMo' : 'Bank') . ' salaries ' . $month->format('F Y'),
                    'method' => $bank->isWallet() ? 'momo' : 'transfer',
                    'reference' => $line->reference,
                    'payment_date' => now()->toDateString(),
                    'category' => 'salaries',
                    'description' => $label . ' · ' . $n . ' approved',
                    'expense_ids' => [$expense->id],
                    // Approved salaries are paid even if the balance in the system is behind.
                    'allow_short' => true,
                ]);
                AccountPayment::whereKey($payment->id)->update(['category' => 'salaries']);
                $now = round((float) $bank->fresh()->total, 2);
                if ($now < -0.004) {
                    self::warn('Approved, and GH₵ ' . number_format($amount, 2) . ' paid out of ' . $bank->name . ', which now shows GH₵ ' . number_format($now, 2)
                        . ' in the system. Please bring its balance up to date (Money › Transfers, or an adjustment) before the next salary payment.');
                }
                DB::table('salary_payments')->whereIn('id', collect($rows)->pluck('id'))->update(['payment_run_fund_id' => $lineId, 'account_payment_id' => $payment->id]);
                DB::table('payment_run_funds')->where('id', $lineId)->update(['used' => DB::raw('used + ' . $amount), 'updated_at' => now()]);
                $total += $amount;
            }

            return round($total, 2);
        });
    }

    /**
     * Payment rows about to be taken out (unapproved in an open payment): the money they took
     * goes back on the account, the expense shrinks, the reservation is free again.
     */
    public static function unsettle($rows, string $why = 'Salary unapproved'): void
    {
        $paid = collect($rows)->filter(fn ($r) => ! empty($r->account_payment_id) && (float) $r->amount > 0);
        foreach ($paid->groupBy(fn ($r) => $r->account_payment_id . '|' . $r->payment_run_fund_id) as $group) {
            $first = $group->first();
            $amount = round($group->sum('amount'), 2);
            $line = DB::table('payment_run_funds')->find($first->payment_run_fund_id);
            $payment = AccountPayment::findOrFail($first->account_payment_id);
            app(AccountBook::class)->refundPart($payment, Bank::findOrFail($line?->bank_id ?? $payment->bank_id), $amount, $why);
            if ($payment->expenses()->exists()) {
                $payment->expenses()->first()->decrement('amount', $amount);
            }
            if ($line) {
                DB::table('payment_run_funds')->where('id', $line->id)->update(['used' => DB::raw('used - ' . $amount), 'updated_at' => now()]);
            }
        }
    }

    /**
     * Salary payments just taken out of CLOSED payments (after unsettle()): a closed payment
     * holds no money, so what came free is not kept in it.
     *  Reserving payment   the money is back on the account already: the line is released, as at close.
     *  Paid out at funding the money is returned to the account(s) now, as close() does with "return".
     */
    public static function releaseClosed($rows, string $why): void
    {
        foreach (collect($rows)->groupBy('payment_run_id') as $runId => $mine) {
            $run = DB::table('payment_runs')->find($runId);
            if (! $run || $run->status !== 'closed') {
                continue;
            }
            $lines = DB::table('payment_run_funds')->where('payment_run_id', $runId)->orderByDesc('id')->lockForUpdate()->get();
            $released = 0.0;
            if (self::isReserve($run)) {
                foreach ($lines->where('reserve', true) as $f) {
                    $free = round((float) $f->amount - (float) $f->used - (float) $f->returned, 2);
                    if ($free > 0.004) {
                        DB::table('payment_run_funds')->where('id', $f->id)->update(['returned' => round((float) $f->returned + $free, 2), 'updated_at' => now()]);
                        $released += $free;
                    }
                }
            } elseif ($lines->isNotEmpty()) {
                $remaining = round($mine->sum('amount'), 2);
                foreach ($lines->where('kind', 'fund') as $f) {
                    $part = round(min($remaining, (float) $f->amount - (float) $f->returned), 2);
                    if ($part <= 0) {
                        continue;
                    }
                    if ($f->account_payment_id) {
                        app(AccountBook::class)->refundPart(AccountPayment::findOrFail($f->account_payment_id), Bank::findOrFail($f->bank_id), $part, $why);
                    } else {
                        app(AccountBook::class)->adjust(Bank::findOrFail($f->bank_id), $part, $why);
                    }
                    DB::table('payment_run_funds')->where('id', $f->id)->update(['returned' => round((float) $f->returned + $part, 2), 'updated_at' => now()]);
                    if ($f->expense_id) {
                        Expense::whereKey($f->expense_id)->decrement('amount', $part);
                    }
                    $released += $part;
                    $remaining = round($remaining - $part, 2);
                }
                if ($remaining > 0.004) {
                    // Came from money carried in from an older payment: no account to return it to.
                    throw ValidationException::withMessages(['salary' => 'GH₵ ' . number_format($remaining, 2) . ' of it came from money carried into '
                        . PaymentRuns::label($run) . ', so it cannot be put back on an account automatically.']);
                }
            }
            DB::table('payment_runs')->where('id', $runId)->update(['returned' => round((float) ($run->returned ?? 0) + $released, 2), 'updated_at' => now()]);
        }
    }

    /**
     * What the bank channel needs, per staff bank: pending net salaries of the month for staff
     * paid into each bank, next to that bank account's balance and what is free of it.
     */
    public static function bankNeeds($month): \Illuminate\Support\Collection
    {
        $m = PaymentRuns::month($month);
        $pending = SalaryBalance::withPaid(DB::table('salaries'))->whereBetween('salaries.salary_month', [$m->toDateString(), $m->copy()->endOfMonth()->toDateString()])
            ->where('salaries.payment_status', 'pending')->where('salaries.payment_type', 'Bank')
            ->selectRaw('salaries.bank_id, COUNT(*) as staff, COALESCE(SUM(' . SalaryBalance::TO_PAY . '),0) as net')->groupBy('salaries.bank_id')->get()->keyBy('bank_id');

        return self::sources('bank')->map(fn (Bank $b) => (object) [
            'id' => $b->id, 'name' => $b->name, 'balance' => round((float) $b->total, 2),
            'reserved' => self::reserved($b->id), 'free' => self::free($b),
            'staff' => (int) ($pending[$b->id]->staff ?? 0), 'pending' => round((float) ($pending[$b->id]->net ?? 0), 2),
        ])->sortByDesc('pending')->values();
    }

    // ------------------------------------------------------------------ close

    /**
     * Close a payment. What is left is returned to the accounts it came from (latest line
     * first; the expenses shrink to what was paid) or carried to the next payment.
     *
     * @return array{left: float, choice: ?string}
     */
    public static function close(object $run, ?string $choice, ?string $reason = null, ?float $bankReported = null, ?string $bankNote = null): array
    {
        if (self::isReserve($run)) {
            return self::closeReserve($run, $bankReported, $bankNote);
        }
        $left = self::isFunded($run) ? self::left($run) : 0.0;
        if ($left > 0.004 && ! in_array($choice, ['return', 'carry'], true)) {
            throw ValidationException::withMessages(['close_choice' => 'GH₵ ' . number_format($left, 2) . ' is left: return it to the accounts, or carry it to the next payment.']);
        }

        DB::transaction(function () use ($run, $left, $choice, $reason) {
            if ($left > 0.004 && $choice === 'return') {
                $book = app(AccountBook::class);
                $remaining = $left;
                foreach (DB::table('payment_run_funds')->where('payment_run_id', $run->id)->where('kind', 'fund')->orderByDesc('id')->get() as $f) {
                    $part = round(min($remaining, (float) $f->amount - (float) $f->returned), 2);
                    if ($part <= 0) {
                        continue;
                    }
                    $book->refundPart(AccountPayment::findOrFail($f->account_payment_id), Bank::findOrFail($f->bank_id), $part,
                        trim('Salaries not paid out, ' . PaymentRuns::label($run) . ' closed' . ($reason ? ': ' . $reason : '')));
                    DB::table('payment_run_funds')->where('id', $f->id)->update(['returned' => round((float) $f->returned + $part, 2), 'updated_at' => now()]);
                    if ($f->expense_id) {
                        Expense::whereKey($f->expense_id)->decrement('amount', $part);
                    }
                    $remaining = round($remaining - $part, 2);
                    if ($remaining <= 0) {
                        break;
                    }
                }
                if ($remaining > 0.004) {
                    // Only money carried in is left: it goes on to the next payment.
                    DB::table('payment_runs')->where('id', $run->id)->update(['carried_out' => $remaining]);
                }
                DB::table('payment_runs')->where('id', $run->id)->update(['returned' => round($left - max(0, $remaining), 2)]);
            } elseif ($left > 0.004 && $choice === 'carry') {
                DB::table('payment_runs')->where('id', $run->id)->update(['carried_out' => $left]);
            }
            DB::table('payment_runs')->where('id', $run->id)->update(['close_choice' => $left > 0.004 ? $choice : null, 'updated_at' => now()]);
            PaymentRuns::close($run->id);
        });

        return ['left' => $left, 'choice' => $left > 0.004 ? $choice : null];
    }

    /**
     * Close a reserving payment: approvals not paid out yet are settled, what is still reserved
     * is released (it never left the account). A bank payment can be checked against the bank
     * statement total; a difference is kept and flagged, never a stop.
     *
     * @return array{left: float, choice: ?string, released: float, difference: ?float}
     */
    private static function closeReserve(object $run, ?float $bankReported, ?string $bankNote): array
    {
        return DB::transaction(function () use ($run, $bankReported, $bankNote) {
            self::settle($run);
            $paid = self::paid($run);
            $difference = $bankReported === null ? null : round($bankReported - $paid, 2);
            if ($difference !== null && abs($difference) > 0.004) {
                self::warn('The bank statement shows GH₵ ' . number_format($bankReported, 2) . ' but GH₵ ' . number_format($paid, 2)
                    . ' was approved (difference GH₵ ' . number_format($difference, 2) . ').' . (trim((string) $bankNote) === '' ? ' Add a note on the payment (Edit) saying why.' : ''));
            }
            $released = 0.0;
            foreach (DB::table('payment_run_funds')->where('payment_run_id', $run->id)->where('reserve', true)->get() as $f) {
                $free = round((float) $f->amount - (float) $f->used - (float) $f->returned, 2);
                if ($free > 0.004) {
                    DB::table('payment_run_funds')->where('id', $f->id)->update(['returned' => round((float) $f->returned + $free, 2), 'updated_at' => now()]);
                    $released += $free;
                }
            }
            DB::table('payment_runs')->where('id', $run->id)->update([
                'close_choice' => $released > 0.004 ? 'release' : null, 'returned' => round($released, 2),
                'bank_reported' => $bankReported, 'bank_note' => $bankNote !== null ? mb_substr(trim($bankNote), 0, 255) : null, 'updated_at' => now(),
            ]);
            PaymentRuns::close($run->id);

            return ['left' => round($released, 2), 'choice' => $released > 0.004 ? 'release' : null, 'released' => round($released, 2), 'difference' => $difference];
        });
    }

    /**
     * Everything a payment card shows, worked out once: the money released into the payment,
     * paid out, left (or released back at close), and per channel the funding sources that
     * make up that money.
     */
    public static function card(object $run): array
    {
        $lines = self::isFunded($run) ? self::lines($run) : collect();
        $open = $run->status === 'open';
        $reserve = self::isReserve($run);
        $channelOfLine = function ($l) use ($run) {
            if ($l->kind === 'carry') {
                return DB::table('payment_runs')->where('id', $l->from_run_id)->value('channel') ?: ($run->channel ?: 'bank');
            }

            return ($l->bank_kind ?? null) === 'momo' ? 'momo' : 'bank';
        };
        $staffPaid = fn (?string $c) => (int) self::paidRows($run->id, $c)->selectRaw('COUNT(DISTINCT COALESCE(salary_payments.salary_id, -salary_payments.salary_top_up_id)) as n')->value('n');

        $sources = $lines->map(function ($l) use ($channelOfLine) {
            $ch = $channelOfLine($l);
            [$name, $how] = match (true) {
                $l->kind === 'carry' => [$l->reference ?: 'Carried in', 'carried from an earlier payment'],
                $ch === 'momo' && ! empty($l->source_name) && $l->source_name !== $l->bank_name => [$l->source_name . ' → ' . $l->bank_name, 'moved into the wallet'],
                $ch === 'momo' => [$l->bank_name, 'already in the wallet'],
                ! empty($l->reserve) => [$l->bank_name, 'reserved in the bank'],
                default => [$l->bank_name, 'paid out at funding (' . $l->method . ')'],
            };

            return (object) [
                'channel' => $ch, 'name' => $name, 'how' => $how,
                'reference' => $l->kind !== 'carry' ? $l->reference : null,
                'amount' => round((float) $l->amount, 2),
                'used' => ! empty($l->reserve) ? round((float) $l->used, 2) : null,
                'back' => round((float) $l->returned, 2),
                'left' => ! empty($l->reserve) ? round((float) $l->amount - (float) $l->used - (float) $l->returned, 2) : null,
                'transfer_id' => $l->account_transfer_id ?? null,
                'payment_id' => $l->account_payment_id ?? null,
                'reserve' => ! empty($l->reserve),
            ];
        });

        $channels = [];
        $used = self::channelsOf($run) ?: (! empty($run->channel) ? [$run->channel] : []);
        foreach (array_keys(self::CHANNELS) as $c) {
            $paid = self::paid($run, $c);
            if (! in_array($c, $used, true) && $paid < 0.005) {
                continue;
            }
            $mine = $sources->where('channel', $c);
            $released = round($mine->sum('amount'), 2);
            $back = round($mine->sum('back'), 2);
            $channels[$c] = [
                'label' => self::CHANNELS[$c],
                'released' => $released, 'paid' => $paid, 'staff' => $staffPaid($c),
                'left' => $open ? round($released - $back - $paid, 2) : 0.0,
                'back' => $back,
                'sources' => $mine->values(),
            ];
        }

        $released = round($sources->sum('amount'), 2);
        $paid = self::paid($run);
        $back = round($sources->sum('back'), 2);
        // Taken out after closing: the bank statement still has them, so they do not count as a difference.
        $unapproved = SalaryUnapproval::history((int) $run->id);
        // A replacement put the system right with the bank (the statement had the other guard).
        $afterClose = $unapproved->where('after_close', true)->whereNull('replaced_by');
        $bankPaid = self::paid($run, 'bank') + (float) $afterClose->where('channel', 'bank')->sum('amount');

        return [
            'open' => $open, 'reserve' => $reserve, 'funded' => $lines->isNotEmpty(),
            'released' => $released, 'paid' => $paid, 'staff' => $staffPaid(null),
            'left' => $open ? round($released - $back - $paid, 2) : 0.0,
            'back' => $back,
            'carried_out' => round((float) ($run->carried_out ?? 0), 2),
            'pct' => $released > 0 ? min(100, round($paid / $released * 100)) : 0,
            'channels' => $channels,
            'bank_reported' => $run->bank_reported !== null ? round((float) $run->bank_reported, 2) : null,
            'bank_diff' => $run->bank_reported !== null ? round((float) $run->bank_reported - $bankPaid, 2) : null,
            'unapproved' => $unapproved, 'unapproved_after_close' => round((float) $afterClose->sum('amount'), 2),
        ];
    }

    /** Funding lines of a payment, for the salary-payments cards. */
    public static function lines(object $run)
    {
        $hasSource = \Illuminate\Support\Facades\Schema::hasColumn('payment_run_funds', 'source_bank_id');

        return DB::table('payment_run_funds')->leftJoin('banks', 'banks.id', '=', 'payment_run_funds.bank_id')
            ->when($hasSource, fn ($q) => $q->leftJoin('banks as src', 'src.id', '=', 'payment_run_funds.source_bank_id'))
            ->where('payment_run_id', $run->id)->orderBy('payment_run_funds.id')
            ->get(array_merge(['payment_run_funds.*', 'banks.name as bank_name', 'banks.kind as bank_kind'], $hasSource ? ['src.name as source_name'] : []));
    }
}

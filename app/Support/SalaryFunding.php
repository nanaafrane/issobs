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
 * Salary funding: money is paid out of Accounts first, then salaries are approved against it.
 *
 *  fund()   Accounts > Fund salaries: one or more lines (account, cheque / transfer / MoMo,
 *           reference, amount). Each line is an Accounts payment (category Salaries) with its
 *           own Salaries expense. Together they open - or add to - the salary payment of that
 *           month and channel. Bank salaries are paid from bank accounts (cheque / transfer);
 *           MoMo salaries from the company MoMo wallet (fund the wallet first with a transfer).
 *  check()  before approving: the open payment of the channel, what is left, how far over.
 *           Approving with no funded payment, or beyond what is left, is blocked unless a
 *           Finance Manager gives a reason (override(), kept in payment_run_overrides).
 *  close()  what is left goes back to the accounts it came from (the expenses shrink to what
 *           was paid) or is carried to the next payment of the channel.
 *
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

    /** Money in the payment: funds paid out less returned, plus money carried in. */
    public static function funded(object|int $run): float
    {
        $id = is_object($run) ? $run->id : $run;

        return round((float) DB::table('payment_run_funds')->where('payment_run_id', $id)->sum(DB::raw('amount - returned')), 2);
    }

    /** Salaries, top-ups and differences recorded as paid in the payment. */
    public static function paid(object|int $run): float
    {
        $id = is_object($run) ? $run->id : $run;

        return round((float) DB::table('salary_payments')->where('payment_run_id', $id)->sum('amount'), 2);
    }

    public static function left(object|int $run): float
    {
        return round(self::funded($run) - self::paid($run), 2);
    }

    public static function isFunded(?object $run): bool
    {
        return $run && DB::table('payment_run_funds')->where('payment_run_id', $run->id)->exists();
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
        if (! $run || ! self::isFunded($run)) {
            return ['run' => $run, 'funded' => false, 'left' => 0.0, 'over' => round($amount, 2),
                'problem' => 'No funds for ' . $label . ' salaries of ' . $m . ': fund them in Accounts > Fund salaries first.'];
        }
        $left = self::left($run);
        $over = round($amount - $left, 2);

        return ['run' => $run, 'funded' => true, 'left' => $left, 'over' => max(0, $over),
            'problem' => $over > 0.004 ? 'These ' . $label . ' salaries (GH₵ ' . number_format($amount, 2) . ') are GH₵ ' . number_format($over, 2)
                . ' more than the GH₵ ' . number_format($left, 2) . ' left in ' . PaymentRuns::label($run) . '. Untick some guards, or add funds.' : null];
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

    /**
     * Pay salary money out of Accounts and open (or add to) the salary payment.
     *
     * @param array<int, array{bank_id: int, method: string, reference: ?string, amount: float}> $lines
     */
    public static function fund($month, string $channel, array $lines, ?string $date = null, ?string $notes = null): object
    {
        $month = PaymentRuns::month($month);
        if (! isset(self::CHANNELS[$channel])) {
            throw ValidationException::withMessages(['channel' => 'Choose Bank or MoMo salaries.']);
        }
        $lines = array_values(array_filter($lines, fn ($l) => ! empty($l['bank_id']) || (float) ($l['amount'] ?? 0) > 0));
        if (! $lines) {
            throw ValidationException::withMessages(['lines' => 'Add the account(s) the money is paid from.']);
        }
        $allowed = self::sources($channel)->keyBy('id');
        foreach ($lines as $i => $l) {
            $bank = $allowed->get((int) ($l['bank_id'] ?? 0));
            if (! $bank) {
                throw ValidationException::withMessages(["lines.$i.bank_id" => $channel === 'momo'
                    ? 'MoMo salaries are paid from the company MoMo wallet. Fund the wallet first (Accounts > Move money), then pay from it here.'
                    : 'Bank salaries are paid from a bank account (by cheque or transfer).']);
            }
            $method = $channel === 'momo' ? 'momo' : (string) ($l['method'] ?? '');
            if ($channel === 'bank' && ! in_array($method, ['cheque', 'transfer'], true)) {
                throw ValidationException::withMessages(["lines.$i.method" => 'From a bank account, pay by cheque or transfer.']);
            }
            if ((float) ($l['amount'] ?? 0) <= 0) {
                throw ValidationException::withMessages(["lines.$i.amount" => 'Enter the amount from ' . $bank->name . '.']);
            }
        }

        return DB::transaction(function () use ($month, $channel, $lines, $date, $notes, $allowed) {
            $run = self::openRun($month, $channel);
            if (! $run || ($run->channel ?? null) !== $channel) {
                $run = PaymentRuns::start($month, $date, null, null, $notes, false, $channel);
            }
            $label = PaymentRuns::label($run);
            $type = ExpenseType::firstOrCreate(['name' => 'Salaries', 'scope' => 'corporate'], ['created_by' => Auth::id()]);
            $fieldId = Auth::user()?->field_id ?: Field::min('id');
            $book = app(AccountBook::class);

            foreach ($lines as $l) {
                $bank = $allowed->get((int) $l['bank_id']);
                $amount = round((float) $l['amount'], 2);
                $method = $channel === 'momo' ? 'momo' : $l['method'];
                $expense = Expense::create([
                    'description' => 'Salaries ' . $label . ' (from ' . $bank->name . ')',
                    'amount' => $amount,
                    'expense_date' => ($date ? Carbon::parse($date) : now())->toDateString(),
                    'field_id' => $fieldId,
                    'expense_type_id' => $type->id,
                    'user_1' => Auth::id(), 'status_1' => 'approved', 'date_1' => now(),
                    'user_2' => Auth::id(), 'status_2' => 'approved', 'date_2' => now(),
                    'user_3' => Auth::id(), 'status_3' => 'approved',
                ]);
                $payment = $book->pay([
                    'bank_id' => $bank->id,
                    'payee' => self::CHANNELS[$channel] . ' salaries ' . $month->format('F Y'),
                    'method' => $method,
                    'reference' => $l['reference'] ?? null,
                    'payment_date' => $date,
                    'category' => 'salaries',
                    'description' => $label . ($notes ? ' · ' . $notes : ''),
                    'expense_ids' => [$expense->id],
                ]);
                // pay() files expense payments as "Approved expenses": these are salaries.
                AccountPayment::whereKey($payment->id)->update(['category' => 'salaries']);
                DB::table('payment_run_funds')->insert([
                    'payment_run_id' => $run->id, 'kind' => 'fund', 'bank_id' => $bank->id,
                    'account_payment_id' => $payment->id, 'expense_id' => $expense->id,
                    'method' => $method, 'reference' => $l['reference'] ?? null, 'amount' => $amount,
                    'user_id' => Auth::id(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            // Money left in earlier payments of this channel and carried forward joins this one.
            foreach (DB::table('payment_runs')->where('channel', $channel)->where('carried_out', '>', 0)->whereNull('carried_to_run_id')->where('id', '!=', $run->id)->get() as $old) {
                DB::table('payment_run_funds')->insert([
                    'payment_run_id' => $run->id, 'kind' => 'carry', 'from_run_id' => $old->id,
                    'amount' => $old->carried_out, 'reference' => 'Carried from ' . PaymentRuns::label($old),
                    'user_id' => Auth::id(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('payment_runs')->where('id', $old->id)->update(['carried_to_run_id' => $run->id, 'updated_at' => now()]);
            }

            return DB::table('payment_runs')->find($run->id);
        });
    }

    // ------------------------------------------------------------------ close

    /**
     * Close a payment. What is left is returned to the accounts it came from (latest line
     * first; the expenses shrink to what was paid) or carried to the next payment.
     *
     * @return array{left: float, choice: ?string}
     */
    public static function close(object $run, ?string $choice, ?string $reason = null): array
    {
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

    /** Funding lines of a payment, for the salary-payments cards. */
    public static function lines(object $run)
    {
        return DB::table('payment_run_funds')->leftJoin('banks', 'banks.id', '=', 'payment_run_funds.bank_id')
            ->where('payment_run_id', $run->id)->orderBy('payment_run_funds.id')
            ->get(['payment_run_funds.*', 'banks.name as bank_name']);
    }
}

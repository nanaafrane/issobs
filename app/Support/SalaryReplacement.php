<?php

namespace App\Support;

use App\Models\Salary;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A guard ticked by mistake on a pay list, found after the payment was CLOSED (the payment
 * portal paid someone else): the Finance Manager takes him out of that payment and records
 * the guard who was really paid in it instead, with a note.
 *
 *  - Out: the guard goes back to pending (his unapproval is kept, saying who replaced him).
 *  - In:  the guard is approved and paid in that closed payment, from its funds.
 *  - Money: the first guard's amount goes back on the account, the second's is paid out of
 *    it, so the account moves only by the difference. The payment stays closed; if the second
 *    guard is paid less, the difference is released, if more it comes out of what was
 *    released at close (it is still in the account).
 *  - Same payment channel (Bank or MoMo) and the same payroll month.
 */
class SalaryReplacement
{
    public static function allowed(?User $user): bool
    {
        return SalaryUnapproval::allowed($user);
    }

    /** Why this payment cannot have a guard replaced, or null. */
    public static function runProblem(object $run): ?string
    {
        return match (true) {
            $run->status !== 'closed' => PaymentRuns::label($run) . ' is still open: take the guard off its pay list (Remove from list) and tick the right one instead.',
            ! SalaryFunding::isReserve($run) => PaymentRuns::label($run) . ' was funded before salaries were reserved, so a guard cannot be replaced in it here.',
            default => null,
        };
    }

    /** Guards approved (paid) in this payment and nowhere else: who can be taken out. */
    public static function outCandidates(object $run): Collection
    {
        $here = DB::table('salary_payments')->where('payment_run_id', $run->id)->whereNotNull('salary_id')
            ->selectRaw('salary_id, SUM(amount) as paid')->groupBy('salary_id')->pluck('paid', 'salary_id');
        $elsewhere = DB::table('salary_payments')->whereIn('salary_id', $here->keys()->all() ?: [0])
            ->where('payment_run_id', '!=', $run->id)->pluck('salary_id')->unique()->all();

        return Salary::with(['employee', 'field', 'bank'])->whereIn('id', $here->keys()->diff($elsewhere)->all() ?: [0])
            ->where('payment_status', 'approved')->get()
            ->each(fn ($s) => $s->paid = round((float) $here[$s->id], 2))
            ->sortBy(fn ($s) => [$s->field?->name, $s->employee?->name])->values();
    }

    /** Pending guards of the payment's month the company never paid: who can be put in. */
    public static function inCandidates(object $run): Collection
    {
        $m = PaymentRuns::month($run->salary_month);

        $in = Salary::with(['employee', 'field', 'bank'])
            ->whereBetween('salary_month', [$m->toDateString(), $m->copy()->endOfMonth()->toDateString()])
            ->where('payment_status', 'pending')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('salary_payments')->whereColumn('salary_payments.salary_id', 'salaries.id')->whereNotNull('salary_payments.payment_run_id'))
            ->get();
        SalaryBalance::load($in);

        return $in->sortBy(fn ($s) => [$s->field?->name, $s->employee?->name])->values();
    }

    /**
     * Take $outId out of the closed payment and record $inId as paid in it instead.
     *
     * @return array{out: Salary, in: Salary, out_amount: float, in_amount: float}
     */
    public static function replace(object $run, int $outId, int $inId, string $note): array
    {
        $note = trim($note);
        if ($problem = SalaryUnapproval::noteProblem($note)) {
            throw ValidationException::withMessages(['note' => $problem]);
        }
        if ($outId === $inId) {
            throw ValidationException::withMessages(['in_salary' => 'Choose a different guard to put in.']);
        }

        return DB::transaction(function () use ($run, $outId, $inId, $note) {
            $run = DB::table('payment_runs')->where('id', $run->id)->lockForUpdate()->first();
            if ($problem = self::runProblem($run)) {
                throw ValidationException::withMessages(['out_salary' => $problem]);
            }
            $out = Salary::with('employee')->lockForUpdate()->find($outId);
            $in = Salary::with('employee')->lockForUpdate()->find($inId);
            $outRows = DB::table('salary_payments')->where('salary_id', $outId)->whereNotNull('payment_run_id')->get();   // not what others paid
            if (! $out || $out->payment_status !== 'approved' || $outRows->isEmpty() || $outRows->contains(fn ($p) => (int) $p->payment_run_id !== (int) $run->id)) {
                throw ValidationException::withMessages(['out_salary' => 'That guard is not approved in ' . PaymentRuns::label($run) . ' only. Unapprove him on the salary pages instead.']);
            }
            $m = PaymentRuns::month($run->salary_month);
            if (! $in || $in->payment_status !== 'pending' || ! $in->salary_month || ! PaymentRuns::month($in->salary_month)->equalTo($m)
                || DB::table('salary_payments')->where('salary_id', $inId)->whereNotNull('payment_run_id')->exists()) {
                throw ValidationException::withMessages(['in_salary' => 'The guard to put in must be pending and unpaid for ' . $m->format('F Y') . '.']);
            }
            if ($in->net_salary === null) {
                throw ValidationException::withMessages(['in_salary' => ($in->employee?->name ?? 'The guard to put in') . ': ' . PayList::NO_NET . '.']);
            }
            if (SalaryFunding::channelOf($in) !== SalaryFunding::channelOf($out)) {
                throw ValidationException::withMessages(['in_salary' => 'Both guards must be paid the same way: '
                    . (SalaryFunding::CHANNELS[SalaryFunding::channelOf($out)]) . ' here.']);
            }

            $outName = ($out->employee?->name ?? 'Salary') . ' (ID ' . $outId . ')';
            $inName = ($in->employee?->name ?? 'Salary') . ' (ID ' . $inId . ')';
            $outAmount = round((float) $outRows->sum('amount'), 2);
            $inAmount = $in->toPay();

            // 1. Out: his money back on the account.
            SalaryFunding::unsettle($outRows, 'Salary of ' . $outName . ' replaced by ' . $inName . ': ' . $note);
            DB::table('salary_payments')->where('salary_id', $outId)->whereNotNull('payment_run_id')->delete();

            // 2. In: paid from the payment's funds. What was released at close is still in the
            //    account, so it can be used again; what is not used is released again after.
            $lines = DB::table('payment_run_funds')->where('payment_run_id', $run->id)->where('reserve', true);
            (clone $lines)->update(['returned' => 0, 'updated_at' => now()]);
            DB::table('salary_payments')->insert([
                'payment_run_id' => $run->id,
                'salary_month' => $m->toDateString(),
                'salary_id' => $inId,
                'kind' => 'salary',
                'source' => 'replace',
                'amount' => $inAmount,
                'net_at_payment' => round((float) $in->net_salary, 2),
                'user_id' => Auth::id(),
                'created_at' => now(),
            ]);
            SalaryFunding::settle($run);
            foreach ((clone $lines)->get() as $f) {
                DB::table('payment_run_funds')->where('id', $f->id)->update([
                    'returned' => max(0, round((float) $f->amount - (float) $f->used, 2)), 'updated_at' => now(),
                ]);
            }
            DB::table('payment_runs')->where('id', $run->id)->update(['returned' => round((float) (clone $lines)->sum('returned'), 2), 'updated_at' => now()]);

            // 3. Statuses and the record.
            DB::table('salary_unapprovals')->insert([
                'salary_id' => $outId,
                'employee_id' => $out->employee_id,
                'salary_month' => $m->toDateString(),
                'payment_run_id' => $run->id,
                'channel' => SalaryFunding::channelOf($out),
                'amount' => $outAmount,
                'after_close' => true,
                'replaced_by' => $inId,
                'replaced_amount' => $inAmount,
                'approved_by' => $out->user_id2,
                'approved_on' => $out->approval_date?->toDateString(),
                'unapproved_by' => Auth::id(),
                'note' => $note,
                'created_at' => now(),
            ]);
            $out->payment_status = 'pending';
            $out->approval_date = null;
            $out->paid_by_receipt_id = null;
            $out->user_id2 = Auth::id();
            $out->save();

            PayList::drop([$inId]);   // he may have been saved on an open payment's list
            DB::table('salary_pay_list')->updateOrInsert(['salary_id' => $inId], [
                'payment_run_id' => $run->id, 'status' => 'approved', 'net_at_save' => $inAmount, 'net_at_confirm' => $inAmount,
                'approved_by' => Auth::id(), 'approved_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $in->payment_status = 'approved';
            $in->approval_date = now();
            $in->user_id2 = Auth::id();
            $in->save();

            return ['out' => $out, 'in' => $in, 'out_amount' => $outAmount, 'in_amount' => $inAmount];
        });
    }
}

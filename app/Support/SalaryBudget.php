<?php

namespace App\Support;

use App\Models\Bank;
use App\Models\Salary;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Salary budget: choose the guards of the next payment BEFORE funding it, to know how much Bank
 * and MoMo money it needs.
 *
 *   Budget    guards are ticked on the Bank / MoMo / Client pages and saved here. No funds are
 *             needed, nothing is reserved, confirmed or paid.
 *   Fund      Fund salaries shows the budget per bank and for MoMo, and can fill it in.
 *   Pay list  after funding they move to the pay list as Saved (toPayList()), where they are
 *             confirmed and approved as usual.
 *
 * Only salaries that can still go on a pay list count: pending and not on one already. Amounts
 * are what is to pay now (net less what clients and creditors paid), so a budget follows any
 * change. Saving a guard to a pay list takes him off the budget.
 */
class SalaryBudget
{
    private const TABLE = 'salary_budget_list';

    /** Budgeted salaries that still count, of one month and channel (or both). */
    private static function live($month, ?string $channel = null): Builder
    {
        $m = PaymentRuns::month($month);

        return SalaryBalance::withPaid(DB::table(self::TABLE)->join('salaries', 'salaries.id', '=', self::TABLE . '.salary_id'))
            ->whereBetween('salaries.salary_month', [$m->toDateString(), $m->copy()->endOfMonth()->toDateString()])
            ->where('salaries.payment_status', 'pending')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('salary_pay_list')
                ->whereColumn('salary_pay_list.salary_id', 'salaries.id')->whereIn('salary_pay_list.status', PayList::LIVE))
            ->when($channel === 'bank', fn ($q) => $q->whereRaw("LOWER(TRIM(COALESCE(salaries.payment_type,''))) = 'bank'"))
            ->when($channel === 'momo', fn ($q) => $q->whereRaw("LOWER(TRIM(COALESCE(salaries.payment_type,''))) <> 'bank'"));
    }

    // ------------------------------------------------------------------ save / remove

    /**
     * @return array{saved: int, amount: float, skipped: array<int, string>, month: ?string}
     */
    public static function save(array $salaryIds): array
    {
        $out = ['saved' => 0, 'amount' => 0.0, 'skipped' => [], 'month' => null];
        $salaries = Salary::with('employee')->whereIn('id', $salaryIds ?: [0])->get();
        SalaryBalance::load($salaries);
        $onList = PayList::statusMap($salaries);
        $already = self::map($salaries);
        foreach ($salaries as $s) {
            $why = match (true) {
                $s->payment_status !== 'pending' => $s->payment_status,
                isset($onList[$s->id]) => 'already on the pay list',
                $s->net_salary === null => PayList::NO_NET,
                isset($already[$s->id]) => 'already in the budget',
                default => null,
            };
            $out['month'] ??= $s->salary_month ? PaymentRuns::month($s->salary_month)->format('Y-m') : null;
            if ($why !== null) {
                $out['skipped'][] = ($s->employee?->name ?? 'Salary ' . $s->id) . ' (' . $why . ')';
                continue;
            }
            DB::table(self::TABLE)->updateOrInsert(['salary_id' => $s->id], ['saved_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now()]);
            $out['saved']++;
            $out['amount'] = round($out['amount'] + $s->toPay(), 2);
        }

        return $out;
    }

    /** Off the budget: the salaries themselves do not change. */
    public static function remove(array $salaryIds): int
    {
        return DB::table(self::TABLE)->whereIn('salary_id', $salaryIds ?: [0])->delete();
    }

    /** [salary_id => true] for salaries in a budget now. */
    public static function map(iterable $salaries): array
    {
        $ids = collect($salaries)->pluck('id')->filter()->all();

        return $ids ? DB::table(self::TABLE)->whereIn('salary_id', $ids)->pluck('salary_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all() : [];
    }

    // ------------------------------------------------------------------ figures

    /** How many guards and how much, of one channel. */
    public static function total($month, string $channel): array
    {
        $r = self::live($month, $channel)->selectRaw('COUNT(*) as n, COALESCE(SUM(' . SalaryBalance::TO_PAY . '), 0) as amount')->first();

        return ['n' => (int) $r->n, 'amount' => round((float) $r->amount, 2)];
    }

    /**
     * The budget of a channel against the money already there: 'free' is what the month's open
     * payment still has after its pay list, 'to_fund' what is missing.
     *
     * @return array{n: int, amount: float, free: float, to_fund: float, funded: bool, run: ?object}
     */
    public static function plan($month, string $channel): array
    {
        $t = self::total($month, $channel);
        $run = SalaryFunding::openRun($month, $channel);
        $funded = SalaryFunding::isFunded($run, $channel);
        $free = $funded ? max(0.0, PayList::free($run, $channel)) : 0.0;

        return $t + ['free' => $free, 'to_fund' => max(0.0, round($t['amount'] - $free, 2)), 'funded' => $funded, 'run' => $funded ? $run : null];
    }

    /** Bank budget per staff bank: [bank_id (0 = not set) => {n, amount}]. */
    public static function byBank($month): Collection
    {
        return self::live($month, 'bank')->groupBy('salaries.bank_id')
            ->selectRaw('salaries.bank_id, COUNT(*) as n, COALESCE(SUM(' . SalaryBalance::TO_PAY . '), 0) as amount')->get()
            ->mapWithKeys(fn ($r) => [(int) $r->bank_id => (object) ['n' => (int) $r->n, 'amount' => round((float) $r->amount, 2)]]);
    }

    /** The guards of a month's budget: Salary models (with toPay() loaded), by name. */
    public static function salaries($month, ?string $channel = null): Collection
    {
        $salaries = Salary::with(['employee.role', 'role', 'field', 'client'])->whereIn('id', self::live($month, $channel)->pluck('salaries.id')->all() ?: [0])->get();
        SalaryBalance::load($salaries);

        return $salaries->sortBy(fn ($s) => $s->employee?->name, SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /**
     * What the guards table and its Excel show of each salary, and the text its search looks in
     * (the page and the download use the same one).
     *
     * @return array<int, array{role: string, client: string, category: string, paid_by: string, shift: string, badge: string, group: string, search: string}>
     */
    public static function info(Collection $salaries): array
    {
        $banks = Bank::whereIn('id', $salaries->pluck('bank_id')->filter()->unique()->values()->all() ?: [0])->pluck('name', 'id');
        $shifts = SalaryShifts::shifts($salaries);
        $month = $salaries->first()?->salary_month;   // a budget is one month's
        $categories = $month ? CategoryPayroll::latestCategorySub(PaymentRuns::month($month))->pluck('name', 'client_id') : collect();

        return $salaries->mapWithKeys(function ($s) use ($banks, $shifts, $categories) {
            $shift = strtolower((string) $shifts[$s->id]['shift']);
            $x = [
                'role' => $s->roleName(),
                'client' => (string) ($s->client?->business_name ?: $s->client?->name),
                'category' => (string) ($categories[$s->client_id] ?? ''),
                'paid_by' => SalaryFunding::channelOf($s) === 'bank' ? (string) ($banks[$s->bank_id] ?? 'Bank not set') : 'MoMo',
                'shift' => SalaryShifts::LOOK[$shift][0] ?? '',
            ];
            $search = implode(' ', array_filter([$s->employee?->name, employee_no($s->employee_id), $x['role'], $x['client'], $x['category'], $s->field?->name, $x['shift'], $x['paid_by'],
                number_format($s->toPay(), 2)]));

            return [$s->id => $x + [
                'badge' => SalaryShifts::badge($shift ?: null, $shifts[$s->id]['snapshot'], $shifts[$s->id]['now']),
                'group' => self::groupKey($s),
                'search' => mb_strtolower($search),
            ]];
        })->all();
    }

    /** The group of groups() a salary is in: bank-{bank id} or momo-{field office id}. */
    public static function groupKey(Salary $s): string
    {
        return SalaryFunding::channelOf($s) === 'bank' ? 'bank-' . (int) $s->bank_id : 'momo-' . (int) $s->field_id;
    }

    /**
     * The budget grouped as it is paid: Bank staff by bank (with what the bank holds free),
     * MoMo staff by field office.
     *
     * @return array<string, Collection<int, object{key: string, name: string, staff: int, amount: float, free: ?float, short: float, own: bool}>>
     */
    public static function groups(Collection $salaries): array
    {
        $bank = $salaries->filter(fn ($s) => SalaryFunding::channelOf($s) === 'bank');
        $sources = SalaryFunding::sources('bank')->keyBy('id');
        $names = Bank::whereIn('id', $bank->pluck('bank_id')->filter()->unique()->all() ?: [0])->pluck('name', 'id');
        $sum = fn ($g) => round((float) $g->sum(fn ($s) => $s->toPay()), 2);

        return [
            'bank' => $bank->groupBy(fn ($s) => (int) $s->bank_id)->map(function ($g, $id) use ($sources, $names, $sum) {
                $account = $sources->get($id);
                $free = $account ? SalaryFunding::free($account) : null;

                return (object) ['key' => 'bank-' . (int) $id, 'name' => $names[$id] ?? 'Bank not set', 'staff' => $g->count(), 'amount' => $sum($g), 'free' => $free,
                    'short' => $free === null ? 0.0 : max(0.0, round($sum($g) - $free, 2)), 'own' => $account !== null];
            })->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'momo' => $salaries->reject(fn ($s) => SalaryFunding::channelOf($s) === 'bank')->groupBy(fn ($s) => (int) $s->field_id)
                ->map(fn ($g, $id) => (object) ['key' => 'momo-' . (int) $id, 'name' => $g->first()->field?->name ?: 'No office', 'staff' => $g->count(), 'amount' => $sum($g), 'free' => null, 'short' => 0.0, 'own' => true])
                ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values(),
        ];
    }

    // ------------------------------------------------------------------ to the pay list

    /**
     * Move a channel's budgeted guards to the pay list of its funded payment, as Saved: all of
     * them, or none when the money is short (PayList::save()). They are confirmed and approved there.
     */
    public static function toPayList($month, string $channel, ?string $reason = null): array
    {
        return PayList::save(self::live($month, $channel)->whereNotNull('salaries.net_salary')->pluck('salaries.id')->all(), $reason);
    }
}

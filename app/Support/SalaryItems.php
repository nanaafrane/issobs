<?php

namespace App\Support;

use App\Models\Field;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Salaries report > "Deductions and earnings, by staff": who had tax, pension, overtime, IOU,
 * boots ... in the period and how much. One list for every item, in place of the ten tables on
 * the Transactions page and the ten pages behind them.
 *
 * Counted as they were there: pending and approved salaries with an amount above zero.
 */
class SalaryItems
{
    private const LIVE = ['pending', 'approved'];

    /** column => label. The first ones as on the Transactions page, then the rest of the payslip's deductions. */
    public const ITEMS = [
        'tax' => 'PAYE tax',
        'ssnit_tobe_paid13_5' => 'Pension (13.5% to remit)',
        'overtime' => 'Overtime',
        'iou' => 'IOU',
        'boot' => 'Boots',
        'absent' => 'Absent',
        'amnt_ded_cof_start_date' => 'Start-date deduction',
        'other_deductions' => 'Other deductions',
        'reprimand' => 'Reprimand',
        'loan' => 'Loan',
        'welfare' => 'Welfare',
        'maintenance' => 'Maintenance',
        'hostel' => 'Hostel',
        'insurance' => 'Insurance',
        'scouter' => 'Scouter',
        'raincoat' => 'Raincoat',
        'meal' => 'Meal',
        'walkin' => 'Walk-in',
    ];

    /** Paid to staff, not taken from them. */
    public const EARNINGS = ['overtime'];

    /** More amounts shown beside an item: column => label. */
    private const BESIDE = [
        'ssnit_tobe_paid13_5' => ['ssnit_tier1_0_5' => 'Tier 1', 'ssnit_tier2_5' => 'Tier 2', 'ssnit_comp_cont_13' => 'Contribution 13%'],
    ];

    /** The amounts of an item's list, in order: [column => label], the item itself last. */
    public static function columns(string $item): array
    {
        return (self::BESIDE[$item] ?? []) + [$item => $item === 'ssnit_tobe_paid13_5' ? 'Contribution 13.5%' : self::ITEMS[$item]];
    }

    private static function live(CarbonInterface $from, CarbonInterface $to): Builder
    {
        return DB::table('salaries')->whereIn('salaries.payment_status', self::LIVE)
            ->whereBetween('salaries.salary_month', [$from->toDateString(), $to->copy()->endOfMonth()->toDateString()]);
    }

    /** Every item that has an amount: {key, label, earning, staff, amount}. */
    public static function summary(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $q = self::live($from, $to);
        foreach (array_keys(self::ITEMS) as $c) {   // our own column names: safe inside the SQL
            $q->selectRaw("COALESCE(SUM(CASE WHEN {$c} > 0 THEN {$c} END), 0) as {$c}, COUNT(DISTINCT CASE WHEN {$c} > 0 THEN employee_id END) as {$c}_n");
        }
        $row = $q->first();

        return collect(self::ITEMS)->map(fn ($label, $c) => (object) [
            'key' => $c, 'label' => $label, 'earning' => in_array($c, self::EARNINGS, true),
            'staff' => (int) $row->{$c . '_n'}, 'amount' => (float) $row->{$c},
        ])->filter(fn ($i) => $i->amount > 0)->values();
    }

    /** The item by field office: {id (0 = no office), name, staff, net, amounts: [column => sum]}. */
    public static function offices(string $item, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $q = self::live($from, $to)->where("salaries.{$item}", '>', 0)
            ->selectRaw('COALESCE(salaries.field_id, 0) as office_id, COUNT(DISTINCT salaries.employee_id) as staff, COALESCE(SUM(salaries.net_salary), 0) as net');
        foreach (array_keys(self::columns($item)) as $c) {
            $q->selectRaw("COALESCE(SUM(salaries.{$c}), 0) as {$c}");
        }
        $names = Field::pluck('name', 'id');

        return $q->groupByRaw('COALESCE(salaries.field_id, 0)')->get()->map(fn ($r) => (object) [
            'id' => (int) $r->office_id, 'name' => $names[$r->office_id] ?? 'No office', 'staff' => (int) $r->staff, 'net' => (float) $r->net,
            'amounts' => collect(self::columns($item))->map(fn ($l, $c) => (float) $r->{$c})->all(),
        ])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /** One row per salary with the item, of one office (null = all) and matching every word of $search. */
    public static function staff(string $item, CarbonInterface $from, CarbonInterface $to, ?int $office = null, string $search = ''): Builder
    {
        $q = self::live($from, $to)->where("salaries.{$item}", '>', 0)
            ->leftJoin('employees', 'employees.id', '=', 'salaries.employee_id')
            ->leftJoin('fields', 'fields.id', '=', 'salaries.field_id')
            ->leftJoin('roles', 'roles.id', '=', 'salaries.role_id')
            ->leftJoin('clients', 'clients.id', '=', 'salaries.client_id');
        if ($office !== null) {
            $office === 0 ? $q->whereNull('salaries.field_id') : $q->where('salaries.field_id', $office);
        }
        // A staff number as printed ("FWSS 45") is searched by its number.
        $search = preg_replace('/(?<!\S)' . preg_quote(Company::employeePrefix(), '/') . '\s*(?=\d)/iu', '', $search);
        foreach (preg_split('/\s+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $like = '%' . addcslashes($word, '%_\\') . '%';
            $q->where(function ($w) use ($like, $word) {
                foreach (['employees.name', 'clients.name', 'clients.business_name', 'salaries.location'] as $c) {
                    $w->orWhere($c, 'like', $like);
                }
                if (ctype_digit($word)) {
                    $w->orWhere('salaries.employee_id', (int) $word);
                }
            });
        }

        return $q->select(array_merge([
            'salaries.id', 'salaries.employee_id', 'salaries.salary_month', 'salaries.payment_status', 'salaries.location', 'salaries.net_salary',
            'employees.name', 'fields.name as office', 'roles.name as role',
            DB::raw("COALESCE(NULLIF(clients.business_name, ''), clients.name) as client"),
        ], array_map(fn ($c) => "salaries.{$c}", array_keys(self::columns($item)))));
    }

    /** Office, then name, then month: always the same order, so pages never repeat a row. */
    public static function ordered(Builder $q): Builder
    {
        return $q->orderBy('fields.name')->orderBy('employees.name')->orderBy('salaries.salary_month')->orderBy('salaries.id');
    }
}

<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Expense types: their categories, how each is treated, and merging two into one.
 * Works on the tables directly because the migration uses it too. docs/expenses.md
 */
final class ExpenseTypeBook
{
    public const CATEGORIES = ['Staff', 'Vehicles', 'Premises', 'Office running', 'Finance charges', 'Statutory', 'Welfare & other'];

    /** How money under a type is treated. Only "cost" counts as spend on the dashboards. */
    public const TREATMENTS = [
        'cost' => 'Cost',
        'payroll' => 'Salaries (already in payroll cost)',
        'advance' => 'Advance to staff (paid back)',
        'loan' => 'Loan',
        'statutory' => 'Tax & SSNIT (already in payroll cost)',
    ];

    /** Types the system itself books to, by name: they cannot be renamed or switched off (merging is fine). */
    public const SYSTEM = ['overtime', 'fuel', 'salaries', 'vehicle repairs & maintenance'];

    private const BY_NAME = [
        'Staff' => ['overtime', 'salary', 'salaries', 'salary advance', 'iou', 'loan for phone', 't&t allowance', 'meal', 'medicals',
            'uniform & logistics', 'recruitment', 'orientation', 'background checks', 'scouting', 'gun documentation',
            'education support, training & capacity building'],
        'Vehicles' => ['vehicle repairs & maintenance', 'accident car', 'vehicle', 'vehicle expense', 'motor repairs', 'fuel', 'lubricant', 'transport'],
        'Premises' => ['rent', 'repairs of office building', 'capital expense on office rent', 'light & heat', 'utilities', 'water',
            'cleaning & sanitation', 'metropolitan office', 'fixtures & fittings'],
        'Office running' => ['office expense', 'print & stationery', 'communication', 'internet & postpaid', 'office equipment', 'equipment repairs',
            'couriers & deliveries charges', 'website', 'software', 'imprest', 'general expenses', 'enterprise & business promotion',
            'license & registration', 'insurance', 'fees'],
        'Finance charges' => ['bank charges', 'momo charges', 'office momo', 'loan', 'directors loan'],
        'Statutory' => ['ssnit', 'paye - tax', 'paye'],
    ];

    private const TREATED = [
        'salary' => 'payroll', 'salaries' => 'payroll',
        'salary advance' => 'advance', 'iou' => 'advance', 'loan for phone' => 'advance',
        'loan' => 'loan', 'directors loan' => 'loan',
        'ssnit' => 'statutory', 'paye - tax' => 'statutory', 'paye' => 'statutory',
    ];

    public static function key(?string $name): string
    {
        return mb_strtolower(trim((string) $name));
    }

    /** @return array{0: string, 1: string} category name and treatment that suit a type's name */
    public static function guess(?string $name): array
    {
        $key = self::key($name);
        $category = collect(self::BY_NAME)->search(fn ($names) => in_array($key, $names, true))
            ?: (str_contains($key, 'hostel') ? 'Premises' : (preg_match('/vehicle|car |motor|fuel/', $key) ? 'Vehicles' : 'Welfare & other'));

        return [$category, self::TREATED[$key] ?? 'cost'];
    }

    public static function ensureCategories(): void
    {
        if (DB::table('expense_categories')->exists()) {
            return;
        }
        foreach (self::CATEGORIES as $i => $name) {
            DB::table('expense_categories')->insert(['name' => $name, 'position' => $i + 1, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public static function categoryId(string $name): ?int
    {
        $id = DB::table('expense_categories')->where('name', $name)->value('id');

        return $id === null ? null : (int) $id;
    }

    /** Give every type without a category the one that suits its name. */
    public static function classifyAll(): void
    {
        foreach (DB::table('expense_types')->whereNull('category_id')->get(['id', 'name']) as $t) {
            [$category, $treatment] = self::guess($t->name);
            DB::table('expense_types')->where('id', $t->id)->update(['category_id' => self::categoryId($category), 'treatment' => $treatment]);
        }
    }

    /** One type per name: head office and the offices each used to have their own "Water". */
    public static function mergeSameNames(): void
    {
        DB::table('expense_types')->whereNull('merged_into_id')->orderByRaw("CASE WHEN scope = 'field' THEN 0 ELSE 1 END")->orderBy('id')
            ->get(['id', 'name'])->groupBy(fn ($t) => self::key($t->name))
            ->each(fn ($same) => $same->slice(1)->each(fn ($t) => self::merge((int) $t->id, (int) $same->first()->id)));
    }

    /**
     * Move everything under one type to another and switch the first off. It is kept, pointing at
     * the one that replaced it, so old links and the system's own bookings still find their way.
     *
     * @return int entries moved
     */
    public static function merge(int $from, int $into): int
    {
        return DB::transaction(function () use ($from, $into) {
            $moved = DB::table('expenses')->where('expense_type_id', $from)->update(['expense_type_id' => $into]);
            if (Schema::hasTable('maintenance_types')) {
                DB::table('maintenance_types')->where('expense_type_id', $from)->update(['expense_type_id' => $into]);
            }
            $have = DB::table('field_expense_type')->where('expense_type_id', $into)->pluck('field_id')->all();
            DB::table('field_expense_type')->where('expense_type_id', $from)->whereIn('field_id', $have ?: [0])->delete();
            DB::table('field_expense_type')->where('expense_type_id', $from)->update(['expense_type_id' => $into]);
            DB::table('expense_types')->where('merged_into_id', $from)->update(['merged_into_id' => $into]);
            DB::table('expense_types')->where('id', $from)->update(['merged_into_id' => $into, 'is_active' => false, 'updated_at' => now()]);

            return $moved;
        });
    }
}

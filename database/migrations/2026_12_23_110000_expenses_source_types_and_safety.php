<?php

use App\Support\ExpenseTypeBook;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The expense model, as set out in docs/expenses.md:
 *
 *  expenses            amount to decimal(15,2) (it stopped at 999,999.99); payee, reference and
 *                      rejection_reason; edited_by; source_type + source_id (what made the entry)
 *  expense_categories  Staff, Vehicles, Premises…
 *  expense_types       category, treatment (cost or not), is_active, merged_into_id
 *
 * Existing rows: entries made by maintenance, pay-outs, salaries and creditors are linked to
 * their source, entries without a date take the day they were recorded, types get a category
 * and treatment by name, and types with the same name become one (their entries move to it;
 * the spare one is kept, switched off, pointing at the one that replaced it).
 *
 * Every step checks first, so it is safe to run again and on a database changed by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->withZeroDatesAllowed(function () {
            Schema::table('expenses', fn (Blueprint $t) => $t->decimal('amount', 15, 2)->nullable()->change());

            Schema::table('expenses', function (Blueprint $t) {
                $has = fn (string $c) => Schema::hasColumn('expenses', $c);
                $has('payee') || $t->string('payee', 150)->nullable();
                $has('reference') || $t->string('reference', 60)->nullable();
                $has('rejection_reason') || $t->string('rejection_reason', 500)->nullable();
                $has('edited_by') || $t->unsignedBigInteger('edited_by')->nullable();
                $has('source_type') || $t->string('source_type', 20)->nullable();
                $has('source_id') || $t->unsignedBigInteger('source_id')->nullable();
            });
            Schema::table('expenses', function (Blueprint $t) {
                $names = collect(Schema::getIndexes('expenses'))->pluck('name')->all();
                in_array('expenses_field_date_index', $names, true) || $t->index(['field_id', 'expense_date'], 'expenses_field_date_index');
                in_array('expenses_source_index', $names, true) || $t->index(['source_type', 'source_id'], 'expenses_source_index');
            });
        });

        if (! Schema::hasTable('expense_categories')) {
            Schema::create('expense_categories', function (Blueprint $t) {
                $t->id();
                $t->string('name', 60)->unique();
                $t->unsignedSmallInteger('position')->default(0);
                $t->timestamps();
            });
        }
        ExpenseTypeBook::ensureCategories();

        Schema::table('expense_types', function (Blueprint $t) {
            $has = fn (string $c) => Schema::hasColumn('expense_types', $c);
            $has('category_id') || $t->unsignedBigInteger('category_id')->nullable()->index();
            $has('treatment') || $t->string('treatment', 20)->default('cost');
            $has('is_active') || $t->boolean('is_active')->default(true);
            $has('merged_into_id') || $t->unsignedBigInteger('merged_into_id')->nullable()->index();
        });

        DB::table('expenses')->whereNull('expense_date')->whereNotNull('created_at')->update(['expense_date' => DB::raw('DATE(created_at)')]);
        $this->linkSources();
        ExpenseTypeBook::classifyAll();
        ExpenseTypeBook::mergeSameNames();
    }

    public function down(): void
    {
        // Merged types stay merged and the amount stays wide: narrowing could cut figures.
        Schema::table('expenses', function (Blueprint $t) {
            $t->dropIndex('expenses_source_index');
            $t->dropColumn(['payee', 'reference', 'rejection_reason', 'edited_by', 'source_type', 'source_id']);
        });
        Schema::table('expense_types', function (Blueprint $t) {
            $t->dropIndex(['category_id']);
            $t->dropIndex(['merged_into_id']);
            $t->dropColumn(['category_id', 'treatment', 'is_active', 'merged_into_id']);
        });
        Schema::dropIfExists('expense_categories');
    }

    private function linkSources(): void
    {
        foreach (['vehicle_maintenances' => ['maintenance', 'id'], 'overtime_payouts' => ['overtime', 'id'],
            'fuel_payouts' => ['fuel', 'id'], 'payment_run_funds' => ['salary', 'payment_run_id']] as $table => [$type, $key]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'expense_id')) {
                continue;
            }
            foreach (DB::table($table)->whereNotNull('expense_id')->pluck($key, 'expense_id') as $expenseId => $sourceId) {
                DB::table('expenses')->where('id', $expenseId)->whereNull('source_type')->update(['source_type' => $type, 'source_id' => $sourceId]);
            }
        }
        // A creditor who paid a guard's salary: that entry made the expense. (Paying an existing expense does not.)
        if (Schema::hasColumn('creditor_entries', 'salary_id')) {
            foreach (DB::table('creditor_entries')->whereNotNull('salary_id')->pluck('id') as $id) {
                DB::table('expenses')->where('creditor_entry_id', $id)->whereNull('source_type')->update(['source_type' => 'creditor', 'source_id' => $id]);
            }
        }
    }

    /** Old rows can hold '0000-00-00', which strict MySQL refuses while it alters the table. */
    private function withZeroDatesAllowed(callable $change): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $change();

            return;
        }
        $mode = DB::selectOne('SELECT @@SESSION.sql_mode AS mode')->mode;
        DB::statement('SET SESSION sql_mode = ?', [implode(',', array_diff(explode(',', $mode), ['NO_ZERO_DATE', 'NO_ZERO_IN_DATE']))]);
        try {
            $change();
        } finally {
            DB::statement('SET SESSION sql_mode = ?', [$mode]);
        }
    }
};

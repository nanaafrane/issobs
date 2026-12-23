<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A creditor (a director, say) pays a guard's salary from his own money: Creditors > Paid on our
 * behalf > Guard salary (App\Services\Banking\CreditorBook::paySalary).
 *
 *  creditor_entries.salary_id         the salary the entry paid (all or part of).
 *  salary_payments.creditor_entry_id  the payment on the salary: no payment run, no receipt.
 * Safe to re-run.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['creditor_entries' => 'salary_id', 'salary_payments' => 'creditor_entry_id'] as $table => $column) {
            if (! Schema::hasColumn($table, $column)) {
                Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger($column)->nullable()->index());
            }
        }
    }

    public function down(): void
    {
        foreach (['creditor_entries' => 'salary_id', 'salary_payments' => 'creditor_entry_id'] as $table => $column) {
            Schema::table($table, function (Blueprint $t) use ($column) {
                $t->dropIndex([$column]);
                $t->dropColumn($column);
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pay salary with a receipt: a client pays guards at its location out of an invoice and
 * deducts it from what it pays us (App\Services\Receipts\ReceiptSalaries).
 *
 *  receipt_salary_payments   one line per guard: the receipt, the salary month, the salary
 *                            (empty while the month's salaries are not generated yet), amount.
 *  salaries.paid_by_receipt_id   the receipt that paid this salary.
 *  salary_payments           a salary paid with a receipt is recorded with no payment run
 *                            (payment_run_id null, receipt_id set): no bank or wallet money moves.
 *  receipts.salary_amount / receipt_allocations.salary_amount
 *                            the part of the deduction (dAmount / deduction_amount) that is
 *                            salaries paid by the client.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('receipt_salary_payments')) {
            Schema::create('receipt_salary_payments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('receipt_id')->index();
                $table->unsignedBigInteger('client_id')->nullable()->index();
                $table->unsignedBigInteger('employee_id')->index();
                $table->date('salary_month');                               // 1st of the payroll month
                $table->unsignedBigInteger('salary_id')->nullable()->index(); // null: awaiting the month's salaries
                $table->string('shift', 10)->nullable();
                $table->decimal('amount', 15, 2);
                $table->string('status', 12)->default('paid');              // paid | awaiting | conflict
                $table->string('note', 255)->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamps();
                $table->index(['employee_id', 'salary_month']);
            });
        }

        Schema::table('salaries', function (Blueprint $table) {
            if (! Schema::hasColumn('salaries', 'paid_by_receipt_id')) {
                $table->unsignedBigInteger('paid_by_receipt_id')->nullable()->index();
            }
        });

        Schema::table('salary_payments', function (Blueprint $table) {
            if (! Schema::hasColumn('salary_payments', 'receipt_id')) {
                $table->unsignedBigInteger('receipt_id')->nullable()->index();
            }
        });
        Schema::table('salary_payments', function (Blueprint $table) {
            $table->unsignedBigInteger('payment_run_id')->nullable()->change();
        });

        Schema::table('receipts', function (Blueprint $table) {
            if (! Schema::hasColumn('receipts', 'salary_amount')) {
                $table->decimal('salary_amount', 15, 2)->nullable();
            }
        });
        Schema::table('receipt_allocations', function (Blueprint $table) {
            if (! Schema::hasColumn('receipt_allocations', 'salary_amount')) {
                $table->decimal('salary_amount', 15, 2)->default(0);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_salary_payments');
        foreach (['salaries' => 'paid_by_receipt_id', 'salary_payments' => 'receipt_id', 'receipts' => 'salary_amount', 'receipt_allocations' => 'salary_amount'] as $t => $c) {
            if (Schema::hasColumn($t, $c)) {
                Schema::table($t, fn (Blueprint $table) => $table->dropColumn($c));
            }
        }
    }
};

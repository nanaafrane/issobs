<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Salary funding (App\Support\SalaryFunding): a salary payment is opened from money paid
 * out of Accounts, and approvals on the Bank / MoMo pages are made against it.
 *
 *  payment_runs.channel        bank | momo (null = runs from before funding: any channel)
 *  payment_runs.close_choice   return | carry - what happened to the money left when closed
 *  payment_runs.returned       money paid back into the source accounts on closing
 *  payment_runs.carried_out    money left and carried to the next payment of the channel
 *  payment_runs.carried_to_run_id   the payment that took it
 *  payment_run_funds           where a payment's money came from: one row per account paid
 *                              from (an Accounts payment + its Salaries expense), or money
 *                              carried in from an earlier payment
 *  payment_run_overrides       approvals a Finance Manager made beyond the funds, with why
 *
 * New tables and new columns only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_runs', function (Blueprint $table) {
            if (! Schema::hasColumn('payment_runs', 'channel')) {
                $table->string('channel', 10)->nullable()->after('number');
                $table->string('close_choice', 10)->nullable()->after('closed_at');
                $table->decimal('returned', 15, 2)->default(0)->after('close_choice');
                $table->decimal('carried_out', 15, 2)->default(0)->after('returned');
                $table->unsignedBigInteger('carried_to_run_id')->nullable()->after('carried_out');
            }
        });

        if (! Schema::hasTable('payment_run_funds')) {
            Schema::create('payment_run_funds', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('payment_run_id')->index();
                $table->string('kind', 10);                                  // fund | carry
                $table->unsignedBigInteger('bank_id')->nullable();
                $table->unsignedBigInteger('account_payment_id')->nullable()->index();
                $table->unsignedBigInteger('expense_id')->nullable();
                $table->unsignedBigInteger('from_run_id')->nullable();       // carry: the earlier payment
                $table->string('method', 12)->nullable();
                $table->string('reference', 60)->nullable();                 // cheque number, MoMo reference
                $table->decimal('amount', 15, 2);
                $table->decimal('returned', 15, 2)->default(0);
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('payment_run_overrides')) {
            Schema::create('payment_run_overrides', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('payment_run_id')->nullable()->index();
                $table->date('salary_month');
                $table->string('channel', 10);
                $table->decimal('amount', 15, 2);                            // what was approved
                $table->decimal('over_by', 15, 2);                           // beyond the funds left
                $table->string('reason', 255);
                $table->json('salary_ids')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_run_overrides');
        Schema::dropIfExists('payment_run_funds');
        if (Schema::hasColumn('payment_runs', 'channel')) {
            Schema::table('payment_runs', fn (Blueprint $t) => $t->dropColumn(['channel', 'close_choice', 'returned', 'carried_out', 'carried_to_run_id']));
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Salary funding reserves money; approving salaries pays it out.
 *
 *  payment_run_funds   reserve: money set aside in the account (not taken out at funding);
 *                      used: how much approvals have taken from it. account_transfer_id /
 *                      source_bank_id: MoMo funding moves money bank -> wallet first.
 *  salary_payments     which funding line paid the row, and the Accounts payment it is in.
 *  payment_runs        what the bank statement says the bank paid, checked at close.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_run_funds', function (Blueprint $table) {
            if (! Schema::hasColumn('payment_run_funds', 'account_transfer_id')) {
                $table->unsignedBigInteger('account_transfer_id')->nullable()->after('account_payment_id');
                $table->unsignedBigInteger('source_bank_id')->nullable()->after('account_transfer_id');
            }
            if (! Schema::hasColumn('payment_run_funds', 'reserve')) {
                $table->boolean('reserve')->default(false)->after('kind');
                $table->decimal('used', 14, 2)->default(0)->after('amount');
            }
        });
        Schema::table('salary_payments', function (Blueprint $table) {
            if (! Schema::hasColumn('salary_payments', 'payment_run_fund_id')) {
                $table->unsignedBigInteger('payment_run_fund_id')->nullable()->index();
                $table->unsignedBigInteger('account_payment_id')->nullable()->index();
            }
        });
        Schema::table('payment_runs', function (Blueprint $table) {
            if (! Schema::hasColumn('payment_runs', 'bank_reported')) {
                $table->decimal('bank_reported', 14, 2)->nullable();
                $table->string('bank_note', 255)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('payment_runs', fn (Blueprint $t) => $t->dropColumn(['bank_reported', 'bank_note']));
        Schema::table('salary_payments', fn (Blueprint $t) => $t->dropColumn(['payment_run_fund_id', 'account_payment_id']));
        Schema::table('payment_run_funds', fn (Blueprint $t) => $t->dropColumn(['account_transfer_id', 'source_bank_id', 'reserve', 'used']));
    }
};

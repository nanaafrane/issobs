<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MoMo salary funding now moves the money from the bank(s) into the wallet itself (a real
 * transfer, listed under Money > Transfers). Each funding line keeps the transfer it made.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payment_run_funds', 'account_transfer_id')) {
            Schema::table('payment_run_funds', function (Blueprint $table) {
                $table->unsignedBigInteger('account_transfer_id')->nullable()->after('account_payment_id');
                $table->unsignedBigInteger('source_bank_id')->nullable()->after('account_transfer_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payment_run_funds', 'account_transfer_id')) {
            Schema::table('payment_run_funds', function (Blueprint $table) {
                $table->dropColumn(['account_transfer_id', 'source_bank_id']);
            });
        }
    }
};

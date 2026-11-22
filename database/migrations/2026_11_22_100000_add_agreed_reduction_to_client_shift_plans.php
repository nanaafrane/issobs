<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A temporary reduction the client agreed to ("1 guard instead of 2 for December") is a
 * shift plan for those months, not a shortage. ShiftPlans::save records it with:
 *
 *  kind         standard | agreed_reduction | restored (the plan put back the month after)
 *  until_month  last month of an agreed reduction (the 1st of that month)
 *
 * Existing plans become "standard". No data is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_shift_plans', function (Blueprint $table) {
            if (! Schema::hasColumn('client_shift_plans', 'kind')) {
                $table->string('kind', 20)->default('standard')->after('night_end');
            }
            if (! Schema::hasColumn('client_shift_plans', 'until_month')) {
                $table->date('until_month')->nullable()->after('kind');
            }
        });
    }

    public function down(): void
    {
        Schema::table('client_shift_plans', function (Blueprint $table) {
            foreach (['until_month', 'kind'] as $c) {
                if (Schema::hasColumn('client_shift_plans', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};

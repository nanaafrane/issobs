<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Overtime entries approved by Finance are voided, not deleted.
 *
 * A voided entry is soft deleted like a deleted one (so every total, pay-out and the
 * attendance sheet leave it out, and the sheet is put back), but keeps who voided it, when
 * and why, and still shows on the daily page, struck through.
 *
 *  overtimes.voided_at    when it was voided (null = not voided)
 *  overtimes.voided_by    users.id
 *  overtimes.void_reason  why
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('overtimes', 'voided_at')) {
            return;
        }
        $this->withoutStrictDates(function () {
            Schema::table('overtimes', function (Blueprint $table) {
                $table->timestamp('voided_at')->nullable();
                $table->unsignedBigInteger('voided_by')->nullable();
                $table->string('void_reason')->nullable();
            });
        });
    }

    /** Old tables may hold 0000-00-00 dates: relax only the date checks around the ALTER. */
    private function withoutStrictDates(callable $callback): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $callback();

            return;
        }
        $original = (string) DB::selectOne('SELECT @@SESSION.sql_mode AS mode')->mode;
        $relaxed = implode(',', array_diff(explode(',', $original), ['NO_ZERO_DATE', 'NO_ZERO_IN_DATE', 'STRICT_TRANS_TABLES', 'STRICT_ALL_TABLES', 'TRADITIONAL']));
        DB::statement('SET SESSION sql_mode = ' . DB::getPdo()->quote($relaxed));
        try {
            $callback();
        } finally {
            DB::statement('SET SESSION sql_mode = ' . DB::getPdo()->quote($original));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('overtimes', 'voided_at')) {
            Schema::table('overtimes', fn (Blueprint $t) => $t->dropColumn(['voided_at', 'voided_by', 'void_reason']));
        }
    }
};

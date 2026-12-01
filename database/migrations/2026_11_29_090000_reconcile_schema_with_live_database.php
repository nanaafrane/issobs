<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Brings the live database and a fresh install to the same schema.
 *
 * - Columns the code uses that were added to the live database by hand and
 *   never had a migration: clients.phone_number1, employees.message,
 *   employees.responseCode, employees.tin_number, employees.ssnit_number.
 * - Columns that were added to the create migrations after those migrations
 *   had already run on the live database, so they never reached it:
 *   employees.coll_status, employees.coll_date, proformas.due_date.
 *
 * Every column is added only if missing, so this is safe on both.
 */
return new class extends Migration
{
    /** table => [column => definition] */
    private function columns(): array
    {
        return [
            'clients' => [
                'phone_number1' => fn (Blueprint $t) => $t->string('phone_number1', 200)->nullable(),
            ],
            'employees' => [
                'message' => fn (Blueprint $t) => $t->string('message', 200)->nullable(),
                'responseCode' => fn (Blueprint $t) => $t->integer('responseCode')->nullable(),
                'tin_number' => fn (Blueprint $t) => $t->string('tin_number', 200)->nullable(),
                'ssnit_number' => fn (Blueprint $t) => $t->string('ssnit_number', 200)->nullable(),
                'coll_status' => fn (Blueprint $t) => $t->string('coll_status')->nullable(),
                'coll_date' => fn (Blueprint $t) => $t->date('coll_date')->nullable(),
            ],
            'proformas' => [
                'due_date' => fn (Blueprint $t) => $t->dateTime('due_date')->nullable(),
            ],
        ];
    }

    public function up(): void
    {
        foreach ($this->columns() as $table => $columns) {
            $missing = array_filter($columns, fn ($c) => ! Schema::hasColumn($table, $c), ARRAY_FILTER_USE_KEY);
            if (! $missing) {
                continue;
            }
            $this->withoutStrictDates(fn () => Schema::table($table, function (Blueprint $t) use ($missing) {
                foreach ($missing as $add) {
                    $add($t);
                }
            }));
        }
    }

    public function down(): void
    {
        // Nothing to undo: these columns belong to the app on every install, and
        // dropping them on rollback would lose live data.
    }

    /** Old tables may hold 0000-00-00 dates: relax only the date checks around the ALTER. */
    private function withoutStrictDates(callable $callback): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $callback();

            return;
        }
        $mode = (string) DB::selectOne('SELECT @@SESSION.sql_mode AS mode')->mode;
        DB::statement('SET SESSION sql_mode = ?', [implode(',', array_diff(explode(',', $mode), ['NO_ZERO_DATE', 'NO_ZERO_IN_DATE']))]);
        try {
            $callback();
        } finally {
            DB::statement('SET SESSION sql_mode = ?', [$mode]);
        }
    }
};

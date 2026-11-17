<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * expenses.field_id / expense_type_id / overtime_id and their foreign keys.
 *
 * 2025_11_02_060939_create_expenses_table used to declare these foreign keys, but
 * expense_types and overtimes are created by later migrations, so a fresh database
 * could not be migrated. That migration now creates plain columns and this one adds
 * the keys once the referenced tables exist.
 *
 * Safe on a database that has already run the old version (where these columns may
 * have been added by hand with another type): every column, index and key is added
 * only when missing, and on MySQL/MariaDB a column is changed to its parent id's type
 * before its key is added. A key is skipped (with a warning) when existing
 * rows point at records that do not exist, rather than changing that data.
 */
return new class extends Migration
{
    /** column => referenced table */
    private const KEYS = [
        'field_id' => 'fields',
        'expense_type_id' => 'expense_types',
        'overtime_id' => 'overtimes',
    ];

    public function up(): void
    {
        foreach (self::KEYS as $column => $parent) {
            if (! Schema::hasColumn('expenses', $column)) {
                Schema::table('expenses', fn (Blueprint $t) => $t->unsignedBigInteger($column)->nullable());
            }
        }

        if (! $this->hasIndex('expenses_overtime_id_unique')) {
            $duplicates = DB::table('expenses')->whereNotNull('overtime_id')
                ->select('overtime_id')->groupBy('overtime_id')->havingRaw('COUNT(*) > 1')->get()->count();
            if ($duplicates === 0) {
                Schema::table('expenses', fn (Blueprint $t) => $t->unique('overtime_id'));
            } else {
                $this->warn("expenses.overtime_id: {$duplicates} overtime(s) have more than one expense; unique index not added.");
            }
        }

        foreach (self::KEYS as $column => $parent) {
            $name = "expenses_{$column}_foreign";
            if ($this->hasForeignKey($name)) {
                continue;
            }

            $orphans = DB::table('expenses')->whereNotNull("expenses.{$column}")
                ->leftJoin($parent, "{$parent}.id", '=', "expenses.{$column}")
                ->whereNull("{$parent}.id")->count();
            if ($orphans > 0) {
                $this->warn("{$name}: {$orphans} expense(s) point at a missing {$parent} row; foreign key not added.");
                continue;
            }

            if ($this->isMysql() && ! $this->alignForMysql($column, $parent, $name)) {
                continue;
            }

            Schema::table('expenses', fn (Blueprint $t) => $t->foreign($column, $name)->references('id')->on($parent)->nullOnDelete());
        }
    }

    public function down(): void
    {
        // Leaves the columns: the create migration owns them.
        foreach (array_keys(self::KEYS) as $column) {
            $name = "expenses_{$column}_foreign";
            if ($this->hasForeignKey($name)) {
                Schema::table('expenses', fn (Blueprint $t) => $t->dropForeign($name));
            }
        }
    }

    private function isMysql(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }

    /**
     * MySQL/MariaDB only accept a foreign key when both tables are InnoDB and the column
     * has exactly the type of the referenced id (errno 150 otherwise). Columns added by
     * hand on older databases are often INT while ids are BIGINT UNSIGNED, so the column
     * is changed to the id's type. That is safe here: the orphan check has already shown
     * every value is an existing id, so every value fits that type.
     */
    private function alignForMysql(string $column, string $parent, string $name): bool
    {
        foreach (['expenses', $parent] as $table) {
            $engine = DB::selectOne('SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table])->engine ?? null;
            if ($engine !== null && strcasecmp($engine, 'InnoDB') !== 0) {
                $this->warn("{$name}: table {$table} uses the {$engine} engine; foreign keys need InnoDB (ALTER TABLE `{$table}` ENGINE=InnoDB). Key not added.");

                return false;
            }
        }

        $type = fn (string $table, string $col) => DB::selectOne(
            'SELECT COLUMN_TYPE AS type FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $col]
        )->type ?? null;
        // int(11) and int are the same type; only the display width differs.
        $norm = fn (?string $t) => $t === null ? null : strtolower(trim(preg_replace('/^(tinyint|smallint|mediumint|int|integer|bigint)\(\d+\)/i', '$1', $t)));

        $idType = $norm($type($parent, 'id'));
        $colType = $norm($type('expenses', $column));
        if ($idType === null) {
            $this->warn("{$name}: {$parent}.id not found. Key not added.");

            return false;
        }
        if ($colType !== $idType) {
            $this->warn("expenses.{$column}: changing {$colType} to {$idType} to match {$parent}.id.");
            DB::statement("ALTER TABLE `expenses` MODIFY `{$column}` {$idType} NULL");
        }

        return true;
    }

    private function hasForeignKey(string $name): bool
    {
        return collect(Schema::getForeignKeys('expenses'))->contains(fn ($k) => strcasecmp($k['name'], $name) === 0);
    }

    private function hasIndex(string $name): bool
    {
        return collect(Schema::getIndexes('expenses'))->contains(fn ($i) => strcasecmp($i['name'], $name) === 0);
    }

    private function warn(string $message): void
    {
        if (app()->runningInConsole()) {
            fwrite(STDERR, "  WARNING {$message}\n");
        }
    }
};

<?php

namespace App\Support\System;

use App\Models\DataChange;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Direct changes to any table, for the System console. This deliberately skips the app's
 * own rules (balances, ledgers, approval stages are NOT recalculated), so every change:
 *
 *  - needs a reason;
 *  - runs in a transaction and is logged in data_changes with the row before and after;
 *  - can be reverted from the log (an edit put back, an insert removed, a delete restored).
 *
 * Secret columns (passwords, tokens, PINs...) are never shown: they appear as "hidden",
 * are left alone when their box is left empty, and are stored encrypted in the log so a
 * restore puts them back. A value typed into a "password" column is hashed.
 *
 * data_changes (this log) and migrations cannot be changed here. The primary key of an
 * existing row cannot be changed. Tables without a single-column primary key are read-only.
 */
final class DataEditor
{
    public const READ_ONLY_TABLES = ['data_changes', 'migrations'];

    private const SECRET = '/(^|_)(password|passwd|remember_token|token|secret|api_key|pin|pin_hash|two_factor_secret|two_factor_recovery_codes)(_|$)/i';

    private const ENCRYPTED = '__encrypted';

    public function __construct(private readonly User $user)
    {
    }

    /* ------------------------------------------------------------------
     | The schema
     * ------------------------------------------------------------------ */

    /** @return array<string, array{name: string, size: ?int}> tables of the app's database, by name */
    public static function tables(): array
    {
        $schema = Schema::getConnection()->getSchemaBuilder();
        $current = method_exists($schema, 'getCurrentSchemaName') ? $schema->getCurrentSchemaName() : null;
        $tables = [];
        foreach (Schema::getTables($current ?: null) as $t) {
            $tables[$t['name']] = ['name' => $t['name'], 'size' => $t['size'] ?? null];
        }
        ksort($tables);

        return $tables;
    }

    public static function exists(string $table): bool
    {
        return array_key_exists($table, self::tables());
    }

    /** @return array<string, array> column name => schema info (type_name, nullable, default, auto_increment) */
    public static function columns(string $table): array
    {
        $out = [];
        foreach (Schema::getColumns($table) as $c) {
            $out[$c['name']] = $c;
        }

        return $out;
    }

    /** The single-column primary key, or null (then the table is read-only here). */
    public static function primaryKey(string $table): ?string
    {
        foreach (Schema::getIndexes($table) as $index) {
            if ($index['primary'] && count($index['columns']) === 1) {
                return $index['columns'][0];
            }
        }

        return null;
    }

    public static function isEditable(string $table): bool
    {
        return ! in_array($table, self::READ_ONLY_TABLES, true) && self::primaryKey($table) !== null;
    }

    public static function isSecret(string $column): bool
    {
        return (bool) preg_match(self::SECRET, $column);
    }

    /** How a column is edited: text | textarea | number | date | datetime | time | bool */
    public static function inputType(array $column): string
    {
        $type = strtolower($column['type_name'] ?? '');
        $full = strtolower($column['type'] ?? '');

        return match (true) {
            $type === 'tinyint' && str_contains($full, '(1)'), in_array($type, ['bool', 'boolean'], true) => 'bool',
            in_array($type, ['int', 'integer', 'bigint', 'smallint', 'mediumint', 'tinyint', 'decimal', 'numeric', 'float', 'double', 'real'], true) => 'number',
            $type === 'date' => 'date',
            in_array($type, ['datetime', 'timestamp', 'timestamptz'], true) => 'datetime',
            $type === 'time' => 'time',
            in_array($type, ['text', 'mediumtext', 'longtext', 'json', 'jsonb', 'blob', 'longblob'], true) => 'textarea',
            default => 'text',
        };
    }

    /** A cell for the browse table: secrets hidden, long text cut. */
    public static function display(mixed $value, string $column, int $max = 60): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (self::isSecret($column)) {
            return $value === '' ? '' : '•••• hidden';
        }
        $value = (string) $value;

        return mb_strlen($value) > $max ? mb_substr($value, 0, $max) . '…' : $value;
    }

    /* ------------------------------------------------------------------
     | Reading
     * ------------------------------------------------------------------ */

    public static function find(string $table, string $key): ?array
    {
        $pk = self::primaryKey($table);
        if ($pk === null) {
            return null;
        }
        $row = DB::table($table)->where($pk, $key)->first();

        return $row ? (array) $row : null;
    }

    /**
     * The form's values, as the database wants them. f[col] = value, null[col] = 1 for NULL.
     * Secret columns left empty are left out (unchanged); a "password" value is hashed.
     *
     * @return array<string, mixed>
     */
    public static function fromForm(string $table, array $fields, array $nulls, bool $creating): array
    {
        $columns = self::columns($table);
        $pk = self::primaryKey($table);
        $out = [];

        foreach ($columns as $name => $col) {
            if (! $creating && $name === $pk) {
                continue; // the key of an existing row stays
            }
            if ($creating && $name === $pk && ($col['auto_increment'] ?? false) && ($fields[$name] ?? '') === '') {
                continue; // let the database number it
            }
            if (! empty($nulls[$name])) {
                $out[$name] = null;
                continue;
            }
            if (! array_key_exists($name, $fields)) {
                continue;
            }
            $value = $fields[$name];
            if (self::isSecret($name)) {
                if ($value === '' || $value === null) {
                    continue; // unchanged
                }
                if (preg_match('/(^|_)password$/i', $name) && ! preg_match('/^\$2[aby]\$|^\$argon2/', (string) $value)) {
                    $value = Hash::make((string) $value);
                }
            }
            $type = self::inputType($col);
            if ($type === 'datetime' && is_string($value) && $value !== '') {
                $value = str_replace('T', ' ', $value);
                if (strlen($value) === 16) {
                    $value .= ':00';
                }
            }
            if ($creating && $value === '' && ($col['nullable'] || $col['default'] !== null)) {
                continue; // leave it to the database default
            }
            $out[$name] = $value;
        }

        return $out;
    }

    /* ------------------------------------------------------------------
     | Changing
     * ------------------------------------------------------------------ */

    public function update(string $table, string $key, array $values, string $reason): ?DataChange
    {
        $this->guard($table);
        $pk = self::primaryKey($table);

        return DB::transaction(function () use ($table, $key, $values, $reason, $pk) {
            $row = DB::table($table)->where($pk, $key)->lockForUpdate()->first();
            if (! $row) {
                throw ValidationException::withMessages(['row' => "Row $key of $table no longer exists."]);
            }
            $row = (array) $row;

            $changed = [];
            foreach ($values as $col => $value) {
                if (! array_key_exists($col, $row)) {
                    continue;
                }
                if (! self::same($row[$col], $value)) {
                    $changed[$col] = $value;
                }
            }
            if (! $changed) {
                return null;
            }

            DB::table($table)->where($pk, $key)->update($changed);
            $after = (array) DB::table($table)->where($pk, $key)->first();

            return $this->log('update', $table, $key,
                array_intersect_key($row, $changed), array_intersect_key($after, $changed), $reason);
        });
    }

    public function insert(string $table, array $values, string $reason): DataChange
    {
        $this->guard($table);
        $pk = self::primaryKey($table);

        return DB::transaction(function () use ($table, $values, $reason, $pk) {
            if (array_key_exists($pk, $values)) {
                DB::table($table)->insert($values);
                $key = (string) $values[$pk];
            } else {
                $key = (string) DB::table($table)->insertGetId($values, $pk);
            }
            $after = (array) DB::table($table)->where($pk, $key)->first();

            return $this->log('insert', $table, $key, null, $after, $reason);
        });
    }

    public function delete(string $table, string $key, string $reason): DataChange
    {
        $this->guard($table);
        $pk = self::primaryKey($table);

        return DB::transaction(function () use ($table, $key, $reason, $pk) {
            $row = DB::table($table)->where($pk, $key)->lockForUpdate()->first();
            if (! $row) {
                throw ValidationException::withMessages(['row' => "Row $key of $table no longer exists."]);
            }
            DB::table($table)->where($pk, $key)->delete();

            return $this->log('delete', $table, $key, (array) $row, null, $reason);
        });
    }

    /**
     * Undo a logged change: an edit is put back (only if those fields still hold what the
     * edit wrote), an insert is removed, a delete is restored.
     */
    public function revert(DataChange $change, string $reason): DataChange
    {
        if ($change->reverted_by_id) {
            throw ValidationException::withMessages(['change' => "Change #{$change->id} has already been reverted."]);
        }
        if (! in_array($change->action, ['insert', 'update', 'delete'], true) || ! $change->table_name) {
            throw ValidationException::withMessages(['change' => 'Only data changes can be reverted.']);
        }
        $table = $change->table_name;
        if (! self::exists($table)) {
            throw ValidationException::withMessages(['change' => "Table $table no longer exists."]);
        }
        $reason = "Revert of change #{$change->id}: $reason";
        $before = self::reveal($change->before ?? []);
        $after = self::reveal($change->after ?? []);

        $new = DB::transaction(function () use ($change, $table, $reason, $before, $after) {
            $pk = self::primaryKey($table);
            $current = self::find($table, (string) $change->row_key);

            switch ($change->action) {
                case 'update':
                    if (! $current) {
                        throw ValidationException::withMessages(['change' => "Row {$change->row_key} of $table no longer exists."]);
                    }
                    foreach ($after as $col => $value) {
                        if (array_key_exists($col, $current) && ! self::same($current[$col], $value)) {
                            throw ValidationException::withMessages(['change' => "$table.$col has been changed again since; revert the later change first."]);
                        }
                    }
                    $result = $this->update($table, (string) $change->row_key, $before, $reason);
                    if (! $result) {
                        throw ValidationException::withMessages(['change' => 'Nothing to put back.']);
                    }

                    return $result;
                case 'insert':
                    if (! $current) {
                        throw ValidationException::withMessages(['change' => "Row {$change->row_key} of $table is already gone."]);
                    }

                    return $this->delete($table, (string) $change->row_key, $reason);
                default: // delete
                    if ($current) {
                        throw ValidationException::withMessages(['change' => "Row {$change->row_key} of $table exists again; nothing to restore."]);
                    }

                    return $this->insert($table, $before, $reason);
            }
        });

        $new->update(['reverts_id' => $change->id]);
        $change->update(['reverted_by_id' => $new->id]);

        return $new;
    }

    /** A maintenance action, for the same log. */
    public function logMaintenance(string $what, string $reason, array $details = []): DataChange
    {
        return DataChange::create([
            'user_id' => $this->user->id, 'action' => 'maintenance', 'table_name' => null, 'row_key' => $what,
            'before' => null, 'after' => $details ?: null, 'reason' => $reason,
        ]);
    }

    /* ------------------------------------------------------------------ */

    private function guard(string $table): void
    {
        if (! self::exists($table)) {
            throw ValidationException::withMessages(['table' => "There is no table $table."]);
        }
        if (! self::isEditable($table)) {
            throw ValidationException::withMessages(['table' => "$table cannot be changed here."]);
        }
    }

    private function log(string $action, string $table, string $key, ?array $before, ?array $after, string $reason): DataChange
    {
        return DataChange::create([
            'user_id' => $this->user->id, 'action' => $action, 'table_name' => $table, 'row_key' => $key,
            'before' => $before === null ? null : self::conceal($before),
            'after' => $after === null ? null : self::conceal($after),
            'reason' => $reason,
        ]);
    }

    /** Secret columns encrypted for the log. */
    private static function conceal(array $row): array
    {
        foreach ($row as $col => $value) {
            if ($value !== null && self::isSecret($col)) {
                $row[$col] = [self::ENCRYPTED => Crypt::encryptString(json_encode($value))];
            }
        }

        return $row;
    }

    /** The log's values, secrets decrypted (only to write them back). */
    private static function reveal(array $row): array
    {
        foreach ($row as $col => $value) {
            if (is_array($value) && isset($value[self::ENCRYPTED])) {
                $row[$col] = json_decode(Crypt::decryptString($value[self::ENCRYPTED]), true);
            }
        }

        return $row;
    }

    /** For showing a logged value: secrets as "hidden". */
    public static function shown(mixed $value): string
    {
        if (is_array($value) && isset($value[self::ENCRYPTED])) {
            return '•••• hidden';
        }

        return $value === null ? 'NULL' : (string) $value;
    }

    /** Equal as the database would store them ("1" and 1, "2026-01-01 00:00:00" and the same). */
    private static function same(mixed $a, mixed $b): bool
    {
        if ($a === null || $b === null) {
            return $a === $b;
        }

        return (string) $a === (string) $b
            || (is_numeric($a) && is_numeric($b) && (float) $a === (float) $b);
    }
}

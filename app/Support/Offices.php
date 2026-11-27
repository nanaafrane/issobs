<?php

namespace App\Support;

use App\Models\Field;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Field offices, for code that works per office. Nothing here knows any office by id or
 * name, so a new office (or sub-office) shows up everywhere as soon as it is created:
 *
 *   Offices::ordered()          every office, each top-level one followed by its sub-offices
 *   Offices::idsFor($user)      the offices a user works in: theirs and its sub-offices
 *   Offices::split($rows, ...)  rows grouped per office, one group for EVERY office (empty
 *                               ones too), for pages with a card / tab / total per office
 *   Offices::usage($field)      what still belongs to an office (before deleting it)
 */
final class Offices
{
    /** @var Collection<int, Field>|null */
    private static ?Collection $ordered = null;

    /** Every office: top-level ones by id, each followed by its sub-offices. */
    public static function ordered(): Collection
    {
        if (self::$ordered !== null) {
            return self::$ordered;
        }

        $all = Field::orderBy('id')->get();
        $byParent = $all->groupBy(fn (Field $f) => (int) $f->parent_field_id);
        $out = collect();
        foreach ($all->whereNull('parent_field_id') as $top) {
            $out->push($top);
            foreach ($byParent->get((int) $top->id, collect()) as $child) {
                $out->push($child);
            }
        }
        // Sub-offices whose parent is gone still appear.
        foreach ($all as $f) {
            if (! $out->contains('id', $f->id)) {
                $out->push($f);
            }
        }

        return self::$ordered = new \Illuminate\Database\Eloquent\Collection($out->values()->all());
    }

    /** Forget the cached list (after an office is added, renamed or moved). */
    public static function flush(): void
    {
        self::$ordered = null;
    }

    /** @return int[] the user's office and its sub-offices; [] if they have none */
    public static function idsFor(?User $user): array
    {
        return Field::managedIds($user?->field_id ? (int) $user->field_id : null);
    }

    /**
     * One group per office (every office, in order), each with its rows:
     * {id, name, label (UPPER CASE), field, rows}. $fieldOf gives a row's office id:
     * a column / dotted path ("field_id", "client.field_id") or a closure.
     *
     * @param  iterable  $rows
     * @return Collection<int, object>
     */
    public static function split(iterable $rows, string|\Closure $fieldOf = 'client.field_id', ?array $only = null): Collection
    {
        $rows = collect($rows);
        $key = is_string($fieldOf) ? fn ($row) => data_get($row, $fieldOf) : $fieldOf;
        $grouped = $rows->groupBy(fn ($row) => (int) $key($row));

        return self::ordered()
            ->when($only !== null, fn ($c) => $c->whereIn('id', $only))
            ->map(fn (Field $f) => (object) [
                'id' => (int) $f->id,
                'name' => $f->name,
                'label' => mb_strtoupper($f->name),
                'field' => $f,
                'rows' => $grouped->get((int) $f->id, collect())->values(),
            ])->values();
    }

    /**
     * What still points at an office: table => rows, for every table with a field_id
     * column (users, clients, employees, salaries, ...). Empty = safe to delete.
     *
     * @return array<string, int>
     */
    public static function usage(Field $field): array
    {
        $out = [];
        foreach (Schema::getTables(Schema::getConnection()->getSchemaBuilder()->getCurrentSchemaName() ?: null) as $t) {
            $table = $t['name'];
            if ($table === 'fields' || ! Schema::hasColumn($table, 'field_id')) {
                continue;
            }
            $n = DB::table($table)->where('field_id', $field->id)->count();
            if ($n > 0) {
                $out[$table] = $n;
            }
        }
        $children = Field::where('parent_field_id', $field->id)->count();
        if ($children) {
            $out['sub-offices'] = $children;
        }

        return $out;
    }
}

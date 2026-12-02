<?php

namespace App\Support\Imports\Importers;

use App\Models\DataImport;
use App\Models\Field;
use App\Models\User;
use App\Support\Imports\Sheets\Column;
use App\Support\Imports\SpreadsheetImporter;
use App\Support\Offices;

/**
 * Field offices and sub-offices (same rules as Field offices › Add). A sub-office's parent
 * can be an office already in ISSOBS or one on an earlier row of the same file.
 * Which bank account an office pays into is set by the Banks import.
 */
class FieldOfficesImporter extends SpreadsheetImporter
{
    public function type(): string
    {
        return 'field_offices';
    }

    public function existingCount(): int
    {
        return Field::count();
    }

    public function noun(): array
    {
        return ['office', 'offices'];
    }

    public function label(): string
    {
        return 'Field offices';
    }

    public function description(): string
    {
        return 'Offices and sub-offices. Clients, staff, cash and reports are grouped by them.';
    }

    public function sheetName(): string
    {
        return 'Offices';
    }

    public function maxRows(): int
    {
        return 200;
    }

    public function columns(): array
    {
        return [
            new Column('name', 'Office name', true, 'text', 28, 'A unique name, e.g. "Accra Head Office" or "Tema".', 'Tema'),
            new Column('parent', 'Part of office', false, 'list:Offices', 26,
                'Only for a sub-office: the office it belongs to. It can be an office on an earlier row of this file. Sub-offices are one level deep.', 'Accra Head Office'),
            new Column('number', 'Office phone', false, 'text', 18, 'Printed on invoices and receipts next to the company phone.', '0302 000 000'),
        ];
    }

    protected function uniqueKeys(): array
    {
        return ['name'];
    }

    protected function lists(User $user): array
    {
        return ['Offices' => Field::whereNull('parent_field_id')->orderBy('name')->pluck('name')->all()];
    }

    protected function rules(): array
    {
        return [
            ['-  Office names must not already exist in ISSOBS or repeat in this file.', null],
            ['-  A sub-office\'s parent must be a main office (not itself a sub-office), above it in the file or already in ISSOBS.', null],
        ];
    }

    protected function checkRows(array $rows, User $user): array
    {
        $existing = Field::get(['id', 'name', 'parent_field_id']);
        $existingNames = $existing->mapWithKeys(fn ($f) => [self::key($f->name) => $f])->all();
        $topLevel = $existing->whereNull('parent_field_id')->pluck('name', 'id')->all();
        $seen = [];            // key => ['row' => n, 'top' => bool] for rows above
        $results = [];

        foreach ($rows as $row => $v) {
            $e = [];
            $name = $v['name'];
            $k = self::key($name);
            if ($name === null) {
                $e[] = 'Office name is required.';
            } elseif (mb_strlen($name) > 100) {
                $e[] = 'Office name is longer than 100 characters.';
            } elseif (isset($existingNames[$k])) {
                $e[] = "Office \"$name\" already exists in ISSOBS.";
            } elseif (isset($seen[$k])) {
                $e[] = "Office \"$name\" is also on row {$seen[$k]['row']}.";
            }
            if ($v['number'] !== null && mb_strlen($v['number']) > 60) {
                $e[] = 'Office phone is longer than 60 characters.';
            }

            $parentId = null;
            $parentRow = null;
            if ($v['parent'] !== null) {
                $pk = self::key($v['parent']);
                [$parentId, $suggestion] = self::lookup($v['parent'], $topLevel);
                if ($parentId === null && isset($seen[$pk])) {
                    if ($seen[$pk]['top']) {
                        $parentRow = $seen[$pk]['row'];
                    } else {
                        $e[] = "\"{$v['parent']}\" is itself a sub-office; sub-offices are one level deep.";
                    }
                } elseif ($parentId === null) {
                    $e[] = isset($existingNames[$pk])
                        ? "\"{$v['parent']}\" is itself a sub-office; sub-offices are one level deep."
                        : self::notFound('Office', $v['parent'], $suggestion) . ' Put it on an earlier row, or import it first.';
                }
                if ($pk === $k) {
                    $e[] = 'An office cannot be part of itself.';
                }
            }

            if ($name !== null && ! isset($seen[$k])) {
                $seen[$k] = ['row' => $row, 'top' => $v['parent'] === null];
            }
            $results[$row] = ['row' => $row, 'errors' => $e, 'warnings' => [], 'name' => $name, 'parent_id' => $parentId, 'parent_row' => $parentRow, 'number' => $v['number']];
        }

        // A sub-office whose parent row has errors cannot be saved either.
        foreach ($results as $row => &$r) {
            if ($r['parent_row'] !== null && $results[$r['parent_row']]['errors']) {
                $r['errors'][] = "Its office (row {$r['parent_row']}) has errors; fix that row first.";
            }
        }

        return $results;
    }

    /** @var array<int, int> spreadsheet row => office id, for sub-offices on later rows */
    private array $savedRows = [];

    public function save(array $result, User $user, DataImport $import): int
    {
        $field = new Field();
        $field->name = trim($result['name']);
        $field->parent_field_id = $result['parent_id'] ?? ($result['parent_row'] !== null ? $this->savedRows[$result['parent_row']] : null);
        $field->number = $result['number'];
        $field->user_id = $user->id;
        $field->save();
        Offices::flush();

        return $this->savedRows[$result['row']] = $field->id;
    }
}

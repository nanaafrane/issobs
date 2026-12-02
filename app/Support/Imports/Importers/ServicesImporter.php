<?php

namespace App\Support\Imports\Importers;

use App\Models\DataImport;
use App\Models\Service;
use App\Models\User;
use App\Support\Imports\Sheets\Column;
use App\Support\Imports\SpreadsheetImporter;

/** The services the company invoices (same as Services › Add). */
class ServicesImporter extends SpreadsheetImporter
{
    public function type(): string
    {
        return 'services';
    }

    public function existingCount(): int
    {
        return Service::count();
    }

    public function noun(): array
    {
        return ['service', 'services'];
    }

    public function label(): string
    {
        return 'Services';
    }

    public function description(): string
    {
        return 'What the company invoices for: guarding, patrols, dog units, alarm response...';
    }

    public function maxRows(): int
    {
        return 100;
    }

    public function columns(): array
    {
        return [
            new Column('name', 'Service name', true, 'text', 30, 'As it should read on invoices.', 'Static guarding'),
            new Column('counts_as_guards', 'Counts as guards', false, 'yesno', 16,
                'Yes = the quantity on an invoice line is a number of guards (used in guard-count reports). Blank = No.', 'Yes'),
        ];
    }

    protected function uniqueKeys(): array
    {
        return ['name'];
    }

    protected function rules(): array
    {
        return [['-  Service names must not already exist in ISSOBS or repeat in this file.', null]];
    }

    protected function checkRows(array $rows, User $user): array
    {
        $existing = Service::pluck('name')->mapWithKeys(fn ($n) => [self::key($n) => true])->all();
        $seen = [];
        $results = [];
        foreach ($rows as $row => $v) {
            $e = [];
            $k = self::key($v['name']);
            if ($v['name'] === null) {
                $e[] = 'Service name is required.';
            } elseif (mb_strlen($v['name']) > 255) {
                $e[] = 'Service name is too long.';
            } elseif (isset($existing[$k])) {
                $e[] = "Service \"{$v['name']}\" already exists in ISSOBS.";
            } elseif (isset($seen[$k])) {
                $e[] = "Service \"{$v['name']}\" is also on row {$seen[$k]}.";
            }
            if (! self::isYesNo($v['counts_as_guards'])) {
                $e[] = 'Counts as guards must be Yes or No.';
            }
            if ($v['name'] !== null) {
                $seen[$k] ??= $row;
            }
            $results[$row] = ['row' => $row, 'errors' => $e, 'warnings' => [], 'name' => $v['name'], 'counts_as_guards' => (bool) self::yesNo($v['counts_as_guards'])];
        }

        return $results;
    }

    public function save(array $result, User $user, DataImport $import): int
    {
        $service = new Service();
        $service->name = trim($result['name']);
        $service->counts_as_guards = $result['counts_as_guards'];
        $service->user_id = $user->id;
        $service->save();

        return $service->id;
    }
}

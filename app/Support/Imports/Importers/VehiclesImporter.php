<?php

namespace App\Support\Imports\Importers;

use App\Models\DataImport;
use App\Models\employee;
use App\Models\Field;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Company;
use App\Support\Imports\Sheets\Column;
use App\Support\Imports\SpreadsheetImporter;

/** The fleet, with each vehicle's odometer at the cut-over date (same as Fleet › Vehicles › Add). */
class VehiclesImporter extends SpreadsheetImporter
{
    public function type(): string
    {
        return 'vehicles';
    }

    public function noun(): array
    {
        return ['vehicle', 'vehicles'];
    }

    public function label(): string
    {
        return 'Vehicles';
    }

    public function description(): string
    {
        return 'The fleet: registration, office, driver and the odometer reading at the cut-over date.';
    }

    public function maxRows(): int
    {
        return 300;
    }

    public function existingCount(): int
    {
        return Vehicle::count();
    }

    public function dependsOn(): array
    {
        return ['field_offices' => 'Each vehicle belongs to an office.'];
    }

    public function columns(): array
    {
        return [
            new Column('reg_no', 'Registration no.', true, 'text', 15, 'As on the number plate. A registration that differs only in spaces or dashes from one already in ISSOBS is treated as the same vehicle.', 'GR 1234-22'),
            new Column('name', 'Name', false, 'text', 20, 'How people call it, e.g. "Patrol pick-up 1".', 'Patrol pick-up 1'),
            new Column('kind', 'Type', true, 'list:VehicleKinds', 16, implode(', ', Vehicle::KINDS) . '.', 'Pick-up'),
            new Column('fuel_type', 'Fuel', true, 'list:FuelTypes', 14, implode(', ', Vehicle::FUEL_TYPES) . '.', 'Diesel'),
            new Column('office', 'Office', true, 'list:Offices', 20, 'The office it belongs to.', 'Tema'),
            new Column('driver', 'Driver employee no.', false, 'text', 16, 'The employee number of its driver or rider (their role must be Driver or Rider).', ''),
            new Column('driver_name', 'Driver name', false, 'text', 20, 'When the driver is not an employee in ISSOBS.', ''),
            new Column('tank_litres', 'Tank (litres)', false, 'number', 12, 'Fuel tank size.', '80'),
            new Column('opening_odometer', 'Odometer at cut-over (km)', false, 'number', 16, 'The reading at the cut-over date: fuel and maintenance distances start from it.', '145230'),
            new Column('status', 'Status', false, 'list:VehicleStatuses', 16, implode(', ', Vehicle::STATUSES) . '. Blank = In use.', 'In use'),
            new Column('notes', 'Notes', false, 'text', 30, '', ''),
        ];
    }

    protected function uniqueKeys(): array
    {
        return ['reg_no'];
    }

    protected function lists(User $user): array
    {
        return [
            'VehicleKinds' => array_values(Vehicle::KINDS),
            'FuelTypes' => array_values(Vehicle::FUEL_TYPES),
            'VehicleStatuses' => array_values(Vehicle::STATUSES),
            'Offices' => Field::orderBy('name')->pluck('name')->all(),
        ];
    }

    protected function rules(): array
    {
        return [['-  Registration numbers must not already be in ISSOBS or repeat in this file.', null]];
    }

    public function previewKeys(): array
    {
        return ['reg_no', 'name', 'kind', 'office', 'driver', 'opening_odometer'];
    }

    protected function checkRows(array $rows, User $user): array
    {
        // Compared on letters and digits only: "GR 1234-22" and "GR1234 22" are the same plate.
        $plate = fn (?string $r) => preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $r));
        $existing = Vehicle::pluck('reg_no')->mapWithKeys(fn ($r) => [$plate($r) => $r])->all();
        $offices = Field::pluck('name', 'id')->all();
        $choices = fn (array $map) => collect($map)->flatMap(fn ($label, $key) => [self::key($label) => $key, self::key($key) => $key])->all();
        $kinds = $choices(Vehicle::KINDS);
        $fuels = $choices(Vehicle::FUEL_TYPES);
        $statuses = $choices(Vehicle::STATUSES);
        $drivers = employee::drivers()->pluck('id')->flip()->all();
        $seen = [];
        $results = [];

        foreach ($rows as $row => $v) {
            $e = [];
            $reg = Vehicle::normaliseReg($v['reg_no']);
            if ($v['reg_no'] === null) {
                $e[] = 'Registration no. is required.';
            } elseif (mb_strlen($reg) > 30) {
                $e[] = 'Registration no. is longer than 30 characters.';
            } elseif (isset($existing[$plate($reg)])) {
                $e[] = "$reg is already in the fleet (as {$existing[$plate($reg)]}).";
            } elseif (isset($seen[$plate($reg)])) {
                $e[] = "$reg is also on row {$seen[$plate($reg)]}.";
            }
            if ($v['reg_no'] !== null) {
                $seen[$plate($reg)] ??= $row;
            }

            $pick = function (?string $value, array $map, string $label, array $all, bool $required) use (&$e) {
                if ($value === null) {
                    if ($required) {
                        $e[] = "$label is required.";
                    }

                    return null;
                }
                $key = $map[self::key($value)] ?? null;
                if ($key === null) {
                    $e[] = "$label \"$value\" is not one of: " . implode(', ', $all) . '.';
                }

                return $key;
            };
            $kind = $pick($v['kind'], $kinds, 'Type', Vehicle::KINDS, true);
            $fuel = $pick($v['fuel_type'], $fuels, 'Fuel', Vehicle::FUEL_TYPES, true);
            $status = $pick($v['status'], $statuses, 'Status', Vehicle::STATUSES, false) ?? 'active';

            [$fieldId, $suggestion] = self::lookup($v['office'], $offices);
            if ($v['office'] === null) {
                $e[] = 'Office is required.';
            } elseif ($fieldId === null) {
                $e[] = self::notFound('Office', $v['office'], $suggestion);
            }

            $driverId = null;
            if ($v['driver'] !== null) {
                $driverId = Company::idFrom($v['driver'], 'employee');
                if ($driverId === null || ! isset($drivers[$driverId])) {
                    $e[] = "Driver \"{$v['driver']}\" is not an employee whose role is Driver or Rider. Use the Driver name column instead.";
                    $driverId = null;
                }
            }
            foreach (['tank_litres' => [2000, 'Tank'], 'opening_odometer' => [9999999, 'Odometer']] as $key => [$max, $label]) {
                $n = self::whole($v[$key]);
                if ($n === false || ($n !== null && $n > $max)) {
                    $e[] = "$label must be a whole number up to " . number_format($max) . '.';
                }
            }
            foreach (['name' => 120, 'driver_name' => 120, 'notes' => 500] as $key => $max) {
                if ($v[$key] !== null && mb_strlen($v[$key]) > $max) {
                    $e[] = "{$key} is too long.";
                }
            }

            $results[$row] = ['row' => $row, 'errors' => $e, 'warnings' => [], 'data' => [
                'reg_no' => $reg, 'name' => $v['name'], 'kind' => $kind, 'fuel_type' => $fuel, 'field_id' => $fieldId,
                'driver_employee_id' => $driverId, 'driver_name' => $driverId ? null : $v['driver_name'],
                'tank_litres' => is_int(self::whole($v['tank_litres'])) ? self::whole($v['tank_litres']) : null,
                'opening_odometer' => is_int(self::whole($v['opening_odometer'])) ? self::whole($v['opening_odometer']) : null,
                'status' => $status, 'notes' => $v['notes'],
            ]];
        }

        return $results;
    }

    public function save(array $result, User $user, DataImport $import): int
    {
        return Vehicle::create($result['data'] + ['user_id' => $user->id])->id;
    }
}

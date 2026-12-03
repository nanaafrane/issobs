<?php

namespace App\Http\Controllers\Concerns;

use App\Support\Offices;
use Illuminate\Support\Facades\Auth;

/**
 * For pages with a card / tab / total per office: every office, so a new office appears
 * without code changes (App\Support\Offices). Used by the receipt and invoice dashboards.
 */
trait OfficeGroups
{
    /**
     * $offices: one group per office ({id, name, label, rows} + one property per $figures entry,
     * name => fn ($rows) => value). $mine: the same for the user's office and its sub-offices
     * together (null for whoever sees every office in $module).
     *
     * @param  iterable  $records  with an office id at $fieldOf (default: client.field_id)
     */
    protected function officeGroups($records, array $figures, string $fieldOf = 'client.field_id', string $module = 'invoices'): array
    {
        $records = collect($records);
        $withFigures = function ($group) use ($figures) {
            foreach ($figures as $name => $fn) {
                $group->{$name} = $fn($group->rows);
            }

            return $group;
        };
        $offices = Offices::split($records, $fieldOf)->map($withFigures);

        $user = Auth::user();
        $mine = null;
        if ($user && ! $user->seesEveryOffice($module)) {
            $ids = Offices::idsFor($user);
            $mine = $withFigures((object) [
                'id' => (int) $user->field_id,
                'name' => $user->field?->name ?? 'My office',
                'label' => mb_strtoupper($user->field?->name ?? 'My office'),
                'rows' => $records->filter(fn ($r) => in_array((int) data_get($r, $fieldOf), $ids, true))->values(),
            ]);
        }

        return compact('offices', 'mine');
    }

    /** officeGroups() for another module's "every office" rule. */
    protected function officeGroupsFor(string $module, $records, array $figures, string $fieldOf = 'client.field_id'): array
    {
        return $this->officeGroups($records, $figures, $fieldOf, $module);
    }
}

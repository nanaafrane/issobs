<?php

namespace App\Support\Imports\Sheets;

use App\Exports\EmployeeUpload\ListsSheet;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * An import template: Instructions, the sheet to fill in, and the Lists its dropdowns
 * pick from (only values that exist in this company's ISSOBS).
 */
class TemplateExport implements WithMultipleSheets
{
    use Exportable;

    /**
     * @param Column[]                $columns
     * @param array<string, string[]> $lists        list name => values
     * @param list<array{0: string, 1: ?string}> $instructions lines ([text, 'h'] = heading)
     * @param list<string>            $uniqueKeys   column keys that must not repeat in the file
     */
    public function __construct(
        private string $title,
        private string $sheetName,
        private array $columns,
        private array $lists,
        private array $instructions,
        private int $maxRows,
        private array $uniqueKeys = [],
    ) {
    }

    public function sheets(): array
    {
        $lists = $this->lists;
        foreach ($this->columns as $column) {
            if ($column->kind === 'yesno') {
                $lists['YesNo'] = ['Yes', 'No'];
            }
        }

        $sheets = [
            new InstructionsSheet($this->title, $this->instructions, $this->columns),
            new DataSheet($this->sheetName, $this->columns, $this->maxRows, $this->uniqueKeys),
        ];
        if ($lists) {
            // Every list needs at least one cell for its named range.
            $sheets[] = new ListsSheet(array_map(fn ($values) => $values ?: [''], $lists));
        }

        return $sheets;
    }
}

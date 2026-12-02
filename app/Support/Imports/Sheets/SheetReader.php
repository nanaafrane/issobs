<?php

namespace App\Support\Imports\Sheets;

use App\Imports\EmployeeUploadImport;
use Maatwebsite\Excel\HeadingRowImport;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Reads a filled-in template (or a hand-made sheet with the same headers) into rows of
 * column key => trimmed text, keyed by spreadsheet row number. Dates come back as
 * Y-m-d, whole numbers typed into text columns lose their ".0".
 */
final class SheetReader
{
    /**
     * @param Column[] $columns
     * @return array{rows: array<int, array<string, ?string>>, error: ?string}
     */
    public static function read(string $path, ?string $disk, array $columns, string $what, int $maxRows): array
    {
        $byKey = [];
        foreach ($columns as $c) {
            $byKey[$c->key] = $c;
        }
        $slugToKey = array_combine(HeadingRowFormatter::format(array_map(fn (Column $c) => $c->header, $columns)), array_keys($byKey));
        $required = array_keys(array_filter($byKey, fn (Column $c) => $c->required));
        $enough = max(1, min(3, count($required)));

        $best = null;
        try {
            foreach ([2, 1, 3] as $headingRow) {      // 2 = the template; 1/3 = hand-made files
                foreach ((new EmployeeUploadImport($headingRow))->toCollection($path, $disk) as $sheet) {
                    $first = $sheet->first();
                    if (! $first) {
                        // Headers only, no rows yet: still the right sheet if the headers match.
                        $first = collect(array_fill_keys(array_keys($slugToKey), null))->only(self::headings($path, $disk, $headingRow));
                    }
                    $matched = array_intersect_key($slugToKey, $first->toArray());
                    if (count($matched) >= $enough && (! $best || count($matched) > count($best['map']))) {
                        $best = ['map' => $matched, 'rows' => $sheet, 'heading' => $headingRow];
                    }
                }
                if ($best) {
                    break;
                }
            }
        } catch (\Throwable $e) {
            return ['rows' => [], 'error' => 'The file could not be read. Upload the .xlsx template.'];
        }

        if (! $best) {
            return ['rows' => [], 'error' => "This is not the $what template: its column headers were not found."];
        }
        $missing = array_diff($required, $best['map']);
        if ($missing) {
            return ['rows' => [], 'error' => 'Required columns are missing: ' . implode(', ', array_map(fn ($k) => $byKey[$k]->header, $missing)) . '.'];
        }

        $rows = [];
        foreach ($best['rows'] as $index => $row) {
            $values = array_fill_keys(array_keys($byKey), null);
            $any = false;
            foreach ($best['map'] as $slug => $key) {
                $v = $row[$slug] ?? null;
                $kind = $byKey[$key]->kind;
                if ($kind === 'date' && is_numeric($v)) {
                    $v = ExcelDate::excelToDateTimeObject((float) $v)->format('Y-m-d');
                } elseif ($kind !== 'money' && (is_int($v) || (is_float($v) && floor($v) == $v))) {
                    $v = sprintf('%.0f', $v);
                }
                $v = $v === null ? null : trim((string) $v);
                $values[$key] = $v === '' ? null : $v;
                $any = $any || $values[$key] !== null;
            }
            if ($any) {
                $rows[$best['heading'] + 1 + $index] = $values;
            }
        }

        if (! $rows) {
            return ['rows' => [], 'error' => 'The file has no rows filled in. Fill in the template from row 3.'];
        }
        if (count($rows) > $maxRows) {
            return ['rows' => [], 'error' => 'The file has ' . count($rows) . ' rows. The limit is ' . $maxRows . ' per upload.'];
        }

        return ['rows' => $rows, 'error' => null];
    }

    private static function headings(string $path, ?string $disk, int $headingRow): array
    {
        try {
            return array_filter((new HeadingRowImport($headingRow))->toArray($path, $disk)[0][0] ?? []);
        } catch (\Throwable) {
            return [];
        }
    }
}

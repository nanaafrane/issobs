<?php

namespace App\Support\Imports;

use App\Models\DataImport;
use App\Models\User;
use App\Support\Access\Access;
use App\Support\Imports\Sheets\Column;
use App\Support\Imports\Sheets\ErrorReportExport;
use App\Support\Imports\Sheets\SheetReader;
use App\Support\Imports\Sheets\TemplateExport;
use Illuminate\Support\Str;

/**
 * Base for the Company setup imports (offices, banks, services, clients ...): one template
 * built from column definitions, the shared reader and error report, value parsing, and
 * the screen's labels. A subclass declares its columns and lists, checks rows and saves one.
 */
abstract class SpreadsheetImporter implements Importer
{
    /** Shown on the import page and in the list of imports. */
    abstract public function label(): string;

    abstract public function description(): string;

    /** @return Column[] */
    abstract public function columns(): array;

    /**
     * Check every row (nothing saved). Return results keyed by row: row, errors, warnings,
     * and whatever save() needs.
     */
    abstract protected function checkRows(array $rows, User $user): array;

    /** @return array<string, string[]> list name => values for the dropdowns */
    protected function lists(User $user): array
    {
        return [];
    }

    /** @return list<array{0: string, 1: ?string}> extra lines for the Instructions sheet */
    protected function rules(): array
    {
        return [];
    }

    /** Column keys that must not repeat inside the file. */
    protected function uniqueKeys(): array
    {
        return [];
    }

    public function maxRows(): int
    {
        return 1000;
    }

    /** How many of these are already in ISSOBS (typed in, or imported). */
    abstract public function existingCount(): int;

    /** Imports that should be done first: type => why. */
    public function dependsOn(): array
    {
        return [];
    }

    /**
     * Extra choices on the upload form, kept on the upload (DataImport::option()).
     *
     * @return list<array{name: string, label: string, help?: string}> tick boxes
     */
    public function options(): array
    {
        return [];
    }

    /** Column keys shown in the preview table (default: the first six). */
    public function previewKeys(): array
    {
        return array_slice(array_map(fn (Column $c) => $c->key, $this->columns()), 0, 6);
    }

    public function sheetName(): string
    {
        return Str::headline($this->type());
    }

    /* ----------------------------------------------------------------- Importer */

    public function refusal(User $user): ?string
    {
        if (! Access::for($user)->allows('setup.import')) {
            return 'Only the Finance Manager can import company data.';
        }
        if ($this instanceof OpeningBalance && \App\Support\GoLive::isLive()) {
            return 'The company went live on ' . \App\Support\GoLive::liveSince()->format('j M Y')
                . ': opening balances are locked. Correct them with the normal screens (a receipt, an adjustment, a creditor entry).';
        }

        return null;
    }

    public function optionRules(User $user): array
    {
        $rules = $this instanceof HasControlTotal ? ['expected_total' => ['nullable', 'numeric', 'min:-999999999', 'max:999999999']] : [];
        foreach ($this->options() as $option) {
            $rules[$option['name']] = ['nullable', 'boolean'];
        }

        return [$rules, []];
    }

    public function template(User $user): object
    {
        [$singular, $plural] = $this->noun();
        $lines = array_merge([
            ['How to use', 'h'],
            ["1.  Fill in the \"{$this->sheetName()}\" sheet, one {$singular} per row, starting at row 3.", null],
            ['2.  Red column headers are required. Hover over a header, or see the list below, for what it expects.', null],
            ['3.  Pick from the dropdowns where there is one: they list what already exists in ISSOBS.', null],
            ['4.  Watch the grey "Row check" column: every filled row should say OK.', null],
            ["5.  In ISSOBS go to Company setup › Import data › {$this->label()}, choose this file, then Preview. Nothing is saved until you confirm.", null],
            ['', null],
        ], $this->rules() ? array_merge([['Rules checked on upload', 'h']], $this->rules()) : []);

        return new TemplateExport(
            'ISSOBS import: ' . $this->label(), $this->sheetName(), $this->columns(), $this->lists($user),
            $lines, $this->maxRows(), $this->uniqueKeys(),
        );
    }

    public function templateName(): string
    {
        return 'ISSOBS_' . Str::studly($this->type()) . '_Template.xlsx';
    }

    public function read(string $path, string $disk): array
    {
        return SheetReader::read($path, $disk, $this->columns(), Str::lower($this->label()), $this->maxRows());
    }

    public function check(array $rows, User $user, DataImport $import): array
    {
        $results = $this->checkRows($rows, $user);
        foreach ($results as $row => &$result) {
            // What the preview shows: the cells as typed, or what a cell was matched to (e.g. the client a code found).
            $result['values'] = array_merge($rows[$row] ?? [], array_filter($result['display'] ?? [], fn ($v) => $v !== null));
            $result['warnings'] ??= [];
        }

        return ['results' => $results];
    }

    public function errorReport(array $rows, array $results): object
    {
        return new ErrorReportExport($this->sheetName(), $this->columns(), $rows, $results);
    }

    /* ----------------------------------------------------------- value parsing */

    /** "12,500.00", "GHS 12500", "₵12 500" -> 12500.0; null when blank; false when not a number. */
    protected static function money(?string $value): float|false|null
    {
        if ($value === null) {
            return null;
        }
        $clean = preg_replace('/(?i)gh[s¢₵]|[₵¢,\s]/u', '', $value);
        if ($clean !== '' && preg_match('/^\((.*)\)$/', $clean, $m)) {
            $clean = '-' . $m[1];   // (1,000.00) = -1000
        }

        return is_numeric($clean) ? round((float) $clean, 2) : false;
    }

    /** A whole number of 0 or more; null when blank; false when not one. */
    protected static function whole(?string $value): int|false|null
    {
        if ($value === null) {
            return null;
        }

        return preg_match('/^\d+$/', $value) ? (int) $value : false;
    }

    /** 31/12/2026, 2026-12-31, 31-12-2026, 31.12.2026 -> 2026-12-31; null when blank; false when not a date. */
    protected static function date(?string $value): string|false|null
    {
        if ($value === null) {
            return null;
        }
        foreach (['Y-m-d', 'd/m/Y', 'j/n/Y', 'd-m-Y', 'd.m.Y', 'Y/m/d'] as $format) {
            $d = \DateTime::createFromFormat('!' . $format, $value);
            $problems = \DateTime::getLastErrors();
            if ($d && ! ($problems && ($problems['warning_count'] || $problems['error_count']))) {
                $year = (int) $d->format('Y');

                return ($year >= 1990 && $year <= 2100) ? $d->format('Y-m-d') : false;
            }
        }

        return false;
    }

    /**
     * "Aug 2026", "August 2026", "08/2026", "2026-08", "2026-08-15", "15/08/2026" or an Excel
     * date -> "2026-08-01"; null when blank; false when not a month.
     */
    protected static function month(?string $value): string|false|null
    {
        if ($value === null) {
            return null;
        }
        $v = trim($value);
        if (preg_match('/^\d{5}$/', $v)) {   // an Excel date serial
            return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $v)->format('Y-m-01');
        }
        if (preg_match('/^(\d{1,2})[\/.-](\d{4})$/', $v, $m) && $m[1] >= 1 && $m[1] <= 12) {
            return sprintf('%04d-%02d-01', $m[2], $m[1]);
        }
        if (preg_match('/^(\d{4})[\/.-](\d{1,2})$/', $v, $m) && $m[2] >= 1 && $m[2] <= 12) {
            return sprintf('%04d-%02d-01', $m[1], $m[2]);
        }
        if (preg_match('/^([A-Za-z]{3,9})[\s,.-]+(\d{2}|\d{4})$/', $v, $m)) {
            $d = \DateTime::createFromFormat('!M Y', substr($m[1], 0, 3) . ' ' . (strlen($m[2]) === 2 ? '20' . $m[2] : $m[2]));
            if ($d && in_array(strtolower($m[1]), array_map('strtolower', [$d->format('M'), $d->format('F'), 'sept']), true)) {
                return $d->format('Y-m-01');
            }

            return false;
        }
        $date = self::date($v);

        return is_string($date) ? substr($date, 0, 7) . '-01' : ($date === null ? null : false);
    }

    /** Yes/No/Y/N/1/0/True/False -> bool; null when blank. */
    protected static function yesNo(?string $value): ?bool
    {
        if ($value === null) {
            return null;
        }

        return in_array(Str::lower($value), ['yes', 'y', '1', 'true'], true);
    }

    protected static function isYesNo(?string $value): bool
    {
        return $value === null || in_array(Str::lower($value), ['yes', 'y', '1', 'true', 'no', 'n', '0', 'false'], true);
    }

    /** Lower case, single spaces, no punctuation: "ECOBANK - Spintex" == "ecobank spintex". */
    protected static function key(?string $value): string
    {
        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^\p{L}\p{N}]+/u', ' ', Str::lower((string) $value))));
    }

    /**
     * Find $value among $options (key => label) by name, any case and punctuation.
     * Returns [key|null, suggestion|null]: the suggestion is the closest label when not found.
     */
    protected static function lookup(?string $value, array $options): array
    {
        if ($value === null) {
            return [null, null];
        }
        $wanted = self::key($value);
        $best = null;
        $bestScore = PHP_INT_MAX;
        foreach ($options as $id => $label) {
            $k = self::key($label);
            if ($k === $wanted || (string) $id === trim($value)) {
                return [$id, null];
            }
            $score = levenshtein(substr($k, 0, 255), substr($wanted, 0, 255));
            if ($score < $bestScore) {
                [$best, $bestScore] = [$label, $score];
            }
        }
        $close = $best !== null && $bestScore <= max(2, (int) (strlen($wanted) / 4));

        return [null, $close ? $best : null];
    }

    /** "X not found" with a "did you mean" when one is close. */
    protected static function notFound(string $what, string $value, ?string $suggestion): string
    {
        return "$what \"$value\" not found." . ($suggestion ? " Did you mean \"$suggestion\"?" : '');
    }
}

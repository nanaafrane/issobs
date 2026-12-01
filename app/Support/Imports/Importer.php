<?php

namespace App\Support\Imports;

use App\Models\DataImport;
use App\Models\User;

/**
 * One kind of Excel upload (employees, clients, opening invoices ...). The ImportRunner
 * does the parts every kind shares: storing the file, the upload record, the preview
 * counts, the all-or-nothing confirm, re-checking every row at confirm time, and the
 * error report of skipped rows. An importer only knows its own template and rows.
 *
 * Add a kind: implement this, then list it in config/imports.php.
 */
interface Importer
{
    /** Stored in data_imports.type, e.g. "employees". */
    public function type(): string;

    /** What one row is, for messages: [singular, plural], e.g. ['employee', 'employees']. */
    public function noun(): array;

    /** Why this user cannot use the upload, or null when they can. */
    public function refusal(User $user): ?string;

    /**
     * Validation rules for the upload form's own fields (besides the file). The values
     * are kept on the upload (DataImport::option()).
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>} [rules, messages]
     */
    public function optionRules(User $user): array;

    /** The template this user should fill in (an export with download()). */
    public function template(User $user): object;

    public function templateName(): string;

    /**
     * Read the uploaded file.
     *
     * @return array{rows: array<int, array<string, mixed>>, error: ?string}
     *   rows keyed by spreadsheet row number
     */
    public function read(string $path, string $disk): array;

    /**
     * Check every row; nothing is saved. Each result has at least row, errors and warnings;
     * rows without errors are saved on confirm. Run again at confirm time.
     *
     * @return array{results: array<int, array{row: int, errors: list<string>, warnings: list<string>}>, summary?: array<string, mixed>}
     */
    public function check(array $rows, User $user, DataImport $import): array;

    /**
     * Save one checked row and return the id of what it created. Runs inside the upload's
     * transaction: an exception undoes every row of the upload.
     */
    public function save(array $result, User $user, DataImport $import): int;

    /** The skipped rows, with what is wrong with each (an export with download()). */
    public function errorReport(array $rows, array $results): object;
}

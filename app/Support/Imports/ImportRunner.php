<?php

namespace App\Support\Imports;

use App\Models\DataImport;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Upload -> preview (nothing saved) -> confirm, the same for every kind of import:
 *
 *   $import = $runner->start($importer, $file, $user, $options);   // file stored, nothing checked yet
 *   $preview = $runner->preview($importer, $import, $user);        // rows checked, counts saved
 *   $runner->confirm($importer, $import, $user);                   // checked again, saved in one transaction
 *   $runner->errorReport($importer, $import, $user)->download(...) // rows that were (or will be) skipped
 *
 * A problem the user must fix (file unreadable, nothing ready, already imported) is
 * thrown as ImportProblem with a message to show.
 */
class ImportRunner
{
    public const DISK = 'local';

    public const MAX_KB = 5120;

    /** Validation rules for the file field. */
    public static function fileRules(): array
    {
        return ['required', 'file', 'mimes:xlsx', 'max:' . self::MAX_KB];
    }

    public function start(Importer $importer, UploadedFile $file, User $user, array $options = []): DataImport
    {
        $this->refuseIfNotAllowed($importer, $user);

        $stored = $file->storeAs('imports/' . $importer->type(), Str::uuid() . '.xlsx', self::DISK);

        return DataImport::create([
            'type' => $importer->type(),
            'user_id' => $user->id,
            'original_name' => $file->getClientOriginalName(),
            'stored_path' => $stored,
            'status' => DataImport::PREVIEWED,
            'options' => $options ?: null,
            'expected_total' => isset($options['expected_total']) && $options['expected_total'] !== '' ? round((float) $options['expected_total'], 2) : null,
        ]);
    }

    /**
     * Check every row and remember the counts on the upload.
     *
     * @return array{rows: array, results: array, summary: array}
     */
    public function preview(Importer $importer, DataImport $import, User $user): array
    {
        $checked = $this->check($importer, $import, $user);

        if (! $import->isCompleted()) {
            $import->update([
                'total_rows' => $checked['summary']['total'],
                'valid_rows' => $checked['summary']['valid'],
                'error_rows' => $checked['summary']['errors'],
                'warning_rows' => $checked['summary']['warnings'],
                'actual_total' => $checked['summary']['control']['actual'] ?? null,
            ]);
        }

        return $checked;
    }

    /**
     * Save every row that is ready, all or nothing. Rows are checked again first, so
     * something taken by someone else since the preview is still caught.
     */
    public function confirm(Importer $importer, DataImport $import, User $user): DataImport
    {
        $this->refuseIfNotAllowed($importer, $user);
        $this->assertOwnedBy($importer, $import, $user);

        return DB::transaction(function () use ($importer, $import, $user) {
            // One confirm at a time: a second click (or a second tab) finds it completed.
            $locked = DataImport::whereKey($import->id)->lockForUpdate()->firstOrFail();
            if ($locked->isCompleted()) {
                throw new ImportProblem('This upload has already been imported.', 409);
            }

            $checked = $this->check($importer, $locked, $user);
            $ready = array_filter($checked['results'], fn ($r) => ! $r['errors']);
            if (! $ready) {
                throw new ImportProblem('No rows are ready to import. Fix the errors and upload again.');
            }

            $ids = [];
            foreach ($ready as $result) {
                // spreadsheet row => id created (lets the error report leave these rows out later)
                $ids[(string) $result['row']] = $importer->save($result, $user, $locked);
            }
            if ($importer instanceof AfterImport) {
                $importer->afterImport($locked, $user);
            }

            $locked->update([
                'status' => DataImport::COMPLETED,
                'total_rows' => $checked['summary']['total'],
                'valid_rows' => $checked['summary']['valid'],
                'error_rows' => $checked['summary']['errors'],
                'warning_rows' => $checked['summary']['warnings'],
                'created_count' => count($ids),
                'skipped_count' => count($checked['results']) - count($ids),
                'created_ids' => $ids,
                'actual_total' => $checked['summary']['control']['actual'] ?? null,
                'completed_at' => now(),
            ]);

            return $locked;
        });
    }

    /** The rows that were skipped (or, before confirm, would be). */
    public function errorReport(Importer $importer, DataImport $import, User $user): object
    {
        $checked = $this->check($importer, $import, $user);

        // After a completed import the created rows now "already exist": report only the skipped ones.
        $created = array_map('intval', array_keys($import->created_ids ?? []));
        $results = array_filter($checked['results'], fn ($r) => ! in_array((int) $r['row'], $created, true));

        return $importer->errorReport($checked['rows'], $results);
    }

    /** This user's last completed uploads of this kind. */
    public function recent(Importer $importer, User $user, int $limit = 5): Collection
    {
        return DataImport::where('type', $importer->type())->where('user_id', $user->id)
            ->where('status', DataImport::COMPLETED)->latest('completed_at')->latest('id')->limit($limit)->get();
    }

    /** Only the person who uploaded a file can open, confirm or download it. */
    public function assertOwnedBy(Importer $importer, DataImport $import, User $user): void
    {
        if ((int) $import->user_id !== (int) $user->id || $import->type !== $importer->type()) {
            abort(404);
        }
    }

    /** @return array{rows: array, results: array, summary: array} */
    private function check(Importer $importer, DataImport $import, User $user): array
    {
        $read = $importer->read($import->stored_path, self::DISK);
        if ($read['error']) {
            throw new ImportProblem($read['error']);
        }

        $checked = $importer->check($read['rows'], $user, $import);
        $results = $checked['results'];
        $valid = count(array_filter($results, fn ($r) => ! $r['errors']));

        if ($importer instanceof HasControlTotal) {
            $actual = round(array_sum(array_map(fn ($r) => $r['errors'] ? 0 : $importer->amountOf($r), $results)), 2);
            $expected = $import->expected_total;
            $checked['summary']['control'] = [
                'label' => $importer->controlLabel(),
                'actual' => $actual,
                'expected' => $expected,
                'difference' => $expected === null ? null : round($actual - $expected, 2),
                'with_errors' => round(array_sum(array_map(fn ($r) => $r['errors'] ? $importer->amountOf($r) : 0, $results)), 2),
            ];
        }

        return [
            'rows' => $read['rows'],
            'results' => $results,
            'summary' => [
                'total' => count($results),
                'valid' => $valid,
                'errors' => count($results) - $valid,
                'warnings' => count(array_filter($results, fn ($r) => ! $r['errors'] && $r['warnings'])),
            ] + ($checked['summary'] ?? []),
        ];
    }

    private function refuseIfNotAllowed(Importer $importer, User $user): void
    {
        if ($why = $importer->refusal($user)) {
            abort(403, $why);
        }
    }
}

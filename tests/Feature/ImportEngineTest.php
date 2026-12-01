<?php

namespace Tests\Feature;

use App\Models\DataImport;
use App\Models\User;
use App\Support\Imports\Importer;
use App\Support\Imports\ImportProblem;
use App\Support\Imports\ImportRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The shared upload -> preview -> confirm engine every import runs on (employees today;
 * clients, opening invoices and balances next). Tested with a stand-in importer that
 * saves services, so the rules are the engine's own.
 */
class ImportEngineTest extends TestCase
{
    use RefreshDatabase;

    private ImportRunner $runner;

    private FakeServicesImporter $importer;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->runner = app(ImportRunner::class);
        $this->importer = new FakeServicesImporter();
        $this->user = User::forceCreate(['name' => 'Ama', 'email' => 'ama@example.test', 'password' => 'x']);
    }

    private function upload(array $rows): DataImport
    {
        $this->importer->rows = $rows;

        return $this->runner->start($this->importer, UploadedFile::fake()->create('services.xlsx', 10), $this->user, ['note' => 'hi']);
    }

    public function test_preview_saves_nothing_and_counts_rows(): void
    {
        $import = $this->upload([3 => 'Guarding', 4 => '', 5 => 'Patrol', 6 => 'Dogs?']);
        $preview = $this->runner->preview($this->importer, $import, $this->user);

        $this->assertSame(['total' => 4, 'valid' => 3, 'errors' => 1, 'warnings' => 1], array_intersect_key($preview['summary'], array_flip(['total', 'valid', 'errors', 'warnings'])));
        $this->assertSame(0, DB::table('services')->count());
        $this->assertSame('hi', $import->fresh()->option('note'));
        $this->assertSame(1, $import->fresh()->error_rows);
        Storage::disk('local')->assertExists($import->stored_path);
    }

    public function test_confirm_saves_the_ready_rows_once(): void
    {
        $import = $this->upload([3 => 'Guarding', 4 => '', 5 => 'Patrol']);
        $done = $this->runner->confirm($this->importer, $import, $this->user);

        $this->assertTrue($done->isCompleted());
        $this->assertSame(2, $done->created_count);
        $this->assertSame(1, $done->skipped_count);
        $this->assertSame(['3', '5'], array_map('strval', array_keys($done->created_ids)));
        $this->assertSame(['Guarding', 'Patrol'], DB::table('services')->orderBy('id')->pluck('name')->all());

        try {
            $this->runner->confirm($this->importer, $import->fresh(), $this->user);
            $this->fail('A second confirm must be refused.');
        } catch (ImportProblem $e) {
            $this->assertSame(409, $e->status());
        }
        $this->assertSame(2, DB::table('services')->count());
    }

    public function test_rows_are_checked_again_at_confirm(): void
    {
        $import = $this->upload([3 => 'Guarding', 4 => 'Patrol']);
        $this->runner->preview($this->importer, $import, $this->user);

        // Someone adds "Patrol" between the preview and the confirm.
        DB::table('services')->insert(['name' => 'Patrol', 'user_id' => $this->user->id]);
        $done = $this->runner->confirm($this->importer, $import, $this->user);

        $this->assertSame(1, $done->created_count);
        $this->assertSame(1, DB::table('services')->where('name', 'Patrol')->count());
    }

    public function test_all_or_nothing(): void
    {
        $import = $this->upload([3 => 'Guarding', 4 => 'BOOM', 5 => 'Patrol']);

        try {
            $this->runner->confirm($this->importer, $import, $this->user);
            $this->fail('The failing row must stop the upload.');
        } catch (\RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        }

        $this->assertSame(0, DB::table('services')->count());
        $this->assertFalse($import->fresh()->isCompleted());
    }

    public function test_nothing_ready_is_refused(): void
    {
        $import = $this->upload([3 => '', 4 => '']);

        $this->expectException(ImportProblem::class);
        $this->expectExceptionMessage('No rows are ready to import');
        $this->runner->confirm($this->importer, $import, $this->user);
    }

    public function test_the_error_report_leaves_out_rows_already_created(): void
    {
        $import = $this->upload([3 => 'Guarding', 4 => '', 5 => 'Patrol']);
        $this->runner->confirm($this->importer, $import, $this->user);

        $report = $this->runner->errorReport($this->importer, $import->fresh(), $this->user);
        $this->assertSame([4], array_keys($report->results));
    }

    public function test_only_the_uploader_can_use_an_upload(): void
    {
        $import = $this->upload([3 => 'Guarding']);
        $other = User::forceCreate(['name' => 'Kofi', 'email' => 'kofi@example.test', 'password' => 'x']);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        $this->runner->confirm($this->importer, $import, $other);
    }
}

/** Saves services named in the "file"; blank names are errors, names ending in "?" warnings. */
class FakeServicesImporter implements Importer
{
    public array $rows = [];

    public function type(): string
    {
        return 'test_services';
    }

    public function noun(): array
    {
        return ['service', 'services'];
    }

    public function refusal(User $user): ?string
    {
        return null;
    }

    public function optionRules(User $user): array
    {
        return [[], []];
    }

    public function template(User $user): object
    {
        return new \stdClass();
    }

    public function templateName(): string
    {
        return 'services.xlsx';
    }

    public function read(string $path, string $disk): array
    {
        return ['rows' => $this->rows, 'error' => null];
    }

    public function check(array $rows, User $user, DataImport $import): array
    {
        $existing = DB::table('services')->pluck('name')->all();
        $results = [];
        foreach ($rows as $row => $name) {
            $errors = [];
            if ($name === '') {
                $errors[] = 'Name is required.';
            } elseif (in_array($name, $existing, true)) {
                $errors[] = 'Already exists.';
            }
            $results[$row] = ['row' => $row, 'name' => $name, 'errors' => $errors, 'warnings' => str_ends_with($name, '?') ? ['Odd name.'] : []];
        }

        return ['results' => $results];
    }

    public function save(array $result, User $user, DataImport $import): int
    {
        if ($result['name'] === 'BOOM') {
            throw new \RuntimeException('boom');
        }

        return DB::table('services')->insertGetId(['name' => $result['name'], 'user_id' => $user->id]);
    }

    public function errorReport(array $rows, array $results): object
    {
        return (object) ['results' => $results];
    }
}

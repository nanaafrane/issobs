<?php

namespace App\Http\Controllers;

use App\Models\DataImport;
use App\Support\Imports\ImportProblem;
use App\Support\Imports\ImportRunner;
use App\Support\Imports\Importers;
use App\Support\Imports\SpreadsheetImporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Company setup › Import data: bring a new company's offices, accounts, services and
 * clients into ISSOBS from Excel. Every kind uses the same three steps on the shared
 * engine (App\Support\Imports\ImportRunner): upload, preview (nothing saved), confirm.
 * docs/company-setup.md
 */
class DataImportController extends Controller
{
    public function __construct(private ImportRunner $runner)
    {
        $this->middleware('auth');
    }

    /** Every import, in the order a new company does them, with what has been done. */
    public function index()
    {
        $user = Auth::user();
        $importers = Importers::setup();
        $existing = array_map(fn ($i) => $i->existingCount(), $importers);
        $done = DataImport::whereIn('type', array_keys($importers))->where('status', DataImport::COMPLETED)
            ->selectRaw('type, SUM(created_count) as created, MAX(completed_at) as last_at, COUNT(*) as uploads')
            ->groupBy('type')->get()->keyBy('type');

        return view('imports.index', [
            'importers' => $importers,
            'done' => $done,
            'existing' => $existing,
            'refusal' => reset($importers) ? reset($importers)->refusal($user) : null,
        ]);
    }

    public function upload(string $type)
    {
        $importer = $this->importer($type);

        return view('imports.show', $this->pageData($importer));
    }

    public function template(string $type)
    {
        $importer = $this->importer($type);
        abort_if($why = $importer->refusal(Auth::user()), 403, (string) $why);

        return $importer->template(Auth::user())->download($importer->templateName());
    }

    public function preview(Request $request, string $type)
    {
        $importer = $this->importer($type);
        $user = Auth::user();
        abort_if($why = $importer->refusal($user), 403, (string) $why);

        [$rules, $messages] = $importer->optionRules($user);
        $data = $request->validate(['file' => ImportRunner::fileRules()] + $rules, $messages + [
            'file.mimes' => 'Upload the .xlsx template (Excel workbook).',
        ]);
        unset($data['file']);

        $import = $this->runner->start($importer, $request->file('file'), $user, array_filter($data, fn ($v) => $v !== null && $v !== ''));

        return redirect()->route('setup.import.show', [$type, $import]);
    }

    public function show(string $type, DataImport $import)
    {
        $importer = $this->importer($type);
        $this->runner->assertOwnedBy($importer, $import, Auth::user());

        try {
            $checked = $this->runner->preview($importer, $import, Auth::user());
        } catch (ImportProblem $e) {
            return redirect()->route('setup.import.type', $type)->withErrors(['file' => $e->getMessage()]);
        }

        return view('imports.show', $this->pageData($importer) + [
            'import' => $import,
            'results' => $checked['results'],
            'summary' => $checked['summary'],
        ]);
    }

    public function confirm(string $type, DataImport $import)
    {
        $importer = $this->importer($type);
        $this->runner->assertOwnedBy($importer, $import, Auth::user());

        try {
            $import = $this->runner->confirm($importer, $import, Auth::user());
        } catch (ImportProblem $e) {
            abort_if($e->status() === 409, 409, $e->getMessage());

            return redirect()->route('setup.import.show', [$type, $import])->withErrors(['file' => $e->getMessage()]);
        }

        [$singular, $plural] = $importer->noun();
        $message = $import->created_count . ' ' . ($import->created_count === 1 ? $singular : $plural) . ' imported from ' . $import->original_name . '.';

        return redirect()->route('setup.import.type', $type)->with('success', $message)->with('completed_import', $import->id);
    }

    public function errors(string $type, DataImport $import)
    {
        $importer = $this->importer($type);
        $this->runner->assertOwnedBy($importer, $import, Auth::user());

        try {
            $report = $this->runner->errorReport($importer, $import, Auth::user());
        } catch (ImportProblem $e) {
            abort(422, $e->getMessage());
        }

        return $report->download('Import_errors_' . pathinfo($import->original_name, PATHINFO_FILENAME) . '.xlsx');
    }

    private function importer(string $type): SpreadsheetImporter
    {
        $importers = Importers::setup();
        abort_unless(isset($importers[$type]), 404);

        return $importers[$type];
    }

    private function pageData(SpreadsheetImporter $importer): array
    {
        $user = Auth::user();
        $types = Importers::setup();
        $keys = array_keys($types);
        $next = $keys[array_search($importer->type(), $keys, true) + 1] ?? null;
        // A dependency is met once its records exist, however they got there.
        $pending = array_filter($importer->dependsOn(), fn ($why, $dep) => isset($types[$dep]) && $types[$dep]->existingCount() === 0, ARRAY_FILTER_USE_BOTH);

        return [
            'importer' => $importer,
            'type' => $importer->type(),
            'refusal' => $importer->refusal($user),
            'recent' => $this->runner->recent($importer, $user),
            'columns' => collect($importer->columns())->keyBy('key'),
            'next' => $next ? $types[$next] : null,
            'pendingDependencies' => $pending,
            'allTypes' => $types,
        ];
    }
}

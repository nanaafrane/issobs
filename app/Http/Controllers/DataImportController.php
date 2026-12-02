<?php

namespace App\Http\Controllers;

use App\Models\DataImport;
use App\Support\Imports\ImportProblem;
use App\Support\Imports\ImportRunner;
use App\Support\Imports\Importers;
use App\Support\Imports\SpreadsheetImporter;
use App\Support\Access\Access;
use App\Support\Company;
use Carbon\Carbon;
use Illuminate\Support\Str;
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

    /**
     * The onboarding hub: every step in order (settings, each import, employees, reconcile and
     * go live) with what is done, progress, and the control totals against the old system.
     */
    public function index()
    {
        $user = Auth::user();
        $importers = Importers::setup();
        $done = DataImport::whereIn('type', array_keys($importers))->where('status', DataImport::COMPLETED)
            ->selectRaw('type, SUM(created_count) as created, MAX(completed_at) as last_at, COUNT(*) as uploads')
            ->groupBy('type')->get()->keyBy('type');
        $live = \App\Support\GoLive::liveSince();
        $refusal = reset($importers) ? (Access::for($user)->allows('setup.import') ? null : 'Only the Finance Manager can import company data.') : null;

        $steps = [[
            'key' => 'settings', 'label' => 'Company settings',
            'detail' => Company::prefixesSaved()
                ? trim(Company::get('legal_name') . ' · prefixes ' . Company::employeePrefix() . ' / ' . Company::invoicePrefix() . ' / ' . Company::receiptPrefix(), ' ·')
                : 'Name, address, logo, document prefixes and the cut-over date.',
            'done' => Company::prefixesSaved() && Company::get('legal_name') !== '',
            'url' => route('company.settings'), 'action' => Company::prefixesSaved() ? 'View' : 'Start',
        ]];
        foreach ($importers as $type => $importer) {
            $d = $done->get($type);
            $existing = $importer->existingCount();
            $locked = $importer->refusal($user);
            $steps[] = [
                'key' => $type, 'label' => $importer->label(),
                'detail' => $d
                    ? number_format($d->created) . ' imported in ' . $d->uploads . ' ' . Str::plural('upload', $d->uploads) . ' · last ' . Carbon::parse($d->last_at)->format('j M Y, H:i')
                    : $importer->description() . ($existing ? ' · ' . number_format($existing) . ' already in ISSOBS' : ''),
                'done' => (bool) $d || $existing > 0,
                'url' => $locked && $refusal === null ? null : route('setup.import.type', $type),
                'action' => $d || $existing ? 'Import more' : 'Start',
                'locked' => $refusal === null ? $locked : null,
                'waits_for' => collect($importer->dependsOn())->keys()->filter(fn ($dep) => isset($importers[$dep]) && $importers[$dep]->existingCount() === 0)
                    ->map(fn ($dep) => $importers[$dep]->label())->values()->all(),
            ];
        }
        $employees = \App\Models\employee::count();
        $steps[] = [
            'key' => 'employees', 'label' => 'Employees',
            'detail' => $employees ? number_format($employees) . ' in ISSOBS · Employees › Bulk upload' : 'Staff, pay details and the clients they are posted to: Employees › Bulk upload.',
            'done' => $employees > 0, 'url' => route('employees.import'), 'action' => $employees ? 'Open' : 'Start',
        ];
        $steps[] = [
            'key' => 'golive', 'label' => 'Reconcile and go live',
            'detail' => $live ? 'Live since ' . $live->format('j M Y') . '. Opening balances are locked.'
                : 'Check every figure against the old system, sign off, go live.',
            'done' => (bool) $live, 'url' => route('setup.golive'), 'action' => $live ? 'View' : 'Open',
        ];

        $next = collect($steps)->first(fn ($s) => ! $s['done'] && $s['url']);

        return view('imports.index', [
            'steps' => $steps,
            'doneCount' => collect($steps)->where('done', true)->count(),
            'next' => $next,
            'refusal' => $refusal,
            'controls' => \App\Support\GoLive::controls(),
            'live' => $live,
            'cutover' => Company::get('cutover_date'),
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

<?php

namespace App\Http\Controllers;

use App\Models\DataImport;
use App\Support\EmployeeCreator;
use App\Support\Imports\ImportProblem;
use App\Support\Imports\ImportRunner;
use App\Support\Imports\Importers\EmployeesImporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Bulk employee upload: 1) upload  2) preview (nothing saved)  3) confirm.
 * Runs on the shared import engine (App\Support\Imports\ImportRunner): every row is
 * checked again at confirm time, so a phone number or account taken by someone else
 * since the preview is still caught, and all ready rows are saved or none are.
 */
class EmployeeImportController extends Controller
{
    public function __construct(private ImportRunner $runner, private EmployeesImporter $importer)
    {
        $this->middleware('auth');
    }

    private function pageData(): array
    {
        $user = Auth::user();

        return [
            'canCreate' => EmployeeCreator::workflowFor($user) !== null,
            'needsApprover' => EmployeeCreator::needsApprover($user),
            'approvers' => EmployeeCreator::approversFor($user),
            'recent' => $this->runner->recent($this->importer, $user),
        ];
    }

    public function index()
    {
        return view('employees.import', $this->pageData());
    }

    public function template()
    {
        return $this->importer->template(Auth::user())->download($this->importer->templateName());
    }

    public function preview(Request $request)
    {
        $user = Auth::user();
        abort_if($why = $this->importer->refusal($user), 403, (string) $why);

        [$rules, $messages] = $this->importer->optionRules($user);
        $data = $request->validate(['file' => ImportRunner::fileRules()] + $rules, $messages);

        $import = $this->runner->start($this->importer, $request->file('file'), $user, ['approver_id' => $data['approver_id'] ?? null]);

        return $this->showPreview($import);
    }

    public function show(DataImport $import)
    {
        $this->runner->assertOwnedBy($this->importer, $import, Auth::user());

        return $this->showPreview($import);
    }

    private function showPreview(DataImport $import)
    {
        try {
            $checked = $this->runner->preview($this->importer, $import, Auth::user());
        } catch (ImportProblem $e) {
            return redirect()->route('employees.import')->withErrors(['file' => $e->getMessage()]);
        }

        return view('employees.import', $this->pageData() + [
            'import' => $import,
            'results' => $checked['results'],
            'summary' => $checked['summary'],
        ]);
    }

    public function confirm(DataImport $import)
    {
        $this->runner->assertOwnedBy($this->importer, $import, Auth::user());

        try {
            $import = $this->runner->confirm($this->importer, $import, Auth::user());
        } catch (ImportProblem $e) {
            abort_if($e->status() === 409, 409, $e->getMessage());

            return redirect()->route('employees.import.show', $import)->withErrors(['file' => $e->getMessage()]);
        }

        $message = $import->created_count . ' employees created from ' . $import->original_name . '.';
        if ($import->skipped_count) {
            $message .= ' ' . $import->skipped_count . ' rows with errors were skipped - download the error report from Bulk upload to fix them.';
        }

        return redirect()->route('employees.import')->with('success', $message)->with('completed_import', $import->id);
    }

    public function errors(DataImport $import)
    {
        $this->runner->assertOwnedBy($this->importer, $import, Auth::user());

        try {
            $report = $this->runner->errorReport($this->importer, $import, Auth::user());
        } catch (ImportProblem $e) {
            abort(422, $e->getMessage());
        }

        return $report->download('Upload_errors_' . pathinfo($import->original_name, PATHINFO_FILENAME) . '.xlsx');
    }
}

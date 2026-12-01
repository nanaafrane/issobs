<?php

namespace App\Support\Imports\Importers;

use App\Exports\EmployeeUpload\ErrorReportExport;
use App\Exports\EmployeeUpload\TemplateExport;
use App\Models\DataImport;
use App\Models\User;
use App\Support\EmployeeBulkImport;
use App\Support\EmployeeCreator;
use App\Support\Imports\Importer;

/**
 * New employees from the employee template (Employees › Bulk upload). Reading and
 * checking rows is App\Support\EmployeeBulkImport; each employee is created by
 * EmployeeCreator, exactly as by the single "Add employee" form.
 */
class EmployeesImporter implements Importer
{
    public function type(): string
    {
        return 'employees';
    }

    public function noun(): array
    {
        return ['employee', 'employees'];
    }

    public function refusal(User $user): ?string
    {
        return EmployeeCreator::workflowFor($user) === null ? 'Your role cannot create employees.' : null;
    }

    public function optionRules(User $user): array
    {
        $needsApprover = EmployeeCreator::needsApprover($user);
        $allowed = EmployeeCreator::approversFor($user)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return [
            ['approver_id' => [$needsApprover ? 'required' : 'nullable', 'integer', function ($attr, $value, $fail) use ($allowed) {
                if ($value !== null && ! in_array((int) $value, $allowed, true)) {
                    $fail('Choose who to assign these employees to from the list.');
                }
            }]],
            ['approver_id.required' => 'Choose who to assign these employees to.'],
        ];
    }

    public function template(User $user): object
    {
        return new TemplateExport($user);
    }

    public function templateName(): string
    {
        return 'ISSOBS_Employee_Upload_Template.xlsx';
    }

    public function read(string $path, string $disk): array
    {
        return EmployeeBulkImport::read($path, $disk);
    }

    public function check(array $rows, User $user, DataImport $import): array
    {
        return EmployeeBulkImport::validate($rows, $user);
    }

    public function save(array $result, User $user, DataImport $import): int
    {
        $approverId = $import->option('approver_id');

        return EmployeeCreator::create($result['employee'], $result['pay'], $user, $approverId ? (int) $approverId : null, 'bulk_upload')->id;
    }

    public function errorReport(array $rows, array $results): object
    {
        return new ErrorReportExport($rows, $results);
    }
}

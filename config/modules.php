<?php

/*
|--------------------------------------------------------------------------
| Modules and what can be done in them
|--------------------------------------------------------------------------
|
| The one list of everything a user can be given access to. Each module has:
|
|   label        shown on the access screens
|   actions      action => label. Every module has "view" and "print"
|                (print, PDF and Excel export); the rest are what the module needs.
|   controllers  the controllers that belong to the module, so route checks can
|                find a request's module without listing every route.
|
| A permission is "<module>.<action>", e.g. "receipts.approve_ho". Run
| `php artisan db:seed --class=AccessSeeder` after changing this file: it adds new
| permissions and removes ones that are no longer listed. See docs/access-control.md.
|
*/

$crud = [
    'view' => 'View',
    'print' => 'Print & export',
    'create' => 'Create',
    'edit' => 'Edit',
    'delete' => 'Delete',
];

$approvals = [
    'approve_branch' => 'Approve (branch)',
    'approve_ho' => 'Approve (head office)',
];

return [

    /*
     | Scopes, narrowest first. "office" = the user's own office (users.field_id),
     | "group" = offices in the same office group (Field::groupId()), "all" = every office.
     */
    'scopes' => [
        'office' => 'Own office',
        'group' => 'Office group',
        'all' => 'All offices',
    ],

    /*
     | The access presets the screens offer for each module. "full" is every action
     | of the module except approvals, which are always given one by one.
     */
    'presets' => [
        'none' => [],
        'view' => ['view', 'print'],
        'full' => '*',
    ],

    'modules' => [

        'clients' => [
            'label' => 'Clients',
            'actions' => $crud + $approvals + ['terminate' => 'Terminate / re-instate'],
            'controllers' => [
                \App\Http\Controllers\ClientController::class,
                \App\Http\Controllers\ClientAccountController::class,
            ],
        ],

        'invoices' => [
            'label' => 'Invoices & proformas',
            'actions' => $crud,
            'controllers' => [
                \App\Http\Controllers\InvoiceController::class,
                \App\Http\Controllers\InvoiceDataController::class,
                \App\Http\Controllers\OutstandingInvoiceController::class,
                \App\Http\Controllers\ProformaController::class,
                \App\Http\Controllers\ProformaClientController::class,
                \App\Http\Controllers\ServiceController::class,
            ],
        ],

        'receipts' => [
            'label' => 'Receipts & collections',
            'actions' => $crud + $approvals + ['void' => 'Void'],
            'controllers' => [
                \App\Http\Controllers\ReceiptController::class,
                \App\Http\Controllers\MultiInvoiceReceiptController::class,
                \App\Http\Controllers\CollectionController::class,
            ],
        ],

        'banking' => [
            'label' => 'Banks, accounts & cash book',
            'actions' => $crud + ['reverse' => 'Reverse / adjust'],
            'controllers' => [
                \App\Http\Controllers\BankController::class,
                \App\Http\Controllers\BankDepositController::class,
                \App\Http\Controllers\BankTransactionController::class,
                \App\Http\Controllers\AccountController::class,
                \App\Http\Controllers\AccountMovementController::class,
                \App\Http\Controllers\TransactionController::class,
                \App\Http\Controllers\CashBookController::class,
                \App\Http\Controllers\SendMoneyController::class,
            ],
        ],

        'creditors' => [
            'label' => 'Creditors',
            'actions' => $crud,
            'controllers' => [
                \App\Http\Controllers\CreditorController::class,
            ],
        ],

        'expenses' => [
            'label' => 'Expenses',
            'actions' => $crud + $approvals,
            'controllers' => [
                \App\Http\Controllers\ExpenseController::class,
                \App\Http\Controllers\ExpenseTypeController::class,
            ],
        ],

        'employees' => [
            'label' => 'Employees',
            'actions' => $crud + $approvals + ['view_pay' => 'See pay amounts'],
            'controllers' => [
                \App\Http\Controllers\EmployeeController::class,
                \App\Http\Controllers\EmployeeBulkUpdateController::class,
                \App\Http\Controllers\EmployeeImportController::class,
                \App\Http\Controllers\EmployeeMovementController::class,
                \App\Http\Controllers\PaymentInfoController::class,
                \App\Http\Controllers\CategoryController::class,
            ],
        ],

        'payroll' => [
            'label' => 'Salaries & payroll',
            'actions' => $crud + ['pay' => 'Pay out / payment runs'],
            'controllers' => [
                \App\Http\Controllers\SalaryController::class,
                \App\Http\Controllers\SalaryReportController::class,
                \App\Http\Controllers\SalaryUploadController::class,
                \App\Http\Controllers\SalaryTopUpsController::class,
                \App\Http\Controllers\SalaryFundingController::class,
                \App\Http\Controllers\PayListController::class,
                \App\Http\Controllers\PayPriorityRuleController::class,
                \App\Http\Controllers\PaymentRunController::class,
                \App\Http\Controllers\AbsentDeductionController::class,
                \App\Http\Controllers\SendEmployeeMoneyController::class,
            ],
        ],

        'attendance' => [
            'label' => 'Guard attendance',
            'actions' => $crud + ['approve_branch' => 'Review attendance'],
            'controllers' => [
                \App\Http\Controllers\AttendanceController::class,
            ],
        ],

        'overtime' => [
            'label' => 'Overtime',
            'actions' => $crud + $approvals,
            'controllers' => [
                \App\Http\Controllers\OvertimeController::class,
                \App\Http\Controllers\OvertimePayoutController::class,
                \App\Http\Controllers\OvertimeShortageController::class,
            ],
        ],

        'fleet' => [
            'label' => 'Fleet, fuel & maintenance',
            'actions' => $crud + $approvals,
            'controllers' => [
                \App\Http\Controllers\VehicleController::class,
                \App\Http\Controllers\FuelController::class,
                \App\Http\Controllers\FuelPayoutController::class,
                \App\Http\Controllers\MaintenanceController::class,
            ],
        ],

        'offices' => [
            'label' => 'Offices (fields)',
            'actions' => $crud,
            'controllers' => [
                \App\Http\Controllers\FieldController::class,
            ],
        ],

        'users' => [
            'label' => 'Users, roles & departments',
            'actions' => $crud + ['manage_access' => 'Assign roles & permissions'],
            'controllers' => [
                \App\Http\Controllers\DepartmentController::class,
                \App\Http\Controllers\RoleController::class,
            ],
        ],

        'billing' => [
            'label' => 'Subscription & billing',
            'actions' => ['view' => 'View', 'print' => 'Print & export', 'pay' => 'Pay subscription'],
            'controllers' => [
                \App\Http\Controllers\BillingController::class,
            ],
        ],
    ],
];

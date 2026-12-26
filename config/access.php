<?php

/*
|--------------------------------------------------------------------------
| Checking routes against permissions
|--------------------------------------------------------------------------
|
| Every request to a controller listed in config/modules.php needs a permission of that
| module (App\Http\Middleware\CheckModulePermission). See docs/access-control.md.
|
|   mode     off      no route checks
|            log      (default) nobody is refused; a refusal that WOULD happen is recorded
|                     in access_denials (`php artisan access:denials`), except for the
|                     modules listed in "enforce", which are refused for real
|            enforce  every module is refused for real
|
| Switch modules on one at a time once access:denials shows nothing unexpected for them:
|   ACCESS_ENFORCE=receipts,clients
|
*/

return [

    'mode' => env('ACCESS_MODE', 'log'),

    'enforce' => array_values(array_filter(array_map('trim', explode(',', (string) env('ACCESS_ENFORCE', ''))))),

    /*
     | Modules switched over (step 4): their controllers no longer check roles, so the route
     | check is their only check and is always enforced, whatever ACCESS_MODE says.
     */
    'switched' => ['banking', 'creditors', 'receipts', 'expenses', 'overtime', 'fleet', 'clients', 'employees',
        'payroll', 'invoices', 'attendance', 'users'],

    /*
     | Switched-over modules on trial after a deploy: logged (php artisan access:denials), not
     | refused. ACCESS_TRIAL=receipts for a few days of normal use, fix any grant the log
     | shows missing, then remove it.
     */
    'trial' => array_filter(array_map('trim', explode(',', (string) env('ACCESS_TRIAL', '')))),

    /*
     | Roles whose route checks are always enforced, whatever the mode: they get exactly
     | their permissions now. Director = reports and pay-list approval only.
     */
    'enforce_roles' => array_values(array_filter(array_map('trim', explode(',', (string) env('ACCESS_ENFORCE_ROLES', 'Director'))))),

    /*
     | Roles that approve at head office: receipts, expenses, overtime, fuel, maintenance and
     | the approvals inbox (App\Support\Access\HeadOffice). Pay lists: App\Support\PayList.
     */
    'head_office_approvers' => ['Finance Manager'],

    /*
     | Roles that may unapprove a guard's approved salary, with a note
     | (App\Support\SalaryUnapproval). They need payroll "Pay out" as well. A role list on
     | purpose, so granting "Pay out" to someone else does not let them unapprove.
     */
    'salary_unapprovers' => ['Finance Manager'],

    /*
     | Roles that see every office in the reports, with the per-office breakdowns
     | (App\Support\Access\ReportScope). System users always do.
     */
    'all_office_report_roles' => ['Finance Manager', 'Director'],

    /*
     | Routes whose permission the naming rules get wrong (see `php artisan access:routes`).
     | "Controller@method" => action, a list of actions (any one is enough), or null for
     | "no module check" (a lookup shared by other modules' forms, for example).
     */
    'routes' => [
        // Accounts › Cheques: marking a cheque bounced takes money back out (void + reversal).
        \App\Http\Controllers\ChequeController::class . '@bounce' => 'reverse',
        // Company setup › Import data: the list is a view; everything else needs "import".
        \App\Http\Controllers\DataImportController::class . '@index' => 'view',
        \App\Http\Controllers\DataImportController::class . '@upload' => 'import',
        \App\Http\Controllers\DataImportController::class . '@template' => 'import',
        \App\Http\Controllers\DataImportController::class . '@preview' => 'import',
        \App\Http\Controllers\DataImportController::class . '@show' => 'import',
        \App\Http\Controllers\DataImportController::class . '@confirm' => 'import',
        \App\Http\Controllers\DataImportController::class . '@errors' => 'import',
        // A Director signs off the opening figures with only "view" (the page checks the role).
        \App\Http\Controllers\GoLiveController::class . '@sign' => 'view',
        // Pending lists are pages; approving happens on the POST routes.
        \App\Http\Controllers\ClientController::class . '@clientPending' => 'view',
        \App\Http\Controllers\EmployeeController::class . '@employeesPending' => 'view',
        \App\Http\Controllers\ReceiptController::class . '@PendingReceipts' => 'view',

        // Guard attendance review page (GET) and decision (POST).
        \App\Http\Controllers\AttendanceController::class . '@review' => 'view',
        \App\Http\Controllers\AttendanceController::class . '@decide' => 'approve_branch',

        // Receipts are approved (branch and head office) by one bulk form.
        \App\Http\Controllers\ReceiptController::class . '@receiptChannels' => ['approve_branch', 'approve_ho'],
        // "Deleting" a receipt voids it (ReceiptVoider).
        \App\Http\Controllers\ReceiptController::class . '@destroy' => 'void',
        // Overtime: whoever may edit an entry may delete it until Finance approves it
        // (Overtime::isEditableBy); after that only head office voids it.
        \App\Http\Controllers\OvertimeController::class . '@destroy' => ['delete', 'edit'],
        // Marking the O.T guard's own shift: whoever enters overtime (the page also asks attendance.edit).
        \App\Http\Controllers\OvertimeController::class . '@markOwnShift' => ['create', 'edit'],
        \App\Http\Controllers\OvertimeController::class . '@void' => 'approve_ho',
        \App\Http\Controllers\OvertimeController::class . '@voidForm' => 'approve_ho',

        // Imports: "confirm" saves the previewed rows; it is not an approval.
        \App\Http\Controllers\EmployeeImportController::class . '@preview' => 'create',
        \App\Http\Controllers\EmployeeImportController::class . '@confirm' => 'create',
        \App\Http\Controllers\EmployeeBulkUpdateController::class . '@confirm' => 'edit',

        // Moving salary money.
        // Funding the salary account: Invoice, Finance Manager and Director today.
        \App\Http\Controllers\SalaryFundingController::class . '@store' => ['create', 'pay'],
        \App\Http\Controllers\PaymentRunController::class . '@start' => 'pay',
        // Ticked guards in a Salary payments list: each action checks its own permission (SalaryActions::can).
        \App\Http\Controllers\PaymentRunController::class . '@act' => ['create', 'edit', 'delete', 'pay'],
        \App\Http\Controllers\PaymentRunController::class . '@update' => 'pay',
        \App\Http\Controllers\PaymentRunController::class . '@close' => 'pay',
        // Replacing a guard paid by mistake in a closed payment: Finance Manager only (SalaryReplacement).
        \App\Http\Controllers\PaymentRunController::class . '@replaceForm' => 'pay',
        \App\Http\Controllers\PaymentRunController::class . '@replace' => 'pay',
        // Salary budget (before funding): a Director reads it in reports; changing it is like saving to a pay list.
        \App\Http\Controllers\SalaryBudgetController::class . '@index' => ['reports', 'view'],
        \App\Http\Controllers\SalaryBudgetController::class . '@act' => ['create', 'approve_ho'],
        // Saving to a pay list is open to Accounts staff; confirming and approving it are
        // still checked inside PayListController (Finance Manager / Director).
        \App\Http\Controllers\PayListController::class . '@act' => ['create', 'edit', 'pay', 'approve_ho'],
        \App\Http\Controllers\SendEmployeeMoneyController::class . '@store' => 'pay',

        // Report pages whose names do not say so: reports or view.
        \App\Http\Controllers\SalaryReportController::class . '@index' => ['reports', 'view'],
        \App\Http\Controllers\BankController::class . '@index' => ['reports', 'view'],
        \App\Http\Controllers\BankController::class . '@show' => ['reports', 'view'],
        \App\Http\Controllers\CashBookController::class . '@index' => ['reports', 'view'],
        \App\Http\Controllers\CreditorController::class . '@show' => ['reports', 'view'],

        // Banking and creditors (switched over): corrections are "reverse" (Finance Manager);
        // deposits are made from the list of cash waiting to be banked, so both need "create".
        \App\Http\Controllers\BankController::class . '@adjust' => 'reverse',
        \App\Http\Controllers\BankController::class . '@toggle' => 'reverse',
        \App\Http\Controllers\BankDepositController::class . '@index' => 'create',
        \App\Http\Controllers\BankDepositController::class . '@show' => 'create',
        \App\Http\Controllers\BankDepositController::class . '@markBanked' => 'reverse',
        \App\Http\Controllers\CreditorController::class . '@reverse' => 'reverse',
        // Guards for "Paid on our behalf" > Guard salary (the controller asks payroll.pay too).
        \App\Http\Controllers\CreditorController::class . '@salaries' => 'create',

        // Receipts (switched over): whoever makes receipts may correct one, an approved one
        // then goes back for approval (ReceiptWorkflow::applyEditApproval), and may apply a
        // client's unused credit to invoices.
        \App\Http\Controllers\ReceiptController::class . '@edit' => ['create', 'edit'],
        \App\Http\Controllers\ReceiptController::class . '@update' => ['create', 'edit'],
        \App\Http\Controllers\MultiInvoiceReceiptController::class . '@edit' => ['create', 'edit'],
        \App\Http\Controllers\MultiInvoiceReceiptController::class . '@applyCredit' => ['create', 'edit'],
        // Pay salary with a receipt: the guards of the client (on the receipt form), and on a saved
        // receipt (even deposited) which part of its deduction is salaries the client paid.
        \App\Http\Controllers\MultiInvoiceReceiptController::class . '@salaryGuards' => ['create', 'edit'],
        \App\Http\Controllers\MultiInvoiceReceiptController::class . '@editSalaries' => ['create', 'edit'],
        \App\Http\Controllers\MultiInvoiceReceiptController::class . '@saveSalaries' => ['create', 'edit'],
        // ... and delete one head office has not approved yet (ReceiptController::deletePending).
        \App\Http\Controllers\ReceiptController::class . '@deletePending' => ['create', 'edit'],
        // The pending list: makers follow their receipts, approvers work it.
        \App\Http\Controllers\ReceiptController::class . '@PendingReceipts' => ['view', 'create', 'approve_branch', 'approve_ho'],

        // Overtime and fuel pay-outs pay from a bank: the controllers ask banking.create
        // (raise, fund, give back) and banking.reverse (cancel); the route only the module's view.
        \App\Http\Controllers\OvertimePayoutController::class . '@create' => 'view',
        \App\Http\Controllers\OvertimePayoutController::class . '@store' => 'view',
        \App\Http\Controllers\OvertimePayoutController::class . '@giveBack' => 'view',
        \App\Http\Controllers\OvertimePayoutController::class . '@payrollCheck' => 'view',
        \App\Http\Controllers\OvertimePayoutController::class . '@settings' => 'view',
        \App\Http\Controllers\OvertimePayoutController::class . '@cancel' => 'view',
        \App\Http\Controllers\FuelPayoutController::class . '@create' => 'view',
        \App\Http\Controllers\FuelPayoutController::class . '@store' => 'view',
        \App\Http\Controllers\FuelPayoutController::class . '@cancel' => 'view',
        // Maintenance types: the controller asks fleet.edit or banking.create.
        \App\Http\Controllers\MaintenanceController::class . '@storeType' => 'view',
        \App\Http\Controllers\MaintenanceController::class . '@updateType' => 'view',

        // Clients and employees (switched over): the list of terminated clients is a list;
        // verifying cash employees is head office's.
        \App\Http\Controllers\ClientController::class . '@clientTerminated' => 'view',
        \App\Http\Controllers\EmployeeController::class . '@employeesCashVerify' => 'approve_ho',

        // Payroll (switched over): the salaries page's one form posts delete, save to the pay
        // list, hold and unapprove (Finance Manager only); each action checks its own permission in the controller.
        \App\Http\Controllers\SalaryController::class . '@deleteMultiple' => ['create', 'edit', 'delete', 'pay'],
        // Checking an upload file is part of adding salaries (SalaryUpload::canUse).
        \App\Http\Controllers\SalaryUploadController::class . '@check' => 'create',

        // Payroll › Absent deductions and Pay priority rules: "Pay rules", every page of them.
        \App\Http\Controllers\AbsentDeductionController::class . '@index' => 'rules',
        \App\Http\Controllers\AbsentDeductionController::class . '@saveSettings' => 'rules',
        \App\Http\Controllers\AbsentDeductionController::class . '@apply' => 'rules',
        \App\Http\Controllers\PayPriorityRuleController::class . '@index' => 'rules',
        \App\Http\Controllers\PayPriorityRuleController::class . '@preview' => 'rules',
        \App\Http\Controllers\PayPriorityRuleController::class . '@store' => 'rules',
        \App\Http\Controllers\PayPriorityRuleController::class . '@update' => 'rules',
        \App\Http\Controllers\PayPriorityRuleController::class . '@toggle' => 'rules',
        \App\Http\Controllers\PayPriorityRuleController::class . '@destroy' => 'rules',
        \App\Http\Controllers\PayPriorityRuleController::class . '@aliasPreview' => 'rules',
        \App\Http\Controllers\PayPriorityRuleController::class . '@aliasStore' => 'rules',
        \App\Http\Controllers\PayPriorityRuleController::class . '@aliasDestroy' => 'rules',
        \App\Http\Controllers\PayPriorityRuleController::class . '@recompute' => 'rules',
        \App\Http\Controllers\OutstandingInvoiceController::class . '@index' => ['reports', 'view'],

        // Pay lists: opened and decided (confirm / approve) by "Approve pay lists" too.
        \App\Http\Controllers\PayListController::class . '@show' => ['view', 'approve_ho'],
        \App\Http\Controllers\PayListController::class . '@data' => ['view', 'approve_ho'],   // the table on that page

        // Called by payment providers' servers, with no signed-in user: no module check.
        \App\Http\Controllers\BillingController::class . '@hubtelCallback' => null,
        \App\Http\Controllers\SendMoneyController::class . '@sendMoneyCallback' => null,
        \App\Http\Controllers\SendEmployeeMoneyController::class . '@webHook' => null,
    ],
];

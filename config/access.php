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
     | Routes whose permission the naming rules get wrong (see `php artisan access:routes`).
     | "Controller@method" => action, a list of actions (any one is enough), or null for
     | "no module check" (a lookup shared by other modules' forms, for example).
     */
    'routes' => [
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

        // Imports: "confirm" saves the previewed rows; it is not an approval.
        \App\Http\Controllers\EmployeeImportController::class . '@preview' => 'create',
        \App\Http\Controllers\EmployeeImportController::class . '@confirm' => 'create',
        \App\Http\Controllers\EmployeeBulkUpdateController::class . '@confirm' => 'edit',

        // Moving salary money.
        // Funding the salary account: Invoice, Finance Manager and Director today.
        \App\Http\Controllers\SalaryFundingController::class . '@store' => ['create', 'pay'],
        \App\Http\Controllers\PaymentRunController::class . '@start' => 'pay',
        \App\Http\Controllers\PaymentRunController::class . '@update' => 'pay',
        \App\Http\Controllers\PaymentRunController::class . '@close' => 'pay',
        // Saving to a pay list is open to Accounts staff; confirming and approving it are
        // still checked inside PayListController (Finance Manager / Director).
        \App\Http\Controllers\PayListController::class . '@act' => ['create', 'edit', 'pay'],
        \App\Http\Controllers\SendEmployeeMoneyController::class . '@store' => 'pay',

        // Called by payment providers' servers, with no signed-in user: no module check.
        \App\Http\Controllers\BillingController::class . '@hubtelCallback' => null,
        \App\Http\Controllers\SendMoneyController::class . '@sendMoneyCallback' => null,
        \App\Http\Controllers\SendEmployeeMoneyController::class . '@webHook' => null,
    ],
];

<?php

/*
|--------------------------------------------------------------------------
| The side menu
|--------------------------------------------------------------------------
|
| One menu for every page (it replaces three copied side-nav partials that had drifted
| apart). Rendered by resources/views/partials/side_nav.blade.php via App\Support\Menu.
|
| Nobody is listed here by role or department. A link shows when the user holds the
| permission its page needs: the same permission the route check uses (RoutePermission,
| config/modules.php + config/access.php). A group shows when one of its links does, a
| section heading when one of its entries does. So granting "fleet.view" on the Access
| screen is all it takes to put Fleet in someone's menu.
|
| Entry keys:
|   label    text
|   url      path, or route => route name (+ params)
|   active   paths (request()->is patterns) that highlight it; default: its own path and
|            path/*; except: paths that must not
|   can      only where the page's own permission is not what decides it, e.g. a
|            "Pending" list that only approvers need: "employees.approve_branch|employees.approve_ho"
|   gate     a Laravel gate or policy instead: 'manage-access', or ['viewAny', User::class]
|   approvals  shown when the user has something they may approve (the approvals inbox)
|   always   shown to everyone signed in (pages outside the modules: the dashboard)
|   icon     boxicons class (top-level entries)
|   items    a group's links
|
*/

return [
    [
        'items' => [
            ['label' => 'Dashboard', 'url' => 'home', 'always' => true, 'icon' => 'bx bx-home-smile text-primary', 'active' => ['home', 'home/*', 'dashboard/*']],
            ['label' => 'Waiting for me', 'route' => 'approvals.index', 'approvals' => true, 'icon' => 'bx bx-task text-primary', 'active' => ['approvals*']],
        ],
    ],

    [
        'heading' => 'Transactions', 'class' => 'text-primary',
        'items' => [
            ['label' => 'Invoices', 'icon' => 'bx bx-receipt text-primary', 'items' => [
                ['label' => 'Invoices', 'url' => 'invoice'],
                ['label' => 'Outstanding', 'route' => 'invoices.outstanding'],
                ['label' => 'Reports', 'url' => 'invoice-report'],
            ]],
            ['label' => 'Pro Forma', 'icon' => 'bx bx-receipt text-primary', 'items' => [
                ['label' => 'Generate', 'url' => 'proforma/create'],
                ['label' => 'List', 'url' => 'proforma', 'except' => ['proforma/create']],
                ['label' => 'ProForma Clients', 'url' => 'proformaClient'],
            ]],
            ['label' => 'Receipts', 'icon' => 'bx bx-money-withdraw text-primary', 'items' => [
                ['label' => 'List', 'url' => 'receipt'],
                ['label' => 'New Receipt', 'url' => 'receipt-multi/create'],
                ['label' => 'Pending', 'url' => 'receiptPending'],
                ['label' => 'Reports', 'url' => 'receipt-report'],
                ['label' => 'Voided', 'url' => 'receipt-voided'],
                ['label' => 'Aged Receivables', 'url' => 'receivables/aged'],
                // ['label' => 'Collections', 'url' => 'collections'],
                // ['label' => 'Payments to check', 'url' => 'transaction'],
            ]],
        ],
    ],

    [
        'heading' => 'Management', 'class' => 'text-info',
        'items' => [
            ['label' => 'Clients', 'icon' => 'bx bxs-user-detail text-info', 'items' => [
                ['label' => 'New Contract', 'url' => 'client/create'],
                ['label' => 'List', 'url' => 'client', 'active' => ['client', 'client/*', 'clientStatement*'], 'except' => ['client/create']],
                ['label' => 'Terminated', 'url' => 'clientTerminated'],
                ['label' => 'Pending', 'url' => 'clientPending', 'can' => 'clients.approve_branch|clients.approve_ho'],
            ]],
            ['label' => 'Guard Attendance', 'i18n' => 'Attendance', 'route' => 'attendance.index', 'icon' => 'bx bx-calendar-check text-info', 'active' => ['attendance*']],
            ['label' => 'Employees', 'icon' => 'bx bx-user-circle text-info', 'items' => [
                ['label' => 'New Recruit', 'url' => 'employees/create'],
                ['label' => 'List', 'url' => 'employees',
                    'active' => ['employees', 'employees/*', 'employeesSalary/*', 'employeesPayInfo/*'],
                    'except' => ['employees/create']],
                ['label' => 'Pending', 'url' => 'employeesPending'],
                ['label' => 'Reports', 'url' => 'employee-report'],
                ['label' => 'HR movements', 'route' => 'employees.movements', 'active' => ['employees-movements*']],
                ['label' => 'Employee Banks', 'url' => 'employeesBank'],
                ['label' => 'Employee Cash', 'url' => 'employeesCash'],
            ]],
            ['label' => 'System Users', 'icon' => 'bx bx-user-pin text-info', 'items' => [
                ['label' => 'Register', 'url' => 'staffAdd', 'gate' => ['create', \App\Models\User::class]],
                ['label' => 'List', 'url' => 'staff', 'gate' => ['viewAny', \App\Models\User::class], 'except' => ['staffAdd']],
            ]],
            ['label' => 'Categories', 'url' => 'category', 'icon' => 'bx bx-category text-info', 'active' => ['category*']],
        ],
    ],

    [
        'heading' => 'Accounts', 'class' => 'text-danger',
        'items' => [
            ['label' => 'Accounts', 'icon' => 'bx bx-chart text-danger', 'items' => [
                ['label' => 'Bank Deposit', 'url' => 'deposit', 'active' => ['deposit*']],
                ['label' => 'Cheques', 'route' => 'cheques.index', 'active' => ['cheques*']],
                ['label' => 'Bank & cash', 'url' => 'banks', 'active' => ['banks*']],
                ['label' => 'Transfers / fund cash', 'route' => 'money.transfers', 'active' => ['money/transfers*']],
                ['label' => 'Payments', 'route' => 'money.payments', 'active' => ['money/payments*']],
                ['label' => 'Cash book (by item)', 'route' => 'money.cashbook', 'active' => ['money/cash-book*']],
                ['label' => 'Creditors (loans)', 'route' => 'creditors.index', 'active' => ['creditors*']],
            ]],
            ['label' => 'Expense', 'url' => 'expense', 'icon' => 'bx bx-credit-card text-secondary', 'active' => ['expense', 'expense/*']],
            ['label' => 'Overtime', 'icon' => 'bx bx-time-five text-danger', 'items' => [
                ['label' => 'Daily Entry', 'url' => 'overtime'],
                ['label' => 'Reports', 'url' => 'overtime-report'],
                ['label' => 'Pay-outs', 'route' => 'overtime.payouts', 'active' => ['overtime-payouts*']],
            ]],
            ['label' => 'Fleet', 'icon' => 'bx bx-car text-info', 'items' => [
                ['label' => 'Vehicles', 'route' => 'fleet.vehicles', 'active' => ['fleet/vehicles*']],
                ['label' => 'Fuel', 'route' => 'fleet.fuel', 'active' => ['fleet/fuel', 'fleet/fuel/*']],
                ['label' => 'Fuel pay-outs', 'route' => 'fleet.fuel.payouts', 'active' => ['fleet/fuel-payouts*']],
                ['label' => 'Maintenance', 'route' => 'fleet.maintenance', 'active' => ['fleet/maintenance*']],
                ['label' => 'Monthly cost', 'route' => 'fleet.report', 'active' => ['fleet/report*']],
            ]],
        ],
    ],

    [
        'heading' => 'Setup', 'class' => 'text-secondary',
        'items' => [
            ['label' => 'Setup', 'icon' => 'bx bx-cog text-secondary', 'items' => [
                ['label' => 'Offices', 'url' => 'field'],
                ['label' => 'Departments & Roles', 'url' => 'departments'],
                ['label' => 'Expense types', 'route' => 'expense-types.index', 'gate' => 'manage-expense-types', 'active' => ['expense-types*']],
                ['label' => 'Access', 'route' => 'access.index', 'gate' => 'manage-access', 'active' => ['access', 'access/*']],
            ]],
        ],
    ],

    [
        'heading' => 'Payroll',
        'items' => [
            ['label' => 'Payroll', 'icon' => 'bx bx-money-withdraw', 'items' => [
                ['label' => 'Add to Salaries', 'url' => 'salaries', 'except' => ['salaries/create']],
                ['label' => 'Upload salaries', 'url' => 'salary-upload'],
                // ['label' => 'Invoice to Payroll', 'url' => 'salariesInvPayroll'],
                ['label' => 'Transactions', 'url' => 'salariesTransaction', 'active' => ['salariesTransaction', 'salariesMonth*']],
                ['label' => 'Salaries Report', 'route' => 'salaries.report', 'active' => ['salaries-report']],
                ['label' => 'Salary budget', 'route' => 'salary-budget.index', 'active' => ['salary-budget*']],
                ['label' => 'Salary payments', 'route' => 'salary-payments.index', 'active' => ['salary-payments*']],
                ['label' => 'Absent deductions', 'route' => 'absent-deductions.index', 'active' => ['absent-deductions*']],
                // ['label' => 'Pay priority rules', 'route' => 'pay-priority.index', 'active' => ['pay-priority*']],
            ]],
        ],
    ],
];

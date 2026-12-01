<?php

/*
|--------------------------------------------------------------------------
| The company this install belongs to
|--------------------------------------------------------------------------
|
| Each company has its own install and database. Its name, address, contact
| details, logo and document prefixes are set on Company setup › Settings
| (App\Support\Company, table company_settings). The values below are only
| the fallback when a setting has never been saved.
|
| require_setup  true on a NEW company's install (.env COMPANY_REQUIRE_SETUP=true):
|                nobody can add employees, invoices or receipts until the
|                document prefixes have been saved once on the settings page,
|                so the first document is never printed with the wrong prefix.
|
| See docs/company-setup.md.
*/

return [

    'require_setup' => (bool) env('COMPANY_REQUIRE_SETUP', false),

    'defaults' => [
        'legal_name' => env('COMPANY_LEGAL_NAME', ''),
        'short_name' => env('COMPANY_SHORT_NAME', ''),
        'address' => '',
        'phone' => '',
        'email' => '',
        'invoice_email' => '',
        'website' => '',
        'tin' => '',
        'momo_number' => '',
        'momo_name' => '',
        'logo' => '',
        'employee_prefix' => env('COMPANY_EMPLOYEE_PREFIX', 'FWSS'),
        'invoice_prefix' => env('COMPANY_INVOICE_PREFIX', 'FWSSi'),
        'receipt_prefix' => env('COMPANY_RECEIPT_PREFIX', 'FWSSR'),
        'cutover_date' => '',
    ],

    // Pages that need the prefixes (they create or print numbered documents). While setup
    // is required and not done, these redirect to the settings page.
    'gated_routes' => [
        'employees.create', 'employees.store',
        'employees.import', 'employees.import.preview', 'employees.import.confirm',
        'invoice.create', 'invoice.store', 'invoice.storeDuplicate',
        'receipt.multi.create', 'receipt.multi.store',
    ],
];

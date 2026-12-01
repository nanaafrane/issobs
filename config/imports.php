<?php

/*
|--------------------------------------------------------------------------
| Excel imports: type => importer (App\Support\Imports\Importer)
|--------------------------------------------------------------------------
|
| Every kind goes upload -> preview (nothing saved) -> confirm through
| App\Support\Imports\ImportRunner. Onboarding a new company adds clients,
| opening invoices, client credit, bank and creditor balances here.
| See docs/company-setup.md.
*/

return [
    'employees' => \App\Support\Imports\Importers\EmployeesImporter::class,
];

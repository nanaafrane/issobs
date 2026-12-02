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
    // Company setup › Import data, in the order a new company does them.
    'field_offices' => \App\Support\Imports\Importers\FieldOfficesImporter::class,
    'banks' => \App\Support\Imports\Importers\BanksImporter::class,
    'services' => \App\Support\Imports\Importers\ServicesImporter::class,
    'clients' => \App\Support\Imports\Importers\ClientsImporter::class,
    'opening_invoices' => \App\Support\Imports\Importers\OpeningInvoicesImporter::class,
    'client_credit' => \App\Support\Imports\Importers\ClientCreditImporter::class,
    'creditors' => \App\Support\Imports\Importers\CreditorsImporter::class,
    'undeposited_cash' => \App\Support\Imports\Importers\UndepositedCashImporter::class,
    'vehicles' => \App\Support\Imports\Importers\VehiclesImporter::class,

    // Employees › Bulk upload (its own screen and permission).
    'employees' => \App\Support\Imports\Importers\EmployeesImporter::class,
];

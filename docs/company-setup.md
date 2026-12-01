# Company setup: settings, document prefixes and imports

Each company has its **own install and database**. Who the company is and how its documents
are numbered is set on **Company setup › Settings** (`/company/settings`, also in the user menu),
not in the code.

## Settings

| Setting | Printed on |
|---|---|
| Registered name | invoices, proformas, receipts, payslips, salary bank sheet, statements |
| Short name | guard ID cards, attendance poster, scan page, PIN slips (blank = registered name) |
| Address (one line per printed line), phone, emails, TIN | invoice / proforma / receipt headers (TIN only when filled in) |
| MoMo number and name | the payment box on invoices |
| Logo (PNG/JPG, 1 MB) | invoice, proforma, receipt and payslip prints (blank = ISSOBS logo). Saved in `public/uploads/company/` |
| Cut-over date | the day the old system's books close; opening balances are imported as at this date |
| Employee / invoice / receipt prefix | every document number: `FWSS 245`, `FWSSi1024`, `FWSSR512` |

Code and views never type a prefix or the company name. Use the helpers in `app/helpers.php`:

```php
employee_no($id)   invoice_no($id)   receipt_no($id)      // "FWSS 45", "FWSSi12", "FWSSR7"
employee_prefix()  invoice_prefix()  receipt_prefix()
employee_id_from('acm 45')                                // 45 (the company's own prefix, any case, or bare digits)
company('legal_name')   company('phone')                  // any setting
\App\Support\Company::addressLines() / addressInline() / shortName() / logoUrl()
\App\Support\Company::looksLikeAnyId($search)             // "45", "#45", "FWSSR45" in a search box
```

### Prefix rules
* Starts with a letter; letters, digits, `-` or `/`; up to 10 characters. Each kind of document has a different prefix.
* **Locked once a document carries it** (an employee, an invoice or proforma, a receipt or voided receipt),
  so a number already given to a client or a guard never changes. Before that it can still change.

### Who can change them
Permissions `setup.view`, `setup.print`, `setup.edit`, `setup.import` (module **Company setup** in `config/modules.php`).
A new install gives them to the Finance Manager (all) and the Director (view, print). On an existing install,
`php artisan db:seed --class=AccessSeeder` creates them and gives them to whoever already has the matching
subscription permission (`billing.view` → view/print, `billing.pay` → edit/import). System users have everything.

### The first company (First Watch)
The migration `2026_12_02_090000_create_company_settings_table` saves First Watch's name, address, phone,
emails, MoMo details and the `FWSS` / `FWSSi` / `FWSSR` prefixes **only on an install that already has data**,
so its prints and numbers stay as they were. Two small differences: the registered name prints without the
final full stop, and proformas print the one company phone number instead of two.

## Setting up a new company's install

1. Deploy as usual, with `COMPANY_REQUIRE_SETUP=true` in `.env`, and `php artisan migrate --seed`.
2. Sign in as the Finance Manager (or a System user) → user menu → **Company settings**. Fill in the name,
   address, contacts and logo, choose the three prefixes and the cut-over date, **Save settings**.
3. Until step 2 is saved, adding employees (form or bulk upload), invoices and receipts sends the user to the
   settings page (`App\Http\Middleware\RequireCompanySetup`, routes in `config/company.php` `gated_routes`),
   so no document is ever numbered with the wrong prefix.

## Imports (shared engine)

Every Excel import goes **upload → preview (nothing saved) → confirm** through `App\Support\Imports\ImportRunner`:

* the file is stored and the upload recorded in `data_imports` (`App\Models\DataImport`);
* the preview checks every row and keeps the counts; nothing is saved;
* confirm checks every row **again**, then saves all ready rows in **one transaction** (all or nothing),
  remembers `spreadsheet row => id created`, and refuses a second confirm;
* the error report lists the skipped rows only;
* only the person who uploaded a file can open, confirm or download it.

A kind of import is one class implementing `App\Support\Imports\Importer` (its template, reading, checking and
saving one row), listed in `config/imports.php`. Today: `employees` (`EmployeesImporter`, used by
Employees › Bulk upload, unchanged on screen). New-employee uploads that were in `employee_imports` were copied
to `data_imports` with the same ids; `employee_imports` is still used by **Bulk update**.

Next (see the onboarding proposal): clients, opening invoices, client credit, banks, creditors, undeposited cash,
vehicles, and the Onboarding hub with reconciliation and go-live.

Tests: `tests/Feature/CompanySettingsTest.php`, `ImportEngineTest.php`, `EmployeeBulkUploadTest.php`.

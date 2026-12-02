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
saving one row), listed in `config/imports.php`. New-employee uploads that were in `employee_imports` were copied
to `data_imports` with the same ids; `employee_imports` is still used by **Bulk update**.

## Company setup › Import data (`/setup/import`)

For a new company, in this order (the page lists them, with what is already done and what is already in ISSOBS):

| # | Import | Template columns (red = required) | Saved like |
|---|---|---|---|
| 1 | Field offices | **Office name**, Part of office, Office phone | Field offices › Add. A sub-office's parent can be on an earlier row. |
| 2 | Banks and cash accounts | **Account type**, **Account name**, Bank branch, Account or wallet number, Who holds the cash, Office, Offices that bank here, Balance at cut-over, Balance date | Accounts › Add, with the opening balance. "Offices that bank here" sets each office's bank. Has a control total. |
| 3 | Services | **Service name**, Counts as guards | Services › Add |
| 4 | Clients | Client code, **Business name**, Branch / site, Contact person, **Field office**, **Phone**, Phone 2, Email, Address, GPS address, **Rate**, **Day guards**, **Night guards**, **Contract start date**, State institution, Payroll category, Use credit automatically, Scope of work | Clients › Add, but **active and approved** (running contracts). Guards per shift become the staffing plan from the start month; the payroll category is set for the cut-over month. |
| 5 | Open invoices | Client code or **Client**, **Old invoice number** (or B/F), **Invoice month**, Due date, **Original total**, **Still owed**, WHT already withheld, WHT certificate no., 7% VAT already withheld, WHT still to be withheld, 7% VAT still to be withheld, Guards billed, Note | An invoice per row (below). Has a control total: the old aged-debtors total. |
| 6 | Client credit | Client code or **Client**, **Credit**, Date received, Reference | A credit-only receipt per client (below). Has a control total. Option: use it on the client's open invoices straight away. |
| 7 | Creditors | **Creditor name**, **Kind**, Owed at cut-over, Balance date, Phone, Email, Notes | Accounts › Creditors › Add (`CreditorBook::create`): what is owed becomes the opening balance. Control total. |
| 8 | Cash waiting to be banked | **Office**, Cash, MoMo, Collected on, What it is | A collection with no receipt (`collections.origin = 'opening'`): it waits on Bank Deposit and reaches a bank only on a deposit slip. Control total. |
| 9 | Vehicles | **Registration no.**, Name, **Type**, **Fuel**, **Office**, Driver employee no., Driver name, Tank, Odometer at cut-over, Status, Notes | Fleet › Vehicles › Add. Plates that differ only in spaces or dashes are the same vehicle. |
| 10 | Employees | Employees › Bulk upload | |

* Each template has an Instructions sheet (every column explained, with an example), dropdowns that list only
  what exists in this company's ISSOBS, and a "Row check" column.
* Matching is forgiving: any case, extra spaces or punctuation ("ECOBANK - Spintex" = "Ecobank Spintex"), and a
  near miss gets "did you mean …". Amounts accept "12,500.00", "GHS 12500", "(1,000)"; dates 31/12/2026,
  2026-12-31 or Excel dates; phones 0244123456 or +233 24 412 3456.
* **Control total** (banks; open invoices and client credit next): type the total from your records on the upload
  form; the preview shows whether the ready rows add up to it, and by how much they are short or over.
* **Client code** (`clients.code`, unique): the client's ID in the old system. The opening invoices and client
  credit imports will find clients by it first.
* Who: `setup.import` (Finance Manager by default; System users). Everyone else sees the list but cannot import.

### Open invoices and client credit (opening balances)

**Open invoice** → `invoices` row with `origin = 'opening'`:
* `total` = **still owed** at the cut-over date, so `outstanding = total − Σ allocations.settled` and every
  receipt, ageing, statement and aged-receivables rule works unchanged. Status `unpaid` until paid in ISSOBS.
* Kept for the record: `legacy_number` ("INV-0453", or `B/F`), `original_total`, `paid_before_golive`
  (= original − owed − tax already withheld), `wht_before_golive`, `vat7_before_golive`, `wht_certificate_ref`, `opening_note`.
* `wht_expected` / `vat7_expected`: tax still to be withheld. The receipt screen pre-fills these instead of 7.5% / 7%
  of the invoice (`Invoice::expectedWithholding()`), less what ISSOBS receipts already withheld.
* One line "Opening balance — Balance on old invoice INV-0453 (Aug 2026)"; with *Guards billed* it counts as guards.
* Due date blank = last day of the invoice month. Invoice months after the cut-over date are refused.
* Shown as "ACMi12 (old INV-0453)" on the invoice and its print, with a banner of the old figures; statement line
  "Opening invoice ACMi12 (old INV-0453) — August 2026" with the old figures in its details; found by the old number
  in the invoice search. **Cannot be edited or duplicated** (it holds a balance, not lines and VAT): pay it with a
  receipt; to correct it, delete it while nothing is paid and import again.
* One invoice holds up to GH₵999,999.99 (`invoices.total` is `decimal(8,2)`): split a bigger balance into two rows.

**Client credit** → `receipts` row with `origin = 'opening'`, **no money fields** and `total = 0`:
`opening_amount` = credit brought in, `unapplied_amount` = what is left. It is not cash received in ISSOBS: no
collection, no bank line, not in any cash or receipts-by-mode figure. The statement credits it once as
"Credit brought from the old system". It is used like any credit (Apply credit on the receipt, automatically on new
invoices, or at import with *Use the credit on each client's open invoices now*). Cannot be edited; void it to undo
(the invoices it paid reopen). One per client.

**WHT before go-live** (`/setup/wht-before-golive`, linked from Import data): every opening invoice with WHT or
7% VAT withheld in the old system; certificates still to collect first, and a box to record each certificate number
as it arrives (`setup.edit`).

## The onboarding hub, reconcile and go live

**Company setup** (`/setup/import`, user menu › Import data) is the hub: every step in order — Company settings,
the nine imports, Employees, Reconcile and go live — each done or not (an import counts as done once it was
imported or its records already exist), "12 steps, 5 done" progress, *Continue: <next step>*, and the control
totals beside it.

**Reconcile and go live** (`/setup/go-live`, `App\Support\GoLive`):

| Control | ISSOBS figure (at the cut-over date) |
|---|---|
| Receivables (open invoices) | Σ `invoices.total` of opening invoices |
| Client credit | Σ `receipts.opening_amount` of opening credit |
| Bank, cash and MoMo accounts | Σ `banks.opening_balance` |
| Cash and MoMo waiting to be banked | Σ cash + MoMo of opening collections |
| Creditors | Σ `creditors.opening_balance` |

1. The Finance Manager types each figure from the old system's reports (`setup.edit`). Each shows *Matches*, *Short*
   / *Over* by how much, or *Old figure needed*; a control with nothing on either side needs nothing.
2. Receivables by office and age band (not yet due, 1–30, 31–60, 61–90, over 90 days) as at the cut-over date, laid
   out like the old aged-debtors report, to compare office by office.
3. When everything matches, the **Finance Manager** and a **Director** each sign ("I have checked these figures
   against the old system"). A sign-off is for those figures: if anything changes afterwards (another import, a typed
   figure), it no longer counts and the page asks for it again.
4. **Go live** (Finance Manager, once both sign-offs are valid). After that the opening-balance imports (accounts,
   open invoices, client credit, creditors, cash waiting to be banked — `Imports\OpeningBalance`) are refused, and the
   cut-over date in Company settings is locked. Offices, services, clients, vehicles and employees can still be
   imported. Corrections go through the normal screens.

Kept in `company_settings`: `control_<key>`, `signoff_finance`, `signoff_director` (who, when, a hash of the
figures), `golive_at`, `golive_by`.

Adding a kind: extend `App\Support\Imports\SpreadsheetImporter` (columns as `Sheets\Column`, lists for the
dropdowns, `checkRows()`, `save()`, `existingCount()`), implement `HasControlTotal` when rows carry an amount,
and list it in `config/imports.php`. The template, reader, preview screen and error report come with it.

Not built: undoing a whole upload before go-live (today: correct with the normal screens, or delete the records
by hand while nothing depends on them).

Tests: `tests/Feature/CompanySettingsTest.php`, `ImportEngineTest.php`, `EmployeeBulkUploadTest.php`,
`CompanySetupImportsTest.php`, `OpeningBalancesTest.php`, `GoLiveTest.php`.

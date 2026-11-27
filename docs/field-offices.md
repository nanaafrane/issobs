# Field offices

Offices live in `fields` (`id`, `name`, `parent_field_id`, `bank_id`). A sub-office has a parent
office and is run by the parent office's people, as Shai Hills is run by Tema. Sub-offices are
one level deep.

## Adding, changing and removing an office

**Field offices** page (`/field`):
* **Add**: name (unique), optional *Sub-office of* (a main office), optional bank.
* **Edit**: name, bank, parent. An office that has sub-offices cannot itself become a sub-office.
* **Delete**: only when nothing belongs to the office any more. The page lists what is left: users,
  clients, employees, salaries, collections, sub-offices, and so on (every table with a `field_id`).

These used to be broken:
* saving the add form only dumped the form data (`dd()`), so no office could be added;
* opening `/field/create` created an empty office;
* editing an office wiped its bank;
* deleting an office that was in use left its data without an office.

## A new office shows up everywhere

Nothing in the code knows an office by id or name any more. Everything goes through
`App\Support\Offices`:

| | |
|---|---|
| `Offices::ordered()` | every office, each main office followed by its sub-offices |
| `Offices::idsFor($user)` | the offices a user works in: theirs and its sub-offices (`Field::managedIds`) |
| `Offices::split($rows, 'client.field_id')` | rows grouped per office, one group for **every** office (empty ones too) |
| `Offices::usage($field)` | what still belongs to an office |

Controllers with a card or total per office use `Concerns\OfficeGroups::officeGroups()`. It gives
views `$offices` (one entry per office, with its figures) and `$mine` (the signed-in user's office
and sub-offices together; head office gets `null`).

**Pages changed** (each used to have one hand-written section per office, or pick data with
`if office name == 'Accra' … 'Botwe' …`):

| Area | Pages |
|---|---|
| Receipts | list, create, pending, payments by mode (cash, cheque, MoMo, transfer), WHT, month searches |
| Invoices | outstanding (with ages), part payments, invoices by month, the month searches |
| Clients | active, pending, terminated, new client (office list) |
| Money | collections, transactions (one tab per office) |
| Payroll | salaries, create salaries, invoices vs payroll, salaries by month |
| Employees | list cards, pending, new and edit (office and client lists) |
| Other | proforma clients (office badge colour by id) |

Users in an office the old code did not name (Shai Hills, or any new office) used to get empty
pages or errors on receipts, pending receipts, "create receipt" and the client lists. They now see
their own data.

**Tema and Shai Hills**: the `[3, 7]` rules in the code are gone. The migration
`2026_11_27_180000_link_shai_hills_to_tema` records Shai Hills (7) as a sub-office of Tema (3) when
that link was not set, which is what the code assumed. Change it on the office page if it is ever
different.

## Bugs found along the way

* New-employee and edit-employee forms for Tema users loaded **clients number 3 and 7** instead of
  the clients **of** offices 3 and 7.
* The Cash payments page totalled Accra by cash paid but every other office by the whole receipt.
* Pending receipts used an unbracketed `orWhere`, which pulled every office's receipts with no
  head-office status into each office's list.
* The pending-receipts month search showed every office's receipts to branch users.
* Transactions: head office's first tab (Accra) was always empty, and branch users were sent every
  office's transactions in the page.
* The outstanding-invoices month search crashed (it never passed the age groups to the page).
* Pending employees counted any office other than ids 1–7 as "no office".

## Not changed

`resources/views/sales/dashboard.blade.php` and `resources/views/hr/dashboard.blade.php` still name
the seven offices, but no page uses them any more (the current dashboards replaced them).

Tests: `tests/Feature/NewOfficeTest.php`. It adds an office and a sub-office through the form, gives
them data, and checks every page above for head office, for a user in the new office, for a user in
the sub-office, and for Tema and Shai Hills users.

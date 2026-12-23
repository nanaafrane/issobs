# Expenses

## The screens

| Page | What it shows |
|---|---|
| **`/expense`** | Spend for the months chosen: total, waiting, to pay and paid; a card per category, then per expense type; a card for **every** office, head office (Accra) and sub-offices included. Click a category or type to see what each office spent on it. Each office card has **See all expenses**. |
| **`/expense/list`** | Every entry in a server-side table: a button per office, a card per status, type, dates, search, and an Excel file of everything that matches. Filters stay in the address. |
| **`/expense/{id}`** | One expense: details, receipt, who approved it and when, its payment, and what made it. Approve, reject, pay, edit and delete are here too. |
| **`/expense-types`** (Setup › Expense types) | Every type by category: how it is treated, on or off, add one, merge two. For whoever may **edit expenses for all offices** on the Access screen. |

The first two, and the Excel file, read `App\Support\ExpenseList`, so their figures agree.

* **Offices**: a user sees the offices their Expenses permission covers on the Access screen (`User::officeIdsFor('expenses')`).
* **Status** is one of `Expense::STATUSES`: waiting, unpaid, paid, rejected (`statusKey()` in PHP, `STATUS_SQL` in queries).
* **Rejected entries are not spend**: they are counted, never added to a total.

Tests: `tests/Feature/ExpenseScreensTest.php`, `tests/Feature/ExpenseModelTest.php`.

## The model

One `expenses` table and the three approval stages overtime, fuel and maintenance also use (`HasApprovalStages`).

| Column | Meaning |
|---|---|
| `expense_date` | The day it happened. **Every** report goes by this, dashboards included (they used the day it was typed). |
| `amount` | `decimal(15,2)`. It was `decimal(8,2)`, which refused anything from GH₵ 1,000,000. |
| `payee`, `reference` | Supplier or person, and their invoice / receipt number. The payment form fills in the payee from here. |
| `rejection_reason` | Required to reject. Cleared when the entry is changed and sent again. |
| `edited_by` | The last person who changed it. |
| `source_type`, `source_id` | What made the entry (`Expense::SOURCES`): maintenance, overtime pay-out, fuel pay-out, salary payment, creditor. Empty = typed in. A made entry cannot be edited or deleted here: change it at its source. |

### Who may do what

All from the Access screen; no role is named in the code beyond `access.head_office_approvers`.

* **Record, change, delete**: only for offices the user's `create`, `edit` or `delete` permission covers.
* **Branch review**: `approve_branch` for the office, or a head-office approver. **Head office**: `approve_ho`.
* **Your own entry**: whoever recorded it, last changed it, or gave the earlier approval leaves it to someone else **when
  someone else holds the permission too**. If nobody else does, the permission is enough, so nothing gets stuck. Today only the
  Finance Manager holds `approve_ho`, so they can still approve their own entries: give a second person "Approve (head office)"
  on Expenses and the two-person check starts by itself.
* The approvals inbox and bell follow the same rule. An entry a branch manager recorded, in an office with no other branch
  approver, shows in head office's list.

### Types

One type per name for every office. Each has a **category** and a **treatment** (`ExpenseTypeBook::TREATMENTS`):

| Treatment | Counts as expenses on the dashboards? |
|---|---|
| Cost | Yes |
| Salaries, Tax & SSNIT | No: already in payroll cost. Office contribution used to take salaries off twice, as payroll and again as the "Salaries" expense made when they are paid. |
| Advance to staff, Loan | No: the money comes back, or is owed. |

`/expense` shows everything spent, and says how much of it is cost.

* `ExpenseType::named('Fuel')` is how the system finds a type to book to. It follows merges.
* Overtime, Fuel, Salaries and Vehicle Repairs & Maintenance are used by the system: they keep their name and stay on.
* A merged type is kept, switched off, pointing at the one that replaced it (`merged_into_id`). A merge cannot be undone.
* `expense_types.scope` (head office / offices) is no longer used.

### The upgrade (migration `2026_12_23_110000`)

Back up first: merging types cannot be undone. It widens the amount, links existing entries to what made them, dates undated entries by the day they were
recorded, gives types a category and treatment by name, and merges types with the same name.

### Settings

`EXPENSE_RECEIPT_FROM=500` in `.env` makes a picture of the receipt compulsory from that amount. Unset: never compulsory.

### Left for Finance to decide

* Which other types to merge (Salary / Salaries; Vehicle / Vehicle Expense / Motor Repairs…) and whether the treatments set by name are right.
* Hostels are still types named after places. With hostel entries recorded under the right office, they can be merged into "Hostel Expense".

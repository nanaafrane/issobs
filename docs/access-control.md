# Access control: modules, actions and scopes

Replacing the hard-coded `hasRole([...])` / `hasPermission('Dept')` checks (about 430 of them)
with permissions that an HR Manager or System user can change on screen.

## The idea

| | What it is | Used for |
|---|---|---|
| **Department** | Where someone sits | Which dashboard `/home` opens. Nothing else, once the switch-over is done. |
| **Role** | A preset bundle of permissions | Starting point for everyone holding it |
| **Permission** | `<module>.<action>`, given with a **scope** | Every check: `$user->canDo('receipts.approve_ho')` |

* **Modules and actions** are listed once, in `config/modules.php`. Every module has `view` and
  `print` (print, PDF and Excel export). Most have `create`, `edit` and `delete`, and some have
  extra actions such as `approve_branch`, `approve_ho`, `void`, `pay` or `view_pay`. The file also
  lists each module's controllers, so route checks can find a request's module.
* **Scope**: `office` (the user's own office, `users.field_id`), `group` (offices in the same
  group, `Field::managedIds()`), or `all`.
* **Reports**: business modules also have `reports`: their report and statement pages
  (`config/modules.php` lists them per module), without opening the records themselves.
  Report pages accept `reports` **or** `view`, so everyone who could open them still can.
* **Presets** on the screens: *No access*, *Reports* (`reports`, `print`), *View & print*
  (`view`, `print`, `reports`) and *Full* (every action except approvals). Approvals are always ticked one by one.

### What a user can do (`App\Support\Access\Access`)

1. Everything their role gives: grants for the role in any department, plus grants for the role
   in the user's own department (`role_permission.department_id`). Today "Manager" means
   different things in HR, Administration and Operations, so the department part is needed.
   When grants overlap, the wider scope wins.
2. Then the user's own exceptions (`user_permission`): **deny** takes a permission away; **allow**
   adds it or changes its scope. An allow with no scope keeps the role's scope, or the narrowest one.
3. Users in the **System** department can do everything, everywhere.

This is worked out once per user per request. Call `Access::flush()` after changing a role,
department or grant.

```php
$user->canDo('receipts.create');             // bool
$user->accessScope('receipts.approve_branch'); // 'office' | 'group' | 'all' | null
$user->access()->level('payroll');            // 'none' | 'view' | 'full' | 'custom'
$user->access()->allowsAt('clients.view', 'group');
```

## Tables

| Table | |
|---|---|
| `permissions` | One row per `<module>.<action>`; kept in step with `config/modules.php` by `AccessSeeder` |
| `role_permission` | role, optional department, permission, scope |
| `user_permission` | user, permission, `allow`/`deny`, scope, who granted it |
| `permission_audits` | who changed which role/user, grants before and after (written by the screens, step 5) |

## Staff accounts (done)

Before this change, the `/staff...` routes only checked that someone was signed in, and
`HomeController::update()` saved the whole request. That meant any user could make themselves
Finance Manager, create users, or reset anyone's password. `App\Policies\UserPolicy` now applies:

* **Managing staff**: the System department, an HR Manager (Manager in HR), or anyone given
  `users.manage_access`. This covers the staff list, creating users, editing other users,
  changing department, role or office, and resetting other users' passwords.
* **Everyone** can still view and edit their own profile (name, email, phone, gender, photo) and
  change their own password. They cannot change their own department, role or office; those
  fields are disabled on their edit form and ignored if sent anyway.
* Only System users can put someone in the System department.

## Switching over, step by step

1. ✅ Staff accounts locked down (above).
2. ✅ Tables, `config/modules.php`, `Access`, `User::canDo()`, `AccessSeeder` (today's access as
   role grants) and `php artisan access:report`. **No other screen uses the new permissions yet.**
3. ✅ Route checks (`CheckModulePermission`, in **log** mode by default), a Gate per permission,
   and the `access:routes`, `access:denials` and `access:reseed` commands. See below.
4. ✅ Switch modules over one at a time: the side menu first (one menu built from
   `config/modules.php` instead of the three copied side-nav partials), then controllers, then
   views, with feature tests for each module. **Done so far** (see "Step 4 progress" below):
   the side menu; banking and creditors; payroll's pay-rules pages; receipts; expenses,
   overtime and fleet; approvals; dashboards; clients and employees; every page's menu;
   payroll, invoices, attendance and users. **Every module is switched over.**
   going down to zero. `ApprovalInbox` moves to `*.approve_branch` / `*.approve_ho`.
5. ✅ Screens: **Access by role** and **Access by user** (`/access`). See below.
6. ✅ `hasRole()`, `hasPermission()` and `hasNotRole()` are deleted.
   `tests/Feature/OrganisationKeysTest::test_no_check_by_role_or_department_name` fails if a
   role or department name check comes back (it finds 414 in the code before this work).

Before step 4: departments and roles have stable keys, and no numeric role or department ID is
left in the code (docs/organisation.md). Where code must know what a role *is*, it uses
`$user->roleIs(Role::...)`; checks of what someone *may do* become permissions here.

## Directors, the Executive dashboard, head-office approvals

**Directors see reports only** (since 2026-11-27): `reports` and `print` in every module,
`employees.view_pay`, `billing.view`, and `payroll.approve_ho` ("Approve pay lists"). They have
no other approvals, no lists of records, and no changes.
* Their route checks are **always enforced**, even in log mode (`config/access.php`
  `enforce_roles`, `.env` `ACCESS_ENFORCE_ROLES=Director`).
* Head-office approval of receipts, expenses, overtime, fuel and maintenance, and the approvals
  inbox, now come from one list: `config/access.php` `head_office_approvers` (Finance Manager),
  through `App\Support\Access\HeadOffice`. Pay lists still use `App\Support\PayList` (Finance
  Manager, Director). Bank deposits and corrections are Invoice / Finance Manager only.
* Declining receipts (`receiptChannels`) had no check at all; it now needs a head-office approver.
* **Reports cover every office** for System users and the roles in `config/access.php`
  `all_office_report_roles` (Finance Manager, Director), through `App\Support\Access\ReportScope`.
  This applies to the receipt report (with its per-office drill-down), salaries, employee
  movements, fleet and the cash book. Other roles keep the offices they had.
* **Report drill-downs** (the pop-ups behind "By field office", client, collector, issuer,
  reason, employee: `…Details` routes) and Outstanding invoices need `reports` **or** `view`,
  like the report pages.
* **No dead ends:** links and buttons on report pages that the user would be refused show as
  plain text or are hidden (`App\Support\Access\Reach`, the same check the routes make).
  Read-only users (Directors, auditors) get the Executive menu on every page: their dashboard and
  their reports. Nothing changes for users whose checks are only logged.
* Paying the subscription is unchanged: `config/subscription.php` `billing_roles` still
  includes Director.

**Executive dashboard** (`/dashboard/executive`, `App\Support\Dashboards\ExecutiveDashboard`):
* the headline figures of the Accounts, HR and Operations dashboards, with the same period and
  office filters;
* a tile with the report links of every module the user has `reports` for;
* **Pay lists waiting for you**, for anyone who can approve pay lists.

Read-only users (no create / edit / delete / void / reverse / pay / terminate in any module,
such as Directors and auditors) open on it at `/home`. Everyone with a report has it as a tab.
System users have every dashboard, and open on the System console (`docs/system-console.md`).

**Upgrading a seeded database**: `php artisan migrate`, then
`php artisan db:seed --class=AccessSeeder`. When a new permission first appears, everyone who
held the related one gets it: `reports` goes to holders of `view`, and `payroll.approve_ho`
goes to holders of `payroll.pay`. Then `php artisan access:reseed Director` to give the
Director the reports-only profile.

## Step 4 progress

### The side menu (done)

`config/menu.php` is the one menu (`partials/side_nav`; the three old partials now just
include it). A link shows when the user holds the permission **its page** needs: the
permission comes from the route (`RoutePermission`), so the menu and the route check cannot
disagree. Give someone `fleet.view` on the Access screen and Fleet appears in their menu.

The old menus were the only thing hiding most pages: a page left out of someone's menu still
opened if they typed its address. Those pages are closed module by module, as each is
switched over and enforced. Until then, the menu shows what the grants say, not what the old
menus happened to show. Notable changes for the standard roles:

* Director: report pages only (the list pages were refused already).
* Admin Assistant: no Employees links (no employee grant).
* "Pending" lists only for those who approve them (`approve_branch` / `approve_ho`).
* Finance Manager: no "New Recruit": employees a Finance Manager adds get no status
  (EmployeeCreator) and appear in no list. The invoice officer keeps it.
* Officers in Operations: Guard Attendance, by permission now (they mark attendance).

Every page now uses this menu, the dashboards included (the copied menus in about 27 views,
`dashboards/nav/*` and the read-only "Executive" menu are gone). Only the System console
keeps its own. "Waiting for me" shows when the user has something to approve; System Users
follows the user policy (`users.create` / `users.manage_access`).

### Switched-over modules (`config/access.php` `switched`)

A switched-over module's controllers no longer check roles: the route check is its only
check, so it is enforced in every `ACCESS_MODE`, even `off`. Buttons on its pages ask the
same permissions (`canDo('banking.reverse')`).

* **banking** (bank & cash, deposits, transfers, payments, cash book) and **creditors**:
  view / create / edit for the invoice officer and Finance Manager; corrections (reverse,
  adjust, close an account, "already banked") are `banking.reverse` / `creditors.reverse`,
  the Finance Manager's. Deposits need `banking.create`. Client payments still to be checked
  (`/transaction`) moved to receipts, where branch staff hold `receipts.view`.
  `tests/Feature/BankingAccessTest` lists every difference from the old role lists: the
  Internal Auditor and Officers can now read bank pages (their `banking.view` grant said so;
  untick it on the Access screen if they should not), and branch roles no longer reach the
  company bank balances or the deposit form.
* **Payroll › Absent deductions, Pay priority rules**: `payroll.rules` (Finance Manager).
* **receipts** (receipts, collections, payments to check): no role checks left.
  - *Every office or only mine*: lists show every office when the user's receipts
    permission is for all offices (`$user->seesEveryOffice('receipts')`), else their office
    and its sub-offices.
  - *Approval routing* (`ReceiptWorkflow`): `approve_ho` holders' receipts are approved at
    once; `approve_branch` holders' go to head office; anyone who makes receipts for their
    own offices only goes to a branch approver first. "Send to" lists whoever holds the next
    approval for that office (`Access::holders()`).
  - Branch approval is checked on the server for the receipt's office (it was not checked).
  - Correcting a receipt or applying a client's credit: whoever makes receipts (an approved
    one goes back for approval). Void: `receipts.void`.
  - `tests/Feature/ReceiptsAccessTest` pins what each standard role reaches. Managers in HR
    and Operations and Field Managers have no receipts grant, so they no longer reach
    receipt pages (before, anyone signed in did). Admin Assistants in HR now send their
    receipts to the branch manager first, as the form already offered.

* **expenses, overtime, fleet**: no role checks left.
  - Pay-outs (fuel, overtime), salary funding, "Pay" on expenses, the default overtime rate
    and maintenance types pay from a bank: `banking.create`; cancelling a pay-out:
    `banking.reverse`. Their routes ask only the module's view. `BankController::VIEW_ROLES`
    and `CORRECT_ROLES` are gone.
  - "Every office": the module's permission scope (`seesEveryOffice('overtime')`).
  - `tests/Feature/FleetOvertimeExpensesAccessTest` pins what each standard role reaches.
    Branch Admin Assistants and Officers reach none of the three (the old menus never
    offered them); HR Managers keep overtime but no longer give branch review (it was
    "any Manager in the office group"): grant `overtime.approve_branch` if they should.

* **clients, employees**: no role checks left.
  - New and changed clients and employees start where their maker's permissions put them
    (`App\Support\Approvals\TwoStage`, shared with receipts): `approve_ho` approved at
    once, `approve_branch` to head office, makers for their own offices to a branch approver,
    anyone else to head office (before, their records got no status and showed in no list).
    An edit by someone outside the approval changes no approval status.
  - "Send to" lists are whoever holds the next approval for that office.
  - Approval posts (`clientAproval`, `employeesAproval`) check `approve_branch` for each
    record's office and `approve_ho` for head office (clients were not checked at all).
  - Salary details: `employees.view_pay`. Pay categories and pay-priority links:
    `payroll.rules`. Deleting a client: `clients.delete`. Cash verification: `approve_ho`.
  - Branch Admin Assistants get clients and employees view / create / edit for their office
    (they always added them; the migration adds the grant). HR Managers' new employees are
    approved at once (they hold `approve_ho`). `tests/Feature/ClientsEmployeesAccessTest`.

* **payroll, invoices, attendance, users**: no role checks left.
  - Pay lists: saving `payroll.create`, confirming / going beyond the funds
    `payroll.approve_ho`. Holds, top-ups, payment runs: `payroll.pay`.
    Unapproving an approved salary: the Finance Manager only (`config/access.php`
    `salary_unapprovers`, plus `payroll.pay`), with a note, on the Bank, MoMo and Client salary pages, whether
    the payment is open or closed (`App\Support\SalaryUnapproval`; kept in `salary_unapprovals`).
    Replacing a guard ticked by mistake in a closed payment with the one really paid: the
    same people, from the payment's card (`App\Support\SalaryReplacement`).
    Deleting unpaid salary lines: `payroll.edit` (there was no check). Salary uploads:
    `payroll.create` to check, `payroll.edit` to apply.
  - Salary figures (the `view-salaries` gate): `employees.view_pay` (it was "not a Manager").
  - Attendance: every client when the attendance permission is for every office
    (`Roster::seesAllClients`). Admin Assistants have no attendance permission, so they no
    longer mark attendance for their office's clients: grant it if they should.
  - Billing (subscription page, Pay): `billing.view`. Config lists of role names
    (`enforce_roles`, `head_office_approvers`, `all_office_report_roles`) match a role's
    key or name, so renaming a role keeps them working.
  - `tests/Feature/PayrollInvoicesAttendanceUsersAccessTest`.

With every module switched over, `ACCESS_MODE` / `ACCESS_ENFORCE` only matter for a module on
trial (`ACCESS_TRIAL`).

### Approvals (done)

Who approves follows the permissions, whatever the role or department is called:

* Stage 2 / branch approval: `<module>.approve_branch` covering the record's office (its
  scope: office, group, all). Stage 3 / head office: `<module>.approve_ho` (or
  `head_office_approvers`). Head-office approvers also take branch review where no branch
  approver covers the office.
* The approvals inbox (`ApprovalInbox`) lists exactly that, for expenses, overtime, fuel,
  maintenance, receipts, clients and employees. A role made on screen (a "Branch Manager"
  with `receipts.approve_branch`, group) gets its offices' approvals with no code change.

### Dashboards (done)

The dashboards a user gets follow their permissions (`DashboardContext::boardsFor`):

* View-only access (only view / print / reports ticked) opens on the view-only dashboard,
  whatever the role or department is called, with or without "reports" ticked.
* The Accounts, HR and Operations boards go to whoever can read one of their modules
  (`BOARD_MODULES`); the department rules from before still add theirs.
* A role with no access at all is told so, instead of "no dashboard for your department".

### Receipts: delete before approval

While head office has not approved a receipt, whoever makes receipts for its office can
delete it (receipt page › Delete, with a reason). Everything it posted is undone, as for a
void, and a copy is kept under Receipts › Voided marked "Deleted before approval". Once
approved, only a void (`receipts.void`).

### Deploying a switched-over module

Set `ACCESS_TRIAL=receipts,expenses,overtime,fleet,clients,employees,payroll,invoices,attendance,users` (comma-separated) for a few days: the module is logged, not
refused. `php artisan access:denials` then lists anyone the new checks would refuse, e.g. a
company's own role with no grant. Fix the grants on the Access screen, then remove
`ACCESS_TRIAL`.

`BankController::VIEW_ROLES` / `CORRECT_ROLES` are still used by fleet, overtime and salary
funding until those modules switch over.

## The access screens (step 5)

Open to System users, HR Managers, and anyone given `users.manage_access` (Gate
`manage-access`). Links: "Access" in the staff, HR and Departments & Roles menus; "Permissions"
next to each role on Departments & Roles; "Access" next to each user in the staff list; and
"Modules & actions" on a user's edit page.

| Page | |
|---|---|
| `/access` | **By role**: every role against every module (· none, View, Full, Custom, ✓✓ approves), with a link for each department that has extra permissions for the role. **By user**: what each person can actually do, with a count of their exceptions and a search box. |
| `/access/roles/{role}` | The role's grid. "Applies to" switches between *everyone with this role* and *only in one department*. A department layer adds to the role-wide grants, which show ticked and locked (🔗). |
| `/access/users/{user}` | What the person can do, with what the role gives shown on each row. Changes are saved as exceptions for that person only: rows that differ from the role are highlighted, additions are green, and removals are struck through. **Reset to role** removes every exception. |

Each grid row is one module:
* **Access**: None, View & print, Full (every action except approvals), or Custom (tick actions
  one by one). Ticking any action also ticks View.
* **Approvals**: ticked one by one (branch and head office).
* **Offices**: own office, office group, or all offices. There is one scope per module.

Rules (`App\Support\Access\AccessEditor`):
* you can only give or take away permissions you hold yourself, at your own office scope or
  narrower. Others are greyed out and stay exactly as they were. System users can change
  everything;
* nobody changes their own access or their own role's permissions (except System users);
* System-department users can do everything, so there is nothing to set for them;
* every save is written to `permission_audits` and shown under **Recent changes**.

So an HR Manager can only hand out what an HR Manager has. To let HR assign finance modules,
a System user gives the HR Manager role (or one HR person) those modules first.

## Route checks (step 3)

`App\Http\Middleware\CheckModulePermission` runs on every `web` and `api` request. If the
route's controller belongs to a module, the signed-in user needs the permission
`App\Support\Access\RoutePermission` names for it. Guests are left to `auth`, and routes
outside the modules (home, dashboards, `/approvals`, guard scan pages) are not checked.

**Which permission a route needs** comes from `config/access.php` `routes` when the route is
listed there. Otherwise it comes from the method name and HTTP verb:

| Route | Needs |
|---|---|
| export / print / pdf / excel / poster / id cards / template | `print` |
| terminate / reinstate | `terminate` (or `edit` if the module has none) |
| destroy / delete | `delete` |
| non-GET approve / decide / confirm / reject / aproval | `approve_branch` **or** `approve_ho` |
| non-GET void / reverse / cancel / undo / give back | `void` or `reverse` (else `edit`) |
| non-GET pay / disburse / send money / repay / clear payment | `pay` (else `edit`) |
| GET create forms / GET edit | `create` / `edit` |
| any other GET | `view` |
| store / create / upload / generate / duplicate | `create` |
| any other POST, PUT, PATCH | `edit` |

`php artisan access:routes` lists every route with what it needs. Use `--module=receipts` for
one module, or `--unchecked` for the routes that are not checked. When a line is wrong, add the
route to `config/access.php` `routes`. A value of `null` means no module check, for shared
lookups and provider callbacks.

**Modes** (`config/access.php`, `.env`):

| `ACCESS_MODE` | |
|---|---|
| `log` (default) | Nobody is refused. Each refusal that *would* happen is counted in `access_denials` (one row per user, permission and route). Modules in `ACCESS_ENFORCE` are refused for real. |
| `enforce` | Every module is refused for real (403). |
| `off` | No route checks. |

**Views**: every permission is a Gate, so `@can('receipts.create')` works, and so do
`Gate::allows('payroll.pay')` and `$user->can('clients.edit')`. Pass a record or an office id to
check its office as well: `@can('receipts.approve_branch', $receipt)`. That uses the record's
`field_id`, or its client's. A record with no office is reached only with scope `all`.

### Rolling out, one module at a time

1. Deploy with `ACCESS_MODE=log`. Let people work normally for a few days.
2. `php artisan access:denials --module=receipts`. For each line, decide:
   * they **should** be able to do it → give the role the permission. Correct
     `AccessSeeder::PROFILES`, then `php artisan access:reseed "Role name"`. Until the
     screens exist, a single person can be given a `user_permission` row instead;
   * the route **needs a different permission** → add it to `config/access.php` `routes`;
   * they **should not** be able to → leave it. Enforcing will refuse them.
3. `ACCESS_ENFORCE=receipts` (then `receipts,clients`, ...), then `php artisan config:clear`.
   `access:denials --clear --module=receipts` starts that module's count again.
4. When every module is listed, set `ACCESS_MODE=enforce`.

Route checks are per module and action. Office scope is checked where a page passes a record to
`@can`, and in the queries switched over in step 4 (`visibleTo($user)`). Finer rules that stay
inside controllers for now, such as only Finance Manager / Director confirming a pay list,
keep working alongside the route checks.

## Deploying steps 1–2

```bash
php artisan migrate
php artisan db:seed --class=AccessSeeder
php artisan access:report                 # every user × module: · / view / full / custom
php artisan access:report --user=someone@example.com
```

Step 3 adds `access_denials` (`php artisan migrate`). If the seeder was already run for steps
1–2, re-seed the Director (their profile now includes `payroll.pay`):
`php artisan access:reseed Director`.

The seeder only gives grants to roles that have none yet, so running it again never undoes
changes made later on the screens. Roles it does not know, and combinations such as "Manager in
Accounts", get nothing and are listed as warnings. Check those in the report. Until step 4
nothing reads these grants, so they cannot lock anyone out.

`AccessSeeder::PROFILES` is read from today's checks and is a close match, not a proven one.
Each module's profile is confirmed, and corrected if needed, when that module is switched over
in step 4: the module's tests must show the same people can do the same things before and after.

Tests: `tests/Feature/AccessControlTest.php`, `tests/Feature/RoutePermissionTest.php`,
`tests/Feature/AccessScreensTest.php`, `tests/Feature/ExecutiveAndSystemTest.php`.

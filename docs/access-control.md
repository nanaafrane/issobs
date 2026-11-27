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
* **Presets** on the screens: *No access*, *View & print* (`view`, `print`) and *Full* (every
  action except approvals). Approvals are always ticked one by one.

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
3. Register a Gate per permission (`@can('receipts.create')`), a `Gate::before` for System
   users, and route middleware that maps resource methods to actions: index/show → `view`,
   export/pdf/print → `print`, store → `create`, update → `edit`, destroy → `delete`.
4. Switch modules over one at a time: the side menu first (one menu built from
   `config/modules.php` instead of the three copied side-nav partials), then controllers, then
   views, with feature tests for each module. Progress is `grep -rc hasRole app resources`
   going down to zero. `ApprovalInbox` moves to `*.approve_branch` / `*.approve_ho`.
5. Screens: **Roles → Permissions** (a grid of modules against None / View & print / Full, with
   approval ticks and scope) and **Users → Access** (the role's grid with this user's
   exceptions highlighted, and "Reset to role"). Nobody can give more than they have, nobody
   edits their own access, and every change goes to `permission_audits`.
6. Remove `hasRole()` and `hasPermission()`.

## Deploying steps 1–2

```bash
php artisan migrate
php artisan db:seed --class=AccessSeeder
php artisan access:report                 # every user × module: · / view / full / custom
php artisan access:report --user=someone@example.com
```

The seeder only gives grants to roles that have none yet, so running it again never undoes
changes made later on the screens. Roles it does not know, and combinations such as "Manager in
Accounts", get nothing and are listed as warnings. Check those in the report. Until step 4
nothing reads these grants, so they cannot lock anyone out.

`AccessSeeder::PROFILES` is read from today's checks and is a close match, not a proven one.
Each module's profile is confirmed, and corrected if needed, when that module is switched over
in step 4: the module's tests must show the same people can do the same things before and after.

Tests: `tests/Feature/AccessControlTest.php`.

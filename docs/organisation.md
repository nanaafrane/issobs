# Departments and roles: stable keys

Code never refers to a department or role by its **ID** (IDs differ at every company's install:
Guard is role 7 at First Watch but role 8 on a fresh install) or by its **name** (people rename
roles on the Departments & Roles screen). It refers to them by a **key**, the same everywhere:

```php
$user->roleIs(Role::MANAGER)                              // what the user's role is
$user->inDepartment(Department::ADMINISTRATION, Department::HR)
User::withRoleKey(Role::INVOICE_OFFICER, Department::ACCOUNTS)->first()
Role::idOf(Role::GUARD)       // this install's ID; throws, naming roles:keys, when missing
Role::idsOf(Role::GUARD)      // [] when missing: whereIn('role_id', ...) then matches no one
```

Keys say what a role **is** (a guard, the Finance Manager). What someone **may do** is a
permission (`$user->canDo('receipts.approve_ho')`, docs/access-control.md); new checks should be
permissions. The approval routing (who a new employee, client or receipt is sent to) still
uses keys, exactly as the old IDs did; it moves to permissions with each module (access-control
step 4).

`tests/Feature/OrganisationKeysTest` fails if a numeric role or department ID comes back into
`app/`.

## The standard set (`App\Support\Organisation`)

| Departments | key | | Roles | key |
|---|---|---|---|---|
| System | `system` | | Invoice | `invoice_officer` |
| Guest | `guest` | | Finance Manager | `finance_manager` |
| Accounts | `accounts` | | Manager | `manager` |
| HR | `hr` | | Admin Assistant | `admin_assistant` |
| Operations | `operations` | | Officer | `officer` |
| Administration (the field offices) | `administration` | | Director | `director` |
| | | | Internal Auditor | `internal_auditor` |
| | | | Guard | `guard` |
| | | | Driver | `driver` |
| | | | Rider | `rider` |

A company can add its own departments and roles; they have no key and nothing in the code
depends on them. Rows the system relies on show a **Standard** badge on the Departments & Roles
screen. Renaming one is fine. No form can set or change a key.

## How rows get their keys

- **The migration** (`add_key_to_roles_and_departments`) keys existing rows by name, ignoring
  case and extra spaces, plus a few known other names ("Human Resources", "Security Guard").
  It never overwrites a key and never puts a key on two rows.
- **A new row** whose name is a standard name gets that key if no row has it yet.
- **A new install**: `php artisan db:seed` creates the standard set (OrganisationSeeder) and
  then its default permissions (AccessSeeder). `php artisan roles:keys --standard` does the same
  for the standard set on an existing install, without renaming anything.

## `php artisan roles:keys`

Lists every department and role with its key and number of users, and says which standard ones
are missing.

```
php artisan roles:keys                                   # list
php artisan roles:keys --set=role:27=admin_assistant     # put a key on a row (moves it off any other)
php artisan roles:keys --set=role:41=                    # remove a key
php artisan roles:keys --standard                        # add the missing standard rows
php artisan roles:keys --first-watch                     # First Watch only, see below
```

### First Watch: check before going live

The old code hard-coded First Watch's IDs:

| | IDs |
|---|---|
| Departments | 1 Accounts, 3 Guest, 4 HR, 6 Operations, 7 Administration |
| Roles | 1 Invoice, 2 Finance Manager, 3 Manager, 7 Guard, 27 Admin Assistant |

After deploying, run `php artisan roles:keys --first-watch`. It exits with an error, naming the
fix, if any of these keys is not on that ID, for example because role 27 was renamed and the
migration could not find it by name. When it says **Every key matches the IDs the old code
used**, routing is exactly as before.

## Behaviour changes

- **Guards are the Guard role.** "Total guards" (clients page) and "guards at this client"
  counted everyone in department 6 (Operations). They now count role `guard`, as the dashboards
  and payroll already did. Operations staff who are not guards are no longer counted.
- Everything else is routed as before: `tests/Feature/OrganisationRoutingTest` was written
  against the old code and passes unchanged.

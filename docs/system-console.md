# System console

`/system`, for users in the **System** department. They have every permission, including the
`system` module's own: `system.view` (health, browse data), `system.print` (CSV export),
`system.edit` (change any data) and `system.maintenance`. `/home` sends System users here.
The old `system.dashboard` view crashed with a 500 error because it was never given its data.

| Page | |
|---|---|
| **Health** `/system` | Users per department, tables, failed jobs, the latest ERROR lines of `storage/logs`, access-check mode and refusals (last 7 days), recent permission and data changes, the Laravel / PHP / environment details (warns if debug is on in production), links to every dashboard. |
| **Data** `/system/data` | Every table of the app's database, with row count, size and whether it can be edited. |
| **Browse** `/system/data/{table}` | 50 rows a page, sortable columns, search across the text columns, or an exact match on one column (`NULL` for empty). **CSV** exports the filtered rows (up to 50,000). |
| **Row** `/system/data/{table}/row/{id}` | Every column, editable, with a NULL tick for nullable ones. **Delete this row** is below the form, and the row's change history below that. **Add a row** on the browse page opens the same form empty. |
| **Change log** `/system/changes` | Every change made in the console: who, when, what changed (before → after), and why. **Revert** / **Restore** undoes one. |
| **Maintenance** `/system/maintenance` | Clear caches; sync permissions with `config/modules.php`; reset a role to its standard permissions; clear the recorded access refusals. Each one asks why and goes into the change log. |

## Changing data directly

Free editing of any field, any row, any table, with these safety nets
(`App\Support\System\DataEditor`):

* **It skips the app's rules.** Balances, ledgers, invoice totals and approval stages that
  depend on a row are **not** recalculated. Prefer the normal screens when one exists.
* **A reason is required** for every insert, edit, delete, revert and maintenance action.
* **Everything is logged** in `data_changes`: who, when, why, and the row before and after.
  For an edit, only the changed columns are logged.
* **Revert / restore**: an edit is put back (only if those fields still hold what it wrote;
  otherwise revert the later change first), an added row is removed, and a deleted row is
  put back with the same id. A revert is itself a logged change, and each change can only be
  reverted once.
* **Secret columns** (`password`, `remember_token`, `*_token`, `secret`, `api_key`, `pin`...)
  are never shown on the pages or in CSV exports. Leave the box empty to keep the value. A value
  typed into a `password` column is stored hashed. The log keeps these values encrypted, so a
  revert can put them back without anyone seeing them.
* **Cannot be changed here:** `data_changes` (the log itself) and `migrations`; the primary key
  of an existing row; tables without a single-column primary key (they can be browsed).
* The database still enforces its own rules (unique keys, foreign keys, NOT NULL). A refused
  change shows the database's message and changes nothing.

Tests: `tests/Feature/ExecutiveAndSystemTest.php`.

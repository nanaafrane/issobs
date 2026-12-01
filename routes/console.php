<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 | Payment priority. Run recompute once after migrating, and after bulk data fixes.
 | Editing a PayPriorityRule model recomputes automatically.
 */
Artisan::command('pay-priority:recompute', function () {
    $e = \App\Support\PayPriority::recomputeEmployees();
    $s = \App\Support\PayPriority::recomputeSalaries();
    $this->info("Updated {$e} employee(s) and {$s} unpaid salary row(s).");
})->purpose('Re-evaluate payment priority for employees and unpaid salaries');

Artisan::command('pay-priority:audit {--unmatched : Only list locations that match no rule}', function () {
    // Every distinct location actually stored for clients that have rules, with the result.
    // Use it to spot spellings the rules miss; add them on Payroll -> Pay priority rules -> Location spellings.
    $clientIds = \App\Support\PayPriority::ruleClientIds();
    $rows = \Illuminate\Support\Facades\DB::table('employees')
        ->whereIn('client_id', $clientIds ?: [0])
        ->whereIn('status', ['Active', 'Re-Instate'])
        ->selectRaw('client_id, field_id, location, COUNT(*) as people')
        ->groupBy('client_id', 'field_id', 'location')
        ->orderBy('client_id')->orderBy('location')
        ->get();

    $table = [];
    foreach ($rows as $r) {
        [$level] = \App\Support\PayPriority::evaluate($r->client_id, $r->field_id, $r->location, null);
        if ($this->option('unmatched') && $level > 0) {
            continue;
        }
        $table[] = [$r->client_id, $r->field_id, $r->location, \App\Support\PayPriority::normalise($r->location),
            $level ? \App\Support\PayPriority::LABELS[$level] : '-', $r->people];
    }
    $this->table(['Client', 'Field', 'Stored location', 'Normalised', 'Result (location rules)', 'Employees'], $table);
    $this->comment('Gender-only rules are not shown here: they do not depend on location.');

    // Link to category::DEFAULT_A_CLIENT_IDS, checked both ways.
    $scope = \App\Support\PayPriority::scopeClientIds();
    $ruleClients = \Illuminate\Support\Facades\DB::table('pay_priority_rules')->where('active', true)
        ->distinct()->pluck('client_id')->map(fn ($id) => (int) $id)->all();
    $noRules = array_values(array_diff($scope, $ruleClients));
    $ignored = array_values(array_diff($ruleClients, $scope));
    $this->newLine();
    $this->info('Default Category A clients: ' . count($scope) . ', with pay rules: ' . count(array_intersect($scope, $ruleClients)));
    if ($noRules) {
        $this->warn('Category A clients with NO pay rule (confirm this is intended): ' . implode(', ', $noRules));
    }
    if ($ignored) {
        $this->error('Rules IGNORED because the client is not in DEFAULT_A_CLIENT_IDS: ' . implode(', ', $ignored));
    }
})->purpose('List stored locations for rule clients and whether they match');

/*
 | Receipts: re-derive every invoice's status and balance from its receipts.
 | Dry run by default — prints a summary and writes a CSV of every invoice that
 | is wrong. Back up the database, review the CSV, then run again with --apply.
 */
Artisan::command('receipts:recompute
        {--apply : Write the corrections (default is a dry run)}
        {--reopen-short : Also reopen invoices marked completed that receipts do not fully cover}
        {--overpayments-to-credit : Move overpaid cash off invoices into the receipt\'s client credit}
        {--client= : Only this client id}', function () {
    $apply = (bool) $this->option('apply');
    $result = app(\App\Services\Receipts\BalanceRecompute::class)->run(
        $apply,
        (bool) $this->option('reopen-short'),
        (bool) $this->option('overpayments-to-credit'),
        $this->option('client') ? (int) $this->option('client') : null,
    );

    $this->info($apply ? 'APPLIED' : 'DRY RUN — nothing changed. Add --apply to write.');
    if ($result['missing_allocations']) {
        $this->warn($result['missing_allocations'] . ' receipt(s) had no allocation line' . ($apply ? ' — created.' : ' — will be created on --apply.'));
    }
    $labels = ['ok' => 'Correct already', 'fix' => 'Wrong status/balance', 'closed_short' => 'Completed but not fully paid', 'overpaid' => 'Overpaid'];
    $this->table(['Invoices', 'Count'], collect($result['summary'])->map(fn ($n, $k) => [$labels[$k], $n])->values()->all());

    if ($result['rows']) {
        $file = 'receipts-recompute-' . now()->format('Ymd-His') . '.csv';
        $path = storage_path('app/' . $file);
        $fh = fopen($path, 'w');
        fputcsv($fh, array_keys($result['rows'][0]));
        foreach ($result['rows'] as $row) {
            fputcsv($fh, $row);
        }
        fclose($fh);
        $this->line('Details: ' . $path);
        $this->table(['Invoice', 'Client', 'Total', 'Paid', 'Stored', 'Correct', 'Issue', 'Action'],
            collect($result['rows'])->take(20)->map(fn ($r) => [
                invoice_prefix() . $r['invoice_id'], \Illuminate\Support\Str::limit((string) $r['client'], 24), number_format($r['total'], 2),
                number_format($r['paid_per_receipts'], 2), $r['stored_status'] . ' / ' . number_format($r['stored_balance'], 2),
                $r['correct_status'] . ' / ' . number_format($r['correct_balance'], 2), $r['issue'], $r['action'],
            ])->all());
        if (count($result['rows']) > 20) {
            $this->line('… ' . (count($result['rows']) - 20) . ' more in the CSV.');
        }
    }
})->purpose('Re-derive invoice status and balance from receipts (dry run unless --apply)');

/*
 | Client ledger: post every invoice, receipt and credit application to the
 | permanent client account. Run once after migrating (fills it from history);
 | afterwards it only posts what changed. Also runs nightly as a safety net.
 */
Artisan::command('client-ledger:sync {--client= : Only this client id}', function () {
    $ledger = app(\App\Services\Receipts\ClientLedger::class);
    if ($this->option('client')) {
        $n = $ledger->sync((int) $this->option('client'));
        $this->info("Posted {$n} entr" . ($n === 1 ? 'y' : 'ies') . '.');

        return;
    }
    $bar = $this->output->createProgressBar();
    $result = $ledger->syncAll(fn () => $bar->advance());
    $bar->finish();
    $this->newLine();
    $this->info("Checked {$result['clients']} client(s), posted {$result['entries']} entr" . ($result['entries'] === 1 ? 'y' : 'ies') . '.');
})->purpose('Post invoices, receipts and credit to the client ledger (safe to re-run)');

\Illuminate\Support\Facades\Schedule::command('client-ledger:sync')->dailyAt('02:10')->withoutOverlapping();

/*
 | Saving is all-or-nothing only on InnoDB tables (MyISAM cannot undo a half-finished
 | save). Lists any table that is not InnoDB and prints the SQL to convert it.
 */
Artisan::command('db:check-engines', function () {
    $driver = \Illuminate\Support\Facades\DB::connection()->getDriverName();
    if (! in_array($driver, ['mysql', 'mariadb'], true)) {
        $this->info("Database driver is {$driver}: transactions are always supported.");

        return;
    }
    $rows = \Illuminate\Support\Facades\DB::select(
        "SELECT TABLE_NAME AS t, ENGINE AS e FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND ENGINE <> 'InnoDB'"
    );
    if (! $rows) {
        $this->info('All tables use InnoDB: receipts, invoices and payments are saved all-or-nothing.');

        return;
    }
    $this->error(count($rows) . ' table(s) cannot undo a half-finished save:');
    $this->table(['Table', 'Engine'], array_map(fn ($r) => [$r->t, $r->e], $rows));
    $this->line('Back up, then convert with:');
    foreach ($rows as $r) {
        $this->line("  ALTER TABLE `{$r->t}` ENGINE=InnoDB;");
    }
})->purpose('Check every table supports all-or-nothing saving (InnoDB)');

/* One-time form codes are only needed while a page might be re-sent; keep 60 days. */
Artisan::command('form-submissions:prune', function () {
    $n = \Illuminate\Support\Facades\DB::table('form_submissions')->where('created_at', '<', now()->subDays(60))->delete();
    $this->info("Removed {$n} old form code(s).");
})->purpose('Delete one-time form codes older than 60 days');

\Illuminate\Support\Facades\Schedule::command('form-submissions:prune')->dailyAt('02:40');

/*
 | HR movements. Run by the employee_movements migration; safe to run again (adds only
 | what is missing).
 */
Artisan::command('employees:backfill-movements', function () {
    $r = \App\Support\EmployeeMovementsBackfill::run();
    $this->info("Hires: {$r['hires']}, from nrrit: {$r['nrrit']} (skipped {$r['nrrit_skipped']}: \"New Recruit\" rows, duplicates or deleted employees), terminations without a record: {$r['terminations']}, requests already approved on the employee: {$r['approved_waiting']}, re-instatements for staff active again: {$r['reinstatements']}.");
})->purpose('Copy employee history (hires, nrrit terminations / re-instatements) into employee_movements');

/*
 | Why is (or isn't) an employee's termination / recruitment counted in HR movements?
 | php artisan employees:movements-why 123
 */
Artisan::command('employees:movements-why {employee : employee id, e.g. 123 for employee number 123}', function () {
    $id = (int) $this->argument('employee');
    $e = \App\Models\employee::find($id);
    if (! $e) {
        $this->error("No employee {$id}.");

        return 1;
    }
    $this->info(employee_prefix() . " {$e->id} {$e->name}: status {$e->status}, head office {$e->ho_status}, joined " . ($e->date_of_joining?->format('d M Y') ?? 'unknown'));
    $why = \App\Support\EmployeeMovementsReport::explain($e->id);
    $rows = \App\Models\EmployeeMovement::where('employee_id', $e->id)->orderBy('effective_date')->orderBy('id')->get()
        ->map(fn ($m) => [$m->id, $m->type, $m->effective_date?->format('Y-m-d') ?? '-', $m->status, $m->source,
            $m->status === 'approved' ? ($why[$m->id] ?? 'Counted') : ($m->status === 'pending' ? 'Waiting for approval: counts once approved' : 'Not counted (' . $m->status . ')')]);
    $this->table(['id', 'type', 'date', 'status', 'source', 'in HR movements'], $rows->all());

    return 0;
})->purpose('Explain how one employee shows in the HR movements report');

/*
 | Fleet: load a FUEL REQUEST AND USAGE REPORT sheet into fuel entries (vehicles added as needed).
 | Re-runnable (rows already loaded are skipped). --approved for a sheet already signed off;
 | entries are never marked paid — pay them on a fuel pay-out unless Main Cash already paid them.
 */
Artisan::command('fleet:import-fuel {file} {--field= : office id for every row, instead of the FIELD column} {--approved : rows are already approved} {--dry-run : check only, save nothing}', function () {
    $r = app(\App\Services\Fleet\FuelSheetImport::class)->import(
        (string) $this->argument('file'), $this->option('field') ? (int) $this->option('field') : null,
        (bool) $this->option('approved'), (bool) $this->option('dry-run'),
        \App\Models\User::whereHas('role', fn ($q) => $q->whereIn('name', ['Finance Manager', 'Director']))->value('id')
    );
    $this->info(($this->option('dry-run') ? '[dry run] ' : '') . "{$r['created']} fuel entries loaded, {$r['skipped']} already there.");
    if ($r['vehicles']) {
        $this->line('Vehicles added: ' . implode(', ', $r['vehicles']) . ' (complete their make/model on Fleet › Vehicles).');
    }
    foreach ($r['errors'] as $e) {
        $this->warn($e);
    }
})->purpose('Load a fuel request and usage sheet (xlsx) into fleet fuel entries');

/*
 | Monthly subscription. Renewals are recorded in config/subscription.php.
 */
Artisan::command('subscription:status', function () {
    $s = app(\App\Support\Subscription::class);
    $this->table(['', ''], [
        ['Status', $s->status()],
        ['Due date', $s->dueDate()->toFormattedDateString()],
        ['Read-only from', $s->lockDate()->toFormattedDateString()],
        ['Days until due', $s->daysUntilDue()],
        ['Enforced', $s->enforced() ? 'yes' : 'no (config subscription.enforce)'],
    ]);
    $rows = $s->history()->map(fn ($r) => [$r['paid_on']?->toDateString() ?? '-', $r['months'], $r['source'], $r['reference']])->all();
    $rows ? $this->table(['Paid on', 'Months', 'Source', 'Reference'], $rows) : $this->line('No payments recorded yet.');
})->purpose('Show when the subscription is due and whether the system is read-only');

Artisan::command('subscription:check-pending', function () {
    // Hubtel asks merchants to check the status themselves if no callback came within a few minutes.
    $hubtel = app(\App\Services\Billing\HubtelCheckout::class);
    $n = 0;
    \App\Models\SubscriptionPayment::where('status', 'pending')->where('created_at', '>=', now()->subDays(3))
        ->each(function ($p) use ($hubtel, &$n) { $hubtel->confirm($p->client_reference); $n++; });
    $this->info("Checked {$n} pending payment(s).");
})->purpose('Ask Hubtel about subscription payments still pending');

\Illuminate\Support\Facades\Schedule::command('subscription:check-pending')->everyTenMinutes()->withoutOverlapping();

// Test data for overtime paid with the salary (November 2026): see NovemberOvertimeTestSeeder.
Artisan::command('testdata:november-overtime {--remove : take the TEST-NOV data out} {--fresh : remove, then add again}', function () {
    if ($this->option('remove') || $this->option('fresh')) {
        \Database\Seeders\NovemberOvertimeTestSeeder::remove($this);
        if ($this->option('remove')) {
            return 0;
        }
    }
    $this->call('db:seed', ['--class' => \Database\Seeders\NovemberOvertimeTestSeeder::class, '--force' => true]);

    return 0;
})->purpose('Add (or remove) TEST-NOV invoices, receipts and overtime to try November salaries');

// Background jobs (statement emails, Hubtel MoMo checks, ...). The server cron already runs
// schedule:run every minute, so this drains the queue without a separate worker process.
// If you run a real worker (supervisor / systemd: php artisan queue:work), set QUEUE_WORKER_VIA_SCHEDULER=false.
if (config('queue.worker_via_scheduler')) {
    \Illuminate\Support\Facades\Schedule::command('queue:work --stop-when-empty --tries=3 --max-time=50')
        ->everyMinute()->withoutOverlapping(5)->runInBackground();
}

// Key that seals guards' PINs in the attendance offline outbox (made automatically on first use).
Artisan::command('attendance:offline-key {--rotate : replace the key; sign-ins waiting on phones must be made again}', function () {
    $path = \App\Support\Attendance\PinSeal::generate((bool) $this->option('rotate'));
    $this->info(($this->option('rotate') ? 'New key written to ' : 'Key ready at ') . $path);

    return 0;
})->purpose('Make (or rotate) the RSA key that seals PINs in the attendance offline outbox');

/*
 | Receipts now reach the bank accounts only once approved at head office (Finance Manager /
 | Director). Run once after deploying that change: receipts still awaiting approval that were
 | posted under the old rule are taken back off the bank accounts (a reversal line each, nothing
 | deleted) and posted again when approved; any of those with no head-office status is put in
 | the Finance Manager's queue. Shows what it would do unless --apply is given.
 */
Artisan::command('receipts:hold-unapproved {--apply : Post the reversals (otherwise only list them)}', function () {
    $apply = (bool) $this->option('apply');
    $receiptIds = \App\Models\BankTransaction::whereNotNull('receipt_id')->whereNull('deposit_id')
        ->whereIn('channel', array_keys(\App\Services\Receipts\BankPosting::CHANNELS))
        ->distinct()->pluck('receipt_id');
    $receipts = \App\Models\Receipt::whereIn('id', $receiptIds->all() ?: [0])
        ->where(fn ($q) => $q->whereNull('ho_status')->orWhere('ho_status', '!=', 'approved'))
        ->orderBy('id')->get();

    $posting = app(\App\Services\Receipts\BankPosting::class);
    $rows = [];
    $done = 0;
    foreach ($receipts as $r) {
        $net = \App\Models\BankTransaction::where('receipt_id', $r->id)->whereNull('deposit_id')
            ->whereIn('channel', array_keys(\App\Services\Receipts\BankPosting::CHANNELS))
            ->selectRaw('COALESCE(SUM(credit),0) - COALESCE(SUM(debit),0) AS net')->value('net');
        if (abs((float) $net) < 0.005) {
            continue;
        }
        $note = '';
        if (\App\Services\Banking\DepositBook::anyPartDeposited(\App\Models\Collection::where('receipt_id', $r->id)->first())) {
            $note = 'skipped: part already deposited — approve it instead';
        } elseif ($apply) {
            try {
                \Illuminate\Support\Facades\DB::transaction(function () use ($r, $posting) {
                    if (! $r->ho_status) {
                        $r->ho_status = 'pending';
                        $r->save();
                    }
                    $posting->sync($r);
                });
                $note = 'reversed';
                $done++;
            } catch (\Illuminate\Validation\ValidationException $e) {
                $note = 'skipped: ' . collect($e->errors())->flatten()->first();
            }
        }
        $rows[] = [receipt_prefix() . $r->id, $r->ho_status ?? '(none)', $r->bran_status ?? '', number_format((float) $net, 2), $note];
    }

    $this->table(['Receipt', 'HO status', 'Branch', 'On bank accounts', 'Result'], $rows);
    if ($apply) {
        $this->info("Reversed {$done} receipt(s); they are in the Finance Manager's approval queue.");
    } else {
        $this->comment(count($rows) . " receipt(s) awaiting approval are on the bank accounts. Nothing changed — run with --apply.");
    }
})->purpose('Take receipts awaiting head-office approval off the bank accounts until approved');

/*
 | Guard posting history (App\Support\Attendance\PostingHistory). The first run starts it:
 | every active guard is recorded at his client and shift as of today, and months before
 | today are worked out from attendance. After that, moves are recorded as they happen;
 | this nightly run only repairs anything changed outside the usual screens.
 */
Artisan::command('staffing:postings', function () {
    $first = ! \App\Support\Attendance\PostingHistory::since();
    $r = \App\Support\Attendance\PostingHistory::repair();
    $this->info(($first ? 'Posting history started. ' : 'Posting history checked. ')
        . "{$r['opened']} opened, {$r['changed']} changed, {$r['closed']} closed.");
})->purpose('Start, then keep in step, the history of which client each guard is posted to');
\Illuminate\Support\Facades\Schedule::command('staffing:postings')->dailyAt('01:50')->withoutOverlapping();

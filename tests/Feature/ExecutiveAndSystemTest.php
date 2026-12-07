<?php

namespace Tests\Feature;

use App\Models\DataChange;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Services\Receipts\ReceiptWorkflow;
use App\Support\Access\Access;
use App\Support\Access\RoutePermission;
use App\Support\Dashboards\DashboardContext;
use App\Support\PayList;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ExecutiveAndSystemTest extends TestCase
{
    use RefreshDatabase;

    private array $dept = [];

    private array $role = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['System', 'Accounts', 'Administration', 'HR'] as $name) {
            $this->dept[$name] = Department::create(['name' => $name]);
        }
        // Finance Manager gets id 2, as in production (ReceiptWorkflow also treats role 2 as head office).
        foreach (['Administrator', 'Finance Manager', 'Director', 'Officer', 'Invoice', 'Internal Auditor'] as $name) {
            $this->role[$name] = Role::create(['name' => $name]);
        }
        $this->seed(AccessSeeder::class);
        Access::flush();
        RoutePermission::flush();
    }

    private function user(string $dept, string $role): User
    {
        static $n = 0;
        $n++;

        return User::create([
            'name' => "Person $n", 'email' => "exec$n@example.test", 'password' => Hash::make('secret123'),
            'department_id' => $this->dept[$dept]->id, 'role_id' => $this->role[$role]->id,
        ]);
    }

    private function needs(string $action): ?string
    {
        $route = Route::getRoutes()->getByAction('App\\Http\\Controllers\\' . $action);

        return $route ? (RoutePermission::for($route)['key'] ?? null) : 'NO ROUTE';
    }

    /* ------------------------------------------------------------------
     | Director: reports only, plus pay lists
     * ------------------------------------------------------------------ */

    public function test_director_has_reports_and_pay_list_approval_only(): void
    {
        $director = $this->user('Administration', 'Director');
        $access = $director->access();

        $this->assertTrue($access->isReadOnly());
        $this->assertContains('receipts', $access->reportModules());
        $this->assertTrue($director->canDo('receipts.reports'));
        $this->assertTrue($director->canDo('receipts.print'));
        $this->assertFalse($director->canDo('receipts.view'), 'no lists of records');
        $this->assertTrue($director->canDo('payroll.approve_ho'));
        $this->assertTrue(PayList::canDecide($director), 'still confirms and approves pay lists');

        // Head-office approvals are the Finance Manager's alone now.
        $this->assertFalse(ReceiptWorkflow::isHeadOfficeApprover($director));
        $this->assertTrue(ReceiptWorkflow::isHeadOfficeApprover($this->user('Accounts', 'Finance Manager')));
        $expense = new \App\Models\Expense();
        $this->assertFalse($expense->canActOnStage($director, 3));
        $this->assertFalse($expense->canActOnStage($director, 2));
        $this->assertTrue($expense->canActOnStage($this->user('Accounts', 'Finance Manager'), 3));
    }

    public function test_report_pages_need_reports_or_view_and_pay_lists_open_for_approvers(): void
    {
        $this->assertSame('receipts.reports|receipts.view', $this->needs('ReceiptController@report'));
        $this->assertSame('invoices.reports|invoices.view', $this->needs('InvoiceController@report'));
        $this->assertSame('payroll.reports|payroll.view', $this->needs('SalaryReportController@index'));
        $this->assertSame('clients.reports|clients.view', $this->needs('ClientController@statementOfAccount'));
        $this->assertSame('payroll.view|payroll.approve_ho', $this->needs('PayListController@show'));
        $this->assertSame('receipts.view', $this->needs('ReceiptController@index'));
    }

    public function test_director_is_refused_everything_else_even_in_log_mode(): void
    {
        config(['access.mode' => 'log', 'access.enforce' => []]);
        $director = $this->user('Administration', 'Director');

        $this->actingAs($director)->get('/receipt')->assertForbidden();
        $this->actingAs($director)->post('/receiptChannels', ['action_type' => 'headOffice', 'receipts' => [1]])->assertForbidden();
        $this->actingAs($director)->get('/expense/list')->assertForbidden();

        // Others are only logged.
        $officer = $this->user('Accounts', 'Officer');
        config(['access.trial' => ['invoices']]);
        $this->assertNotSame(403, $this->actingAs($officer)->get('/invoice')->status(), 'invoices on trial: logged, not refused');
    }

    public function test_declining_receipts_needs_a_head_office_approver(): void
    {
        $id = DB::table('receipts')->insertGetId(['bran_status' => 'approved', 'coll_status' => 'approved', 'ho_status' => 'pending']);
        $officer = $this->user('Accounts', 'Invoice');
        config(['access.mode' => 'off']);

        // Receipts are switched over: refused at the route, in every mode, before the controller.
        $this->actingAs($officer)->post('/receiptChannels', ['action_type' => 'decline', 'receipts' => [$id]])
            ->assertForbidden();
        $this->assertSame('approved', DB::table('receipts')->where('id', $id)->value('bran_status'));
    }

    public function test_director_and_system_users_see_every_office_in_the_reports(): void
    {
        $accra = \App\Models\Field::forceCreate(['name' => 'Accra']);
        $tema = \App\Models\Field::forceCreate(['name' => 'Tema']);
        $make = function (string $dept, string $role) use ($accra) {
            $u = $this->user($dept, $role);
            $u->forceFill(['field_id' => $accra->id])->save();

            return $u->fresh();
        };
        $director = $make('Administration', 'Director');
        $system = $make('System', 'Administrator');
        $fm = $make('Accounts', 'Finance Manager');
        $invoice = $make('Accounts', 'Invoice');

        // Receipt report: every office (with the per-office drill-down), like the Finance Manager.
        $receiptScope = function (User $u) {
            $this->actingAs($u);
            $m = new \ReflectionMethod(\App\Http\Controllers\ReceiptController::class, 'reportAllowedFieldIds');

            return $m->invoke(app(\App\Http\Controllers\ReceiptController::class));
        };
        $this->assertNull($receiptScope($director), 'Director: all offices');
        $this->assertNull($receiptScope($system), 'System: all offices');
        $this->assertNull($receiptScope($fm));
        // Everyone else: the receipts office scope set on the Access screen (User::officeIdsFor).
        $officer = $make('Accounts', 'Officer');
        $this->assertNull($receiptScope($invoice), 'Invoice: its receipts grants are for all offices');
        $this->assertNull($receiptScope($officer), 'Accounts Officer given "All offices": every office');
        RolePermission::where('role_id', $this->role['Officer']->id)
            ->whereIn('permission_id', Permission::where('key', 'like', 'receipts.%')->pluck('id'))
            ->update(['scope' => Access::OFFICE]);
        Access::flush();
        $this->assertSame([$accra->id], $receiptScope($officer->fresh()), 'narrowed to "Own office": their office only');

        // Employee report and the dashboards' office lists.
        $this->assertTrue(\App\Support\EmployeeMovementsReport::scopeFor($director)[0]);
        $this->assertTrue(\App\Support\EmployeeMovementsReport::scopeFor($system)[0]);
        $this->assertNull(DashboardContext::allowedFieldIds($director, DashboardContext::ACCOUNTS));
        $this->assertNull(DashboardContext::allowedFieldIds($director, DashboardContext::EXECUTIVE));

        // Every report the Executive dashboard links to opens (SQLite cannot run the MySQL-only
        // receipt and salary report queries, so those are only checked for "not refused").
        foreach ([$director, $system] as $u) {
            Access::flush();
            $ctx = DashboardContext::fromRequest(request(), $u, DashboardContext::EXECUTIVE);
            foreach (\App\Support\Dashboards\ExecutiveDashboard::reportTiles($ctx, Access::for($u)) as $tile) {
                foreach ($tile['links'] as [$label, $url]) {
                    $status = $this->actingAs($u)->get($url)->status();
                    $this->assertNotSame(403, $status, "{$u->role->name}: $label refused");
                    $this->assertNotSame(404, $status, "{$u->role->name}: $label not found");
                }
            }
        }
    }

    public function test_report_drill_downs_open_for_the_director(): void
    {
        foreach (['ReceiptController@fieldDetails', 'ReceiptController@clientDetails', 'ReceiptController@collectorDetails',
            'InvoiceController@fieldDetails', 'InvoiceController@clientDetails', 'InvoiceController@issuerDetails',
            'OvertimeController@fieldDetails', 'OvertimeController@reasonDetails', 'OvertimeController@clientDetails',
            'OvertimeController@employeeDetails', 'OutstandingInvoiceController@index'] as $action) {
            [$c] = explode('@', $action);
            $module = ['Receipt' => 'receipts', 'Invoice' => 'invoices', 'Overtime' => 'overtime', 'OutstandingInvoice' => 'invoices'][str_replace('Controller', '', $c)];
            $this->assertSame("$module.reports|$module.view", $this->needs($action), $action);
        }

        $field = \App\Models\Field::forceCreate(['name' => 'Tema']);
        $director = $this->user('Administration', 'Director');
        $this->actingAs($director)->getJson("/invoice/field/{$field->id}/details")->assertOk();
        $this->actingAs($director)->getJson("/overtime/field/{$field->id}/details")->assertOk();
        $this->assertNotSame(403, $this->actingAs($director)->getJson("/receipt/field/{$field->id}/details")->status());
    }

    public function test_links_a_user_would_be_refused_are_not_shown(): void
    {
        config(['access.mode' => 'log', 'access.enforce' => []]);
        $director = $this->user('Administration', 'Director');
        $fm = $this->user('Accounts', 'Finance Manager');
        $officer = $this->user('Accounts', 'Officer');

        $this->assertFalse(\App\Support\Access\Reach::route('money.payments.create', [], $director));
        $this->assertTrue(\App\Support\Access\Reach::route('receipt.report', [], $director));
        $this->assertTrue(\App\Support\Access\Reach::route('money.payments.create', [], $fm));
        config(['access.trial' => ['invoices']]);
        $this->assertTrue(\App\Support\Access\Reach::route('invoice.index', [], $officer), 'a module on trial: others keep every link');
        config(['access.trial' => []]);
        $this->assertFalse(\App\Support\Access\Reach::route('money.payments.create', [], $officer), 'banking is switched over: checked in every mode');

        $this->actingAs($fm)->get('/banks')->assertOk()->assertSee('Make a payment');
        $this->actingAs($director)->get('/banks')->assertOk()->assertDontSee('Make a payment')->assertDontSee('Fund / transfer');

        // Read-only users get the one menu on every page: their reports, nothing they would be refused.
        $this->actingAs($director)->get('/invoice-report')->assertOk()
            ->assertSee('href="' . url('receipt-report') . '"', false)->assertDontSee(url('receipt-multi/create'))->assertDontSee(url('receipt/create'));
    }

    /* ------------------------------------------------------------------
     | The Executive dashboard
     * ------------------------------------------------------------------ */

    public function test_read_only_users_open_on_the_executive_dashboard(): void
    {
        $director = $this->user('Administration', 'Director');
        $auditor = $this->user('Accounts', 'Internal Auditor');
        $fm = $this->user('Accounts', 'Finance Manager');

        $this->assertSame(DashboardContext::EXECUTIVE, DashboardContext::homeBoardFor($director));
        $this->assertSame(DashboardContext::EXECUTIVE, DashboardContext::homeBoardFor($auditor));
        $this->assertSame(DashboardContext::ACCOUNTS, DashboardContext::homeBoardFor($fm));
        $this->assertContains(DashboardContext::EXECUTIVE, DashboardContext::boardsFor($fm), 'a tab for anyone with reports');

        $this->actingAs($director)->get('/home')->assertOk()
            ->assertSee('Executive dashboard')->assertSee('Receipt report')->assertSee('Salaries report')
            ->assertDontSee('Pay lists waiting for you'); // none open
    }

    public function test_pay_lists_waiting_show_on_the_executive_dashboard(): void
    {
        $run = DB::table('payment_runs')->insertGetId(['salary_month' => now()->startOfMonth()->toDateString(), 'number' => 1, 'run_date' => now()->toDateString(), 'status' => 'open']);
        DB::table('salary_pay_list')->insert([
            ['payment_run_id' => $run, 'salary_id' => 1, 'status' => 'saved', 'net_at_save' => 1000, 'net_at_confirm' => null],
            ['payment_run_id' => $run, 'salary_id' => 2, 'status' => 'confirmed', 'net_at_save' => 900, 'net_at_confirm' => 950],
        ]);

        $this->actingAs($this->user('Administration', 'Director'))->get('/dashboard/executive')->assertOk()
            ->assertSee('Pay lists waiting for you')->assertSee('1,950.00')->assertSee(route('pay-list.show', $run));
    }

    public function test_new_actions_go_to_whoever_had_the_related_one(): void
    {
        // As on a database seeded before "reports" and "Approve pay lists" existed.
        Permission::whereIn('key', ['receipts.reports', 'payroll.approve_ho'])->delete();
        $this->assertFalse($this->user('Accounts', 'Invoice')->canDo('receipts.reports'));

        (new AccessSeeder())->syncPermissions();
        Access::flush();

        $this->assertSame('all', $this->user('Accounts', 'Invoice')->accessScope('receipts.reports'), 'from receipts.view');
        $this->assertTrue($this->user('Accounts', 'Finance Manager')->canDo('payroll.approve_ho'), 'from payroll.pay');
        $this->assertFalse($this->user('Accounts', 'Officer')->canDo('payroll.approve_ho'));
    }

    /* ------------------------------------------------------------------
     | The System console
     * ------------------------------------------------------------------ */

    public function test_system_users_open_on_the_console_others_cannot(): void
    {
        $admin = $this->user('System', 'Administrator');

        $this->actingAs($admin)->get('/home')->assertRedirect(route('system.index'));
        $this->actingAs($admin)->get('/system')->assertOk()->assertSee('System console')->assertSee('Recent errors');
        $this->actingAs($admin)->get('/system/data')->assertOk()->assertSee('users')->assertSee('receipts');
        $this->actingAs($admin)->get('/system/data/users')->assertOk()->assertSee('•••• hidden')->assertDontSee($admin->password);
        $this->actingAs($admin)->get('/system/maintenance')->assertOk();
        $this->actingAs($admin)->get('/dashboard/executive')->assertOk();

        foreach (['/system', '/system/data', '/system/data/users', '/system/changes'] as $url) {
            $this->actingAs($this->user('Accounts', 'Finance Manager'))->get($url)->assertForbidden();
            $this->actingAs($this->user('Administration', 'Director'))->get($url)->assertForbidden();
        }
    }

    public function test_any_field_can_be_changed_with_a_reason_and_reverted(): void
    {
        $admin = $this->user('System', 'Administrator');
        $clerk = $this->user('Accounts', 'Officer');

        $this->actingAs($admin)->put("/system/data/users/row/{$clerk->id}", ['f' => ['name' => 'Renamed']])
            ->assertSessionHasErrors('reason');
        $this->assertSame($clerk->name, $clerk->fresh()->name);

        $this->actingAs($admin)->put("/system/data/users/row/{$clerk->id}", [
            'f' => ['name' => 'Renamed', 'role_id' => (string) $this->role['Invoice']->id, 'phone_number' => ''],
            'null' => ['phone_number' => '1'],
            'reason' => 'Correcting a typo',
        ])->assertRedirect()->assertSessionHas('success');

        $clerk->refresh();
        $this->assertSame('Renamed', $clerk->name);
        $this->assertEquals($this->role['Invoice']->id, $clerk->role_id);
        $change = DataChange::latest('id')->first();
        $this->assertSame(['name', 'role_id'], array_keys($change->diff()), 'only what changed (phone was already NULL)');
        $this->assertSame('Correcting a typo', $change->reason);

        $this->actingAs($admin)->get('/system/changes')->assertOk()->assertSee('Correcting a typo');
        $this->actingAs($admin)->post("/system/changes/{$change->id}/revert", ['reason' => 'Wrong person'])->assertSessionHas('success');
        $this->assertNotSame('Renamed', $clerk->fresh()->name);
        $this->assertEquals($this->role['Officer']->id, $clerk->fresh()->role_id);
        $this->assertNotNull($change->fresh()->reverted_by_id);

        // Reverting twice is refused.
        $this->actingAs($admin)->post("/system/changes/{$change->id}/revert", ['reason' => 'Again please'])->assertSessionHasErrors('change');
    }

    public function test_rows_can_be_added_deleted_and_restored(): void
    {
        $admin = $this->user('System', 'Administrator');

        $this->actingAs($admin)->post('/system/data/departments', ['f' => ['name' => 'Logistics'], 'reason' => 'New department'])
            ->assertRedirect();
        $id = Department::where('name', 'Logistics')->value('id');
        $this->assertNotNull($id);

        $this->actingAs($admin)->delete("/system/data/departments/row/$id", ['reason' => 'Created by mistake'])
            ->assertRedirect(route('system.browse', 'departments'));
        $this->assertNull(Department::find($id));

        $delete = DataChange::where('action', 'delete')->latest('id')->first();
        $this->actingAs($admin)->post("/system/changes/{$delete->id}/revert", ['reason' => 'Was needed after all'])->assertSessionHas('success');
        $this->assertSame('Logistics', Department::find($id)?->name, 'restored with the same id');
    }

    public function test_secrets_are_hashed_hidden_in_the_log_and_restorable(): void
    {
        $admin = $this->user('System', 'Administrator');
        $clerk = $this->user('Accounts', 'Officer');
        $oldHash = $clerk->password;

        $this->actingAs($admin)->get("/system/data/users/row/{$clerk->id}")->assertOk()->assertDontSee($oldHash);

        // Empty password box: unchanged.
        $this->actingAs($admin)->put("/system/data/users/row/{$clerk->id}", ['f' => ['name' => $clerk->name, 'password' => ''], 'reason' => 'Nothing really']);
        $this->assertSame($oldHash, $clerk->fresh()->password);

        $this->actingAs($admin)->put("/system/data/users/row/{$clerk->id}", ['f' => ['password' => 'newpass123'], 'reason' => 'Locked out, reset']);
        $this->assertTrue(Hash::check('newpass123', $clerk->fresh()->password), 'typed password is stored hashed');

        $change = DataChange::latest('id')->first();
        $raw = DB::table('data_changes')->where('id', $change->id)->value('before');
        $this->assertStringNotContainsString($oldHash, $raw, 'the log never holds the hash in clear');
        $this->actingAs($admin)->get('/system/changes')->assertOk()->assertDontSee($oldHash);

        $this->actingAs($admin)->post("/system/changes/{$change->id}/revert", ['reason' => 'Reset the wrong user']);
        $this->assertSame($oldHash, $clerk->fresh()->password, 'revert puts the old hash back');
    }

    public function test_the_change_log_and_migrations_cannot_be_edited(): void
    {
        $admin = $this->user('System', 'Administrator');
        DataChange::create(['user_id' => $admin->id, 'action' => 'maintenance', 'reason' => 'x']);
        $id = DataChange::value('id');

        $this->actingAs($admin)->put("/system/data/data_changes/row/$id", ['f' => ['reason' => 'tampered'], 'reason' => 'Trying to hide'])
            ->assertSessionHasErrors('table');
        $this->assertSame('x', DataChange::find($id)->reason);
        $this->actingAs($admin)->get('/system/data/data_changes/new')->assertForbidden();
        $this->actingAs($admin)->get('/system/data/nope')->assertNotFound();
    }

    public function test_maintenance_actions_are_logged(): void
    {
        $admin = $this->user('System', 'Administrator');
        RolePermission::where('role_id', $this->role['Director']->id)->delete();

        $this->actingAs($admin)->post('/system/maintenance', ['action' => 'reseed_role', 'role_id' => $this->role['Director']->id, 'reason' => 'Director profile changed'])
            ->assertSessionHas('success');
        Access::flush();
        $this->assertTrue($this->user('Administration', 'Director')->canDo('payroll.approve_ho'));

        $this->actingAs($admin)->post('/system/maintenance', ['action' => 'sync_permissions', 'reason' => 'After deploy'])->assertSessionHas('success');
        $this->assertSame(2, DataChange::where('action', 'maintenance')->count());

        $this->actingAs($this->user('Accounts', 'Finance Manager'))
            ->post('/system/maintenance', ['action' => 'clear_denials', 'reason' => 'Not mine to do'])->assertForbidden();
    }
}

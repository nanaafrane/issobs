<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Field;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Access\Access;
use App\Support\Access\RoutePermission;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Fixtures\AccessDummyController;
use Tests\TestCase;

class RoutePermissionTest extends TestCase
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
        foreach (['Finance Manager', 'Officer', 'Manager', 'Invoice'] as $name) {
            $this->role[$name] = Role::create(['name' => $name]);
        }
        $this->seed(AccessSeeder::class);
        Access::flush();
        RoutePermission::flush();
    }

    protected function tearDown(): void
    {
        RoutePermission::flush();
        parent::tearDown();
    }

    private function user(string $dept, string $role, ?int $fieldId = null): User
    {
        static $n = 0;
        $n++;

        return User::create([
            'name' => "User $n", 'email' => "route$n@example.test", 'password' => Hash::make('x'),
            'department_id' => $this->dept[$dept]->id, 'role_id' => $this->role[$role]->id, 'field_id' => $fieldId,
        ]);
    }

    private function needs(string $action): ?array
    {
        $route = Route::getRoutes()->getByAction('App\\Http\\Controllers\\' . $action);
        $this->assertNotNull($route, "no route for $action");

        return RoutePermission::for($route);
    }

    /* ------------------------------------------------------------------
     | Which permission a route needs
     * ------------------------------------------------------------------ */

    public function test_routes_map_to_module_actions(): void
    {
        $cases = [
            'ReceiptController@index' => 'receipts.view',
            'ReceiptController@create' => 'receipts.create',
            'ReceiptController@store' => 'receipts.create',
            'ReceiptController@edit' => 'receipts.create|receipts.edit',
            'ReceiptController@update' => 'receipts.create|receipts.edit',
            'ReceiptController@destroy' => 'receipts.void',
            'ReceiptController@export' => 'receipts.print',
            'ReceiptController@PendingReceipts' => 'receipts.view|receipts.create|receipts.approve_branch|receipts.approve_ho',
            'ReceiptController@receiptChannels' => 'receipts.approve_branch|receipts.approve_ho',
            'ClientController@terminateClient' => 'clients.terminate',
            'ClientController@clientAproval' => 'clients.approve_branch|clients.approve_ho',
            'ExpenseController@approve' => 'expenses.approve_branch|expenses.approve_ho',
            'BankDepositController@reverse' => 'banking.reverse',
            'InvoiceController@destroy' => 'invoices.delete',
            'PaymentRunController@start' => 'payroll.pay',
            'RoleController@store' => 'users.create',
        ];
        foreach ($cases as $action => $key) {
            $this->assertSame($key, $this->needs($action)['key'] ?? null, $action);
        }
    }

    public function test_shared_pages_and_provider_callbacks_have_no_module_check(): void
    {
        $this->assertNull($this->needs('HomeController@index'));
        $this->assertNull($this->needs('ApprovalController@index'));
        $this->assertNull($this->needs('BillingController@hubtelCallback'));
    }

    public function test_every_checked_route_needs_a_permission_that_exists(): void
    {
        $known = Permission::pluck('key')->all();
        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            $needs = RoutePermission::for($route);
            if ($needs === null) {
                continue;
            }
            $checked++;
            foreach ($needs['actions'] as $action) {
                $this->assertContains("{$needs['module']}.$action", $known, $route->getActionName());
            }
        }
        $this->assertGreaterThan(300, $checked);
    }

    /* ------------------------------------------------------------------
     | The middleware: log, enforce per module, enforce everywhere
     * ------------------------------------------------------------------ */

    private function dummyRoutes(): void
    {
        // Payroll, on trial (ACCESS_TRIAL): every module is switched over, and only a module
        // on trial follows ACCESS_MODE / ACCESS_ENFORCE.
        config(['modules.modules.payroll.controllers' => [AccessDummyController::class], 'access.trial' => ['payroll']]);
        RoutePermission::flush();
        Route::middleware('web')->group(function () {
            Route::get('_access/list', [AccessDummyController::class, 'index'])->name('access.test.list');
            Route::post('_access/list', [AccessDummyController::class, 'store'])->name('access.test.store');
        });
    }

    public function test_log_mode_lets_the_request_through_and_records_it(): void
    {
        $this->dummyRoutes();
        config(['access.mode' => 'log', 'access.enforce' => []]);
        $officer = $this->user('HR', 'Manager'); // payroll: view only

        $this->actingAs($officer)->get('/_access/list')->assertOk();
        $this->assertSame(0, DB::table('access_denials')->count(), 'view is allowed');

        $this->actingAs($officer)->post('/_access/list')->assertOk();
        $this->actingAs($officer)->post('/_access/list')->assertOk();

        $row = DB::table('access_denials')->first();
        $this->assertSame('payroll.create', $row->permission);
        $this->assertSame('access.test.store', $row->route);
        $this->assertEquals(2, $row->hits);
        $this->assertEquals(0, $row->enforced);
    }

    public function test_listed_modules_are_refused_for_real(): void
    {
        $this->dummyRoutes();
        config(['access.mode' => 'log', 'access.enforce' => ['payroll']]);
        $officer = $this->user('HR', 'Manager');

        $this->actingAs($officer)->post('/_access/list')->assertForbidden();
        $this->actingAs($officer)->get('/_access/list')->assertOk();
        $this->assertEquals(1, DB::table('access_denials')->value('enforced'));

        config(['access.enforce' => ['clients']]);
        $this->actingAs($officer)->post('/_access/list')->assertOk();
    }

    public function test_enforce_mode_refuses_everywhere_but_not_those_with_the_permission(): void
    {
        $this->dummyRoutes();
        config(['access.mode' => 'enforce']);

        $this->actingAs($this->user('HR', 'Manager'))->post('/_access/list')->assertForbidden();
        $this->actingAs($this->user('Accounts', 'Invoice'))->post('/_access/list')->assertOk(); // payroll: create
        $this->actingAs($this->user('System', 'Officer'))->post('/_access/list')->assertOk();
    }

    public function test_guests_and_off_mode_are_not_checked(): void
    {
        $this->dummyRoutes();
        config(['access.mode' => 'enforce']);
        $this->post('/_access/list')->assertOk(); // the "auth" middleware deals with guests

        config(['access.mode' => 'off']);
        $this->actingAs($this->user('HR', 'Manager'))->post('/_access/list')->assertOk();
        $this->assertSame(0, DB::table('access_denials')->count());
    }

    /* ------------------------------------------------------------------
     | Gates for views: @can('receipts.create'), @can('…', $record)
     * ------------------------------------------------------------------ */

    public function test_gates_follow_the_permissions(): void
    {
        $fm = $this->user('Accounts', 'Finance Manager');
        $officer = $this->user('Accounts', 'Officer');

        $this->assertTrue(Gate::forUser($fm)->allows('receipts.approve_ho'));
        $this->assertTrue(Gate::forUser($officer)->allows('receipts.view'));
        $this->assertFalse(Gate::forUser($officer)->allows('receipts.create'));
        $this->assertTrue(Gate::forUser($this->user('System', 'Officer'))->allows('payroll.pay'));
    }

    public function test_gates_with_a_record_check_its_office(): void
    {
        $hq = Field::forceCreate(['name' => 'Head office']);
        $sub = Field::forceCreate(['name' => 'Sub office', 'parent_field_id' => $hq->id]);
        $other = Field::forceCreate(['name' => 'Other office']);

        $branch = $this->user('Administration', 'Manager', $hq->id); // receipts.approve_branch: group
        $gate = Gate::forUser($branch);

        $this->assertTrue($gate->allows('receipts.approve_branch', $hq->id));
        $this->assertTrue($gate->allows('receipts.approve_branch', (object) ['field_id' => $sub->id]));
        $this->assertTrue($gate->allows('receipts.approve_branch', (object) ['client' => (object) ['field_id' => $sub->id]]));
        $this->assertFalse($gate->allows('receipts.approve_branch', $other));
        $this->assertFalse($gate->allows('receipts.approve_branch', (object) ['field_id' => null]), 'no office: only "all" reaches it');

        $fm = Gate::forUser($this->user('Accounts', 'Finance Manager'));
        $this->assertTrue($fm->allows('receipts.approve_ho', $other));
        $this->assertTrue($fm->allows('receipts.approve_ho', (object) ['field_id' => null]));
    }

    public function test_reseed_puts_a_role_back_to_its_profile(): void
    {
        $role = $this->role['Finance Manager'];
        \App\Models\RolePermission::where('role_id', $role->id)->delete();
        $this->assertFalse($this->user('Accounts', 'Finance Manager')->canDo('payroll.pay'));

        $this->artisan('access:reseed', ['roles' => ['Finance Manager'], '--force' => true])->assertSuccessful();
        Access::flush();

        $this->assertTrue($this->user('Accounts', 'Finance Manager')->canDo('payroll.pay'));
        $this->assertTrue($this->user('Accounts', 'Officer')->canDo('receipts.view'), 'other roles untouched');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Support\Access\Access;
use App\Support\Dashboards\DashboardContext as D;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Roles and departments added on screen get the dashboards their access says. */
class DashboardsByPermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
    }

    /** A new role in a new department, granted on the Access screen. */
    private function newRole(string $role, string $dept, array $grants, string $scope): User
    {
        $r = Role::create(['name' => $role]);
        foreach ($grants as $key) {
            RolePermission::create(['role_id' => $r->id, 'department_id' => null, 'scope' => $scope,
                'permission_id' => Permission::where('key', $key)->value('id')]);
        }
        Access::flush();

        return User::create(['name' => $role, 'email' => Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => 1,
            'role_id' => $r->id, 'department_id' => Department::firstOrCreate(['name' => $dept])->id]);
    }

    public function test_a_view_only_role_opens_on_the_view_only_dashboard(): void
    {
        // "Custom" level with only View ticked: no reports permission.
        $accountant = $this->newRole('Accountant', 'Finance', ['invoices.view', 'receipts.view', 'banking.view'], 'all');

        $this->assertSame(D::EXECUTIVE, D::homeBoardFor($accountant));
        $this->actingAs($accountant)->get('/home')->assertOk();
        $this->assertNull(D::allowedFieldIds($accountant, D::EXECUTIVE), 'granted for all offices');
    }

    public function test_a_working_role_opens_on_its_board_for_its_offices(): void
    {
        $branch = $this->newRole('Branch Manager', 'Branch', ['receipts.view', 'receipts.reports', 'receipts.create', 'receipts.approve_branch'], 'group');

        $this->assertSame(D::ACCOUNTS, D::homeBoardFor($branch));
        $this->assertSame([D::EXECUTIVE, D::ACCOUNTS], D::boardsFor($branch));
        $this->assertNotNull(D::allowedFieldIds($branch, D::ACCOUNTS), 'their offices only');
        $this->actingAs($branch)->get('/home')->assertOk();
        $this->actingAs($branch)->get('/dashboard/hr')->assertForbidden();
    }

    public function test_a_role_with_no_access_yet_is_told_so(): void
    {
        $nothing = $this->newRole('Trainee', 'Finance', [], 'office');

        $this->actingAs($nothing)->get('/home')->assertForbidden()->assertSee('no access yet');
    }

    public function test_standard_roles_keep_their_home_board(): void
    {
        $user = fn ($role, $dept) => User::create(['name' => $role, 'email' => Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => 1,
            'role_id' => Role::idOf($role), 'department_id' => Department::idOf($dept)]);

        $this->assertSame(D::ACCOUNTS, D::homeBoardFor($user(Role::INVOICE_OFFICER, Department::ACCOUNTS)));
        $this->assertSame(D::EXECUTIVE, D::homeBoardFor($user(Role::DIRECTOR, Department::ADMINISTRATION)));
        $this->assertSame(D::HR, D::homeBoardFor($user(Role::MANAGER, Department::HR)));
        $this->assertSame(D::OPERATIONS, D::homeBoardFor($user(Role::MANAGER, Department::OPERATIONS)));
    }

    public function test_the_dashboard_shows_their_menu(): void
    {
        $accountant = $this->newRole('Accountant', 'Finance', ['invoices.view', 'receipts.view', 'banking.view'], 'all');
        $html = $this->actingAs($accountant)->get('/home')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'id="layout-menu"'));
        $this->assertStringContainsString('href="' . url('invoice') . '"', $html, 'their invoices list');
        $this->assertStringContainsString('href="' . url('banks') . '"', $html);
        $this->assertStringNotContainsString('href="' . url('receipt-multi/create') . '"', $html, 'view only: no New Receipt');

        $branch = $this->newRole('Branch Manager', 'Branch', ['receipts.view', 'receipts.create', 'receipts.approve_branch'], 'group');
        $html = $this->actingAs($branch)->get('/home')->assertOk()->getContent();
        $this->assertStringContainsString('href="' . url('receipt-multi/create') . '"', $html);
        $this->assertStringContainsString('href="' . url('receiptPending') . '"', $html, 'they approve: the pending list');
        $this->assertStringContainsString('Waiting for me', $html);
        $this->assertStringNotContainsString('href="' . url('invoice') . '"', $html, 'no invoices grant');
    }
}

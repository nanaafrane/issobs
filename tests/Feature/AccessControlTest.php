<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\UserPermission;
use App\Support\Access\Access;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Department> */
    private array $dept = [];

    /** @var array<string, Role> */
    private array $role = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['System', 'HR', 'Accounts', 'Administration', 'Operations'] as $name) {
            $this->dept[$name] = Department::create(['name' => $name]);
        }
        foreach (['Finance Manager', 'Director', 'Invoice', 'Manager', 'Officer', 'Admin Assistant', 'Internal Auditor', 'Field Manager', 'Receptionist'] as $name) {
            $this->role[$name] = Role::create(['name' => $name]);
        }

        $this->seed(AccessSeeder::class);
        Access::flush();
    }

    private function user(string $dept, string $role, array $extra = []): User
    {
        static $n = 0;
        $n++;

        return User::create($extra + [
            'name' => "User $n",
            'email' => "user$n@example.test",
            'password' => Hash::make('secret123'),
            'phone_number' => sprintf('02400000%02d', $n),
            'department_id' => $this->dept[$dept]->id,
            'role_id' => $this->role[$role]->id,
        ]);
    }

    /* ------------------------------------------------------------------
     | Staff accounts: the hole that let anyone change their own role
     * ------------------------------------------------------------------ */

    public function test_a_user_cannot_promote_themselves(): void
    {
        $clerk = $this->user('Accounts', 'Officer');

        $this->actingAs($clerk)->patch("/staff/{$clerk->id}", [
            'name' => 'New Name',
            'email' => $clerk->email,
            'phone_number' => $clerk->phone_number,
            'role_id' => $this->role['Finance Manager']->id,
            'department_id' => $this->dept['System']->id,
        ])->assertRedirect();

        $clerk->refresh();
        $this->assertSame('New Name', $clerk->name, 'own profile details can still be edited');
        $this->assertEquals($this->role['Officer']->id, $clerk->role_id);
        $this->assertEquals($this->dept['Accounts']->id, $clerk->department_id);
    }

    public function test_ordinary_users_cannot_manage_other_staff(): void
    {
        $clerk = $this->user('Accounts', 'Officer');
        $other = $this->user('Accounts', 'Invoice');

        $this->actingAs($clerk)->get('/staff')->assertForbidden();
        $this->actingAs($clerk)->get('/staffAdd')->assertForbidden();
        $this->actingAs($clerk)->get("/staff/{$other->id}/edit")->assertForbidden();
        $this->actingAs($clerk)->patch("/staff/{$other->id}", ['name' => 'x'])->assertForbidden();
        $this->actingAs($clerk)->patch("/staffPassword/{$other->id}", [
            'password' => 'hijacked1', 'password_confirmation' => 'hijacked1',
        ])->assertForbidden();
        $this->actingAs($clerk)->post('/staff', [
            'name' => 'Ghost', 'email' => 'ghost@example.test', 'phone_number' => '0550000000',
            'password' => 'password1', 'password_confirmation' => 'password1',
            'department_id' => $this->dept['Accounts']->id, 'role_id' => $this->role['Finance Manager']->id,
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'ghost@example.test']);
        $this->assertTrue(Hash::check('secret123', $other->fresh()->password));
    }

    public function test_users_can_still_change_their_own_password(): void
    {
        $clerk = $this->user('Accounts', 'Officer');

        $this->actingAs($clerk)->patch("/staffPassword/{$clerk->id}", [
            'password' => 'brandnew1', 'password_confirmation' => 'brandnew1',
        ])->assertRedirect();

        $this->assertTrue(Hash::check('brandnew1', $clerk->fresh()->password));
    }

    public function test_hr_manager_creates_users_and_changes_roles_but_not_their_own(): void
    {
        $hr = $this->user('HR', 'Manager');
        $clerk = $this->user('Accounts', 'Officer');

        $this->actingAs($hr)->post('/staff', [
            'name' => 'New Hire', 'email' => 'hire@example.test', 'phone_number' => '0550000001',
            'password' => 'password1', 'password_confirmation' => 'password1',
            'department_id' => $this->dept['Accounts']->id, 'role_id' => $this->role['Invoice']->id,
        ])->assertRedirect('staff');
        $this->assertDatabaseHas('users', ['email' => 'hire@example.test', 'role_id' => $this->role['Invoice']->id]);

        $this->actingAs($hr)->patch("/staff/{$clerk->id}", [
            'name' => $clerk->name, 'email' => $clerk->email, 'phone_number' => $clerk->phone_number,
            'department_id' => $this->dept['Accounts']->id, 'role_id' => $this->role['Invoice']->id,
        ])->assertRedirect();
        $this->assertEquals($this->role['Invoice']->id, $clerk->fresh()->role_id);

        $this->actingAs($hr)->patch("/staff/{$hr->id}", [
            'name' => $hr->name, 'email' => $hr->email, 'phone_number' => $hr->phone_number,
            'department_id' => $this->dept['HR']->id, 'role_id' => $this->role['Finance Manager']->id,
        ])->assertRedirect();
        $this->assertEquals($this->role['Manager']->id, $hr->fresh()->role_id);
    }

    public function test_only_system_users_can_put_someone_in_the_system_department(): void
    {
        $hr = $this->user('HR', 'Manager');
        $admin = $this->user('System', 'Manager');
        $clerk = $this->user('Accounts', 'Officer');
        $payload = fn () => [
            'name' => $clerk->name, 'email' => $clerk->email, 'phone_number' => $clerk->phone_number,
            'department_id' => $this->dept['System']->id, 'role_id' => $this->role['Officer']->id,
        ];

        $this->actingAs($hr)->patch("/staff/{$clerk->id}", $payload())->assertSessionHasErrors('department_id');
        $this->assertEquals($this->dept['Accounts']->id, $clerk->fresh()->department_id);

        $this->actingAs($admin)->patch("/staff/{$clerk->id}", $payload())->assertSessionHasNoErrors();
        $this->assertEquals($this->dept['System']->id, $clerk->fresh()->department_id);
    }

    public function test_a_user_given_manage_access_can_manage_staff(): void
    {
        $officer = $this->user('Accounts', 'Officer');
        $this->actingAs($officer)->get('/staffAdd')->assertForbidden();

        UserPermission::create([
            'user_id' => $officer->id, 'effect' => 'allow', 'scope' => 'all',
            'permission_id' => Permission::where('key', 'users.manage_access')->value('id'),
        ]);
        Access::flush();

        $this->assertTrue($officer->fresh()->can('create', User::class));
    }

    /* ------------------------------------------------------------------
     | The seeder reproduces today's access
     * ------------------------------------------------------------------ */

    public function test_permissions_match_config_modules(): void
    {
        $expected = collect(config('modules.modules'))
            ->flatMap(fn ($m, $module) => array_map(fn ($a) => "$module.$a", array_keys($m['actions'])))
            ->sort()->values()->all();

        $this->assertSame($expected, Permission::orderBy('key')->pluck('key')->sort()->values()->all());
    }

    public function test_roles_get_their_current_access(): void
    {
        $fm = $this->user('Accounts', 'Finance Manager');
        $this->assertSame('all', $fm->accessScope('receipts.approve_ho'));
        $this->assertTrue($fm->canDo('payroll.pay'));
        $this->assertSame('full', $fm->access()->level('banking'));

        $director = $this->user('Administration', 'Director');
        // Reports only, plus approving pay lists.
        $this->assertSame('reports', $director->access()->level('payroll'), 'reports (approving pay lists is shown separately)');
        $this->assertSame('reports', $director->access()->level('receipts'));
        $this->assertTrue($director->canDo('payroll.approve_ho'));
        $this->assertFalse($director->canDo('payroll.pay'));
        $this->assertFalse($director->canDo('receipts.view'));
        foreach (['receipts', 'expenses', 'overtime', 'fleet', 'clients', 'employees'] as $m) {
            $this->assertFalse($director->canDo("$m.approve_ho"), "$m.approve_ho");
            $this->assertFalse($director->canDo("$m.approve_branch"), "$m.approve_branch");
        }
        $this->assertFalse($director->canDo('banking.create'));
        $this->assertTrue($fm->canDo('payroll.approve_ho'));

        $auditor = $this->user('Accounts', 'Internal Auditor');
        $this->assertSame('view', $auditor->access()->level('receipts'));
        $this->assertFalse($auditor->canDo('receipts.create'));
    }

    public function test_manager_means_different_things_per_department(): void
    {
        $branch = $this->user('Administration', 'Manager');
        $hr = $this->user('HR', 'Manager');
        $ops = $this->user('Operations', 'Manager');
        $other = $this->user('Accounts', 'Manager');

        $this->assertSame('group', $branch->accessScope('receipts.approve_branch'));
        $this->assertFalse($branch->canDo('users.manage_access'));
        $this->assertFalse($branch->canDo('employees.view_pay'), 'managers never see pay (view-salaries)');

        $this->assertTrue($hr->canDo('users.manage_access'));
        $this->assertTrue($hr->canDo('employees.approve_ho'));
        $this->assertFalse($hr->canDo('receipts.approve_branch'));

        $this->assertSame('full', $ops->access()->level('fleet'));
        $this->assertSame('all', $ops->accessScope('fleet.approve_branch'));

        $this->assertSame([], $other->access()->grants());
    }

    public function test_officer_payroll_access_needs_the_accounts_department(): void
    {
        $this->assertTrue($this->user('Accounts', 'Officer')->canDo('payroll.view'));
        $this->assertFalse($this->user('Operations', 'Officer')->canDo('payroll.view'));
        $this->assertTrue($this->user('Operations', 'Officer')->canDo('banking.view'));
    }

    public function test_unknown_roles_get_nothing_and_system_gets_everything(): void
    {
        $this->assertSame([], $this->user('Accounts', 'Receptionist')->access()->grants());

        $system = $this->user('System', 'Receptionist');
        $this->assertTrue($system->canDo('payroll.pay'));
        $this->assertSame('all', $system->accessScope('clients.approve_ho'));
    }

    public function test_running_the_seeder_again_keeps_changes_made_since(): void
    {
        $roleId = $this->role['Invoice']->id;
        $id = Permission::where('key', 'clients.delete')->value('id');
        RolePermission::where(['role_id' => $roleId, 'permission_id' => $id])->delete();

        $this->seed(AccessSeeder::class);

        $this->assertFalse(RolePermission::where(['role_id' => $roleId, 'permission_id' => $id])->exists());
    }

    /* ------------------------------------------------------------------
     | One user's exceptions to their role
     * ------------------------------------------------------------------ */

    public function test_deny_removes_and_allow_adds_or_widens(): void
    {
        $branch = $this->user('Administration', 'Manager');
        $perm = fn ($key) => Permission::where('key', $key)->value('id');

        UserPermission::create(['user_id' => $branch->id, 'permission_id' => $perm('receipts.approve_branch'), 'effect' => 'deny']);
        UserPermission::create(['user_id' => $branch->id, 'permission_id' => $perm('banking.view'), 'effect' => 'allow', 'scope' => 'office']);
        UserPermission::create(['user_id' => $branch->id, 'permission_id' => $perm('clients.view'), 'effect' => 'allow', 'scope' => 'all']);
        UserPermission::create(['user_id' => $branch->id, 'permission_id' => $perm('payroll.print'), 'effect' => 'allow']);
        Access::flush();
        $branch = $branch->fresh();

        $this->assertFalse($branch->canDo('receipts.approve_branch'));
        $this->assertSame('office', $branch->accessScope('banking.view'));
        $this->assertSame('all', $branch->accessScope('clients.view'));
        $this->assertSame('group', $branch->accessScope('payroll.print'), 'allow without a scope keeps the role\'s scope');
        $this->assertTrue($branch->access()->allowsAt('clients.view', 'group'));
        $this->assertFalse($branch->access()->allowsAt('banking.view', 'group'));
    }

    public function test_the_wider_scope_wins_when_grants_overlap(): void
    {
        $roleId = $this->role['Admin Assistant']->id;
        RolePermission::create([
            'role_id' => $roleId, 'department_id' => $this->dept['Administration']->id, 'scope' => 'group',
            'permission_id' => Permission::where('key', 'receipts.view')->value('id'),
        ]);

        $this->assertSame('group', $this->user('Administration', 'Admin Assistant')->accessScope('receipts.view'));
        $this->assertSame('office', $this->user('Accounts', 'Admin Assistant')->accessScope('receipts.view'));
    }
}

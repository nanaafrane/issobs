<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Permission;
use App\Models\PermissionAudit;
use App\Models\Role;
use App\Models\User;
use App\Models\UserPermission;
use App\Support\Access\Access;
use App\Support\Access\AccessEditor;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccessScreensTest extends TestCase
{
    use RefreshDatabase;

    private array $dept = [];

    private array $role = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['System', 'HR', 'Accounts', 'Administration'] as $name) {
            $this->dept[$name] = Department::create(['name' => $name]);
        }
        foreach (['Finance Manager', 'Officer', 'Manager', 'Invoice'] as $name) {
            $this->role[$name] = Role::create(['name' => $name]);
        }
        $this->seed(AccessSeeder::class);
        Access::flush();
    }

    private function user(string $dept, string $role): User
    {
        static $n = 0;
        $n++;

        return User::create([
            'name' => "Person $n", 'email' => "screen$n@example.test", 'password' => Hash::make('x'),
            'department_id' => $this->dept[$dept]->id, 'role_id' => $this->role[$role]->id,
        ]);
    }

    /** The grid as the screen sends it, from key => scope. */
    private function grid(array $grants): array
    {
        $grid = [];
        foreach (config('modules.modules') as $module => $def) {
            $grid[$module] = ['level' => 'custom', 'actions' => [], 'approvals' => [], 'scope' => 'all'];
        }
        foreach ($grants as $key => $scope) {
            [$module, $action] = explode('.', $key);
            $grid[$module][str_starts_with($action, 'approve_') ? 'approvals' : 'actions'][] = $action;
            $grid[$module]['scope'] = $scope;
        }

        return $grid;
    }

    private function layer(string $role, ?string $dept = null): array
    {
        return AccessEditor::roleLayer($this->role[$role], $dept ? $this->dept[$dept]->id : null);
    }

    /* ------------------------------------------------------------------
     | Who can open the screens
     * ------------------------------------------------------------------ */

    public function test_hr_manager_and_system_users_see_the_screens_others_do_not(): void
    {
        $hr = $this->user('HR', 'Manager');
        $officer = $this->user('Accounts', 'Officer');

        $this->actingAs($hr)->get('/access')->assertOk()->assertSee('Finance Manager')->assertSee('Who can do what');
        $this->actingAs($hr)->get('/access?tab=users')->assertOk()->assertSee($officer->name);
        $this->actingAs($hr)->get("/access/roles/{$this->role['Invoice']->id}")->assertOk()->assertSee('Save permissions');
        $this->actingAs($hr)->get("/access/users/{$officer->id}")->assertOk()->assertSee('Save access');

        $this->actingAs($this->user('System', 'Officer'))->get('/access')->assertOk();

        $this->actingAs($officer)->get('/access')->assertForbidden();
        $this->actingAs($officer)->get("/access/roles/{$this->role['Officer']->id}")->assertForbidden();
        $this->actingAs($officer)->put("/access/users/{$officer->id}", ['grid' => []])->assertForbidden();
    }

    /* ------------------------------------------------------------------
     | Roles
     * ------------------------------------------------------------------ */

    public function test_saving_a_role_grid_replaces_its_permissions_and_is_audited(): void
    {
        $admin = $this->user('System', 'Officer');
        $officerRole = $this->role['Officer'];

        $this->actingAs($admin)->put("/access/roles/{$officerRole->id}", ['grid' => [
            'receipts' => ['level' => 'full', 'approvals' => ['approve_branch'], 'scope' => 'group'],
            'clients' => ['level' => 'view', 'scope' => 'office'],
        ]])->assertRedirect()->assertSessionHasNoErrors();

        $layer = $this->layer('Officer');
        $this->assertSame('group', $layer['receipts.void']);
        $this->assertSame('group', $layer['receipts.approve_branch']);
        $this->assertArrayNotHasKey('receipts.approve_ho', $layer);
        $this->assertSame(['clients.print' => 'office', 'clients.reports' => 'office', 'clients.view' => 'office'], array_filter($layer, fn ($k) => str_starts_with($k, 'clients.'), ARRAY_FILTER_USE_KEY));
        $this->assertArrayNotHasKey('banking.view', $layer, 'modules not sent are cleared');

        $this->assertTrue($this->user('Accounts', 'Officer')->canDo('receipts.void'));

        $audit = PermissionAudit::where('subject_type', 'role')->where('subject_id', $officerRole->id)->first();
        $this->assertSame($admin->id, $audit->changed_by);
        $this->assertArrayHasKey('banking.view', $audit->before['grants']);
        $this->assertArrayHasKey('receipts.void', $audit->after['grants']);
    }

    public function test_an_editor_cannot_give_or_take_what_they_do_not_have(): void
    {
        $hr = $this->user('HR', 'Manager'); // has employees (all), users, ...; no receipts, no banking
        $invoiceBefore = $this->layer('Invoice');

        $this->actingAs($hr)->put("/access/roles/{$this->role['Invoice']->id}", ['grid' => $this->grid([
            'receipts.void' => 'all',           // not theirs: ignored
            'banking.delete' => 'all',          // not theirs: ignored
            'employees.view' => 'all', 'employees.print' => 'all', // theirs
        ])])->assertSessionHasNoErrors();

        $after = $this->layer('Invoice');
        foreach ($invoiceBefore as $key => $scope) {
            if (! str_starts_with($key, 'employees.') && ! str_starts_with($key, 'clients.') && ! str_starts_with($key, 'payroll.') && ! str_starts_with($key, 'attendance.') && ! str_starts_with($key, 'overtime.')) {
                $this->assertSame($scope, $after[$key] ?? null, "$key is not HR's to change");
            }
        }
        $this->assertArrayNotHasKey('receipts.void', $after);
        $this->assertArrayNotHasKey('banking.delete', $after);
        $this->assertArrayNotHasKey('employees.edit', $after, 'HR took this away');
        $this->assertSame('all', $after['employees.view']);
    }

    public function test_an_editor_cannot_give_a_wider_office_scope_than_their_own(): void
    {
        $editor = $this->user('Accounts', 'Officer'); // employees.view: all
        $perm = fn ($key) => Permission::where('key', $key)->value('id');
        UserPermission::create(['user_id' => $editor->id, 'permission_id' => $perm('users.manage_access'), 'effect' => 'allow', 'scope' => 'all']);
        UserPermission::create(['user_id' => $editor->id, 'permission_id' => $perm('clients.view'), 'effect' => 'allow', 'scope' => 'office']);
        Access::flush();

        $this->actingAs($editor)->put("/access/roles/{$this->role['Invoice']->id}", ['grid' => $this->grid(
            $this->layer('Invoice') + ['clients.view' => 'all']
        )]);
        // Invoice already has clients.view for all offices: unchanged is fine.
        $this->assertSame('all', $this->layer('Invoice')['clients.view']);

        // (Not their own role "Officer": that is refused outright.) Manager has nothing role-wide.
        $this->actingAs($editor)->put("/access/roles/{$this->role['Manager']->id}", ['grid' => $this->grid(
            ['clients.view' => 'all']
        )])->assertSessionHasErrors('grid');
        $this->assertArrayNotHasKey('clients.view', $this->layer('Manager'));

        $this->actingAs($editor)->put("/access/roles/{$this->role['Manager']->id}", ['grid' => $this->grid(
            ['clients.view' => 'office']
        )])->assertSessionHasNoErrors();
        $this->assertSame('office', $this->layer('Manager')['clients.view']);

        $this->actingAs($editor)->put("/access/roles/{$this->role['Officer']->id}", ['grid' => []])->assertForbidden();
    }

    public function test_nobody_but_system_changes_their_own_role(): void
    {
        $hr = $this->user('HR', 'Manager');
        $before = $this->layer('Manager', 'HR');

        $this->actingAs($hr)->get("/access/roles/{$this->role['Manager']->id}?department={$this->dept['HR']->id}")
            ->assertOk()->assertSee('your own role')->assertDontSee('Save permissions');
        $this->actingAs($hr)->put("/access/roles/{$this->role['Manager']->id}", [
            'department_id' => $this->dept['HR']->id, 'grid' => [],
        ])->assertForbidden();

        $this->assertSame($before, $this->layer('Manager', 'HR'));
    }

    public function test_a_department_layer_adds_to_the_role_in_that_department_only(): void
    {
        $admin = $this->user('System', 'Officer');
        $this->actingAs($admin)->put("/access/roles/{$this->role['Officer']->id}", [
            'department_id' => $this->dept['HR']->id,
            'grid' => ['clients' => ['level' => 'view', 'scope' => 'all']],
        ])->assertSessionHasNoErrors();

        $this->assertTrue($this->user('HR', 'Officer')->canDo('clients.view'));
        $this->assertFalse($this->user('Accounts', 'Officer')->canDo('clients.view'));
        $this->assertTrue($this->user('HR', 'Officer')->canDo('banking.view'), 'role-wide grants still apply');
        $this->assertArrayHasKey('banking.view', $this->layer('Officer'), 'role-wide layer untouched');

        $this->actingAs($admin)->get("/access/roles/{$this->role['Officer']->id}?department={$this->dept['HR']->id}")
            ->assertOk()->assertSee('in HR only');
    }

    /* ------------------------------------------------------------------
     | Users
     * ------------------------------------------------------------------ */

    public function test_a_users_grid_is_saved_as_exceptions_to_their_role(): void
    {
        $admin = $this->user('System', 'Officer');
        $officer = $this->user('Accounts', 'Officer');
        $grants = $officer->access()->grants();
        unset($grants['receipts.view'], $grants['receipts.print']);
        $grants['clients.view'] = 'all';
        $grants['clients.print'] = 'all';
        $grants['banking.view'] = 'office'; // narrower than the role's "all"

        $this->actingAs($admin)->put("/access/users/{$officer->id}", ['grid' => $this->grid($grants)])
            ->assertRedirect()->assertSessionHasNoErrors();

        $overrides = AccessEditor::userOverrides($officer);
        $this->assertSame(['effect' => 'deny', 'scope' => null], $overrides['receipts.view']);
        $this->assertSame(['effect' => 'allow', 'scope' => 'all'], $overrides['clients.view']);
        $this->assertSame(['effect' => 'allow', 'scope' => 'office'], $overrides['banking.view']);
        $this->assertArrayNotHasKey('employees.view', $overrides, 'unchanged permissions are not exceptions');

        $officer = $officer->fresh();
        $this->assertFalse($officer->canDo('receipts.view'));
        $this->assertTrue($officer->canDo('clients.view'));
        $this->assertSame('office', $officer->accessScope('banking.view'));

        $this->actingAs($admin)->get("/access/users/{$officer->id}")->assertOk()->assertSee('Reset to role');

        $this->actingAs($admin)->delete("/access/users/{$officer->id}")->assertRedirect();
        $this->assertSame([], AccessEditor::userOverrides($officer));
        $this->assertTrue($officer->fresh()->canDo('receipts.view'));
        $this->assertSame(2, PermissionAudit::where('subject_type', 'user')->where('subject_id', $officer->id)->count());
    }

    public function test_nobody_changes_their_own_access_and_system_users_need_none(): void
    {
        $hr = $this->user('HR', 'Manager');

        $this->actingAs($hr)->get("/access/users/{$hr->id}")->assertOk()->assertSee('your own access')->assertDontSee('Save access');
        $this->actingAs($hr)->put("/access/users/{$hr->id}", ['grid' => []])->assertForbidden();
        $this->actingAs($hr)->delete("/access/users/{$hr->id}")->assertForbidden();
        $this->assertTrue($hr->fresh()->canDo('users.manage_access'));

        $system = $this->user('System', 'Officer');
        $this->actingAs($hr)->get("/access/users/{$system->id}")->assertOk()->assertSee('can do everything');
    }

    /* ------------------------------------------------------------------
     | Reading the grid
     * ------------------------------------------------------------------ */

    public function test_presets_and_custom_ticks(): void
    {
        $parsed = AccessEditor::parseGrid([
            'receipts' => ['level' => 'view', 'actions' => ['delete'], 'scope' => 'group'],     // ticks ignored for a preset
            'clients' => ['level' => 'custom', 'actions' => ['view', 'edit', 'approve_ho'], 'scope' => 'bogus'], // approvals only from approvals[]
            'expenses' => ['level' => 'none', 'approvals' => ['approve_branch']],               // approvals without access
            'fleet' => ['level' => 'full'],
        ]);

        $this->assertSame(['receipts.print' => 'group', 'receipts.reports' => 'group', 'receipts.view' => 'group'], array_filter($parsed, fn ($k) => str_starts_with($k, 'receipts.'), ARRAY_FILTER_USE_KEY));
        $this->assertSame(['clients.edit' => 'office', 'clients.view' => 'office'], array_filter($parsed, fn ($k) => str_starts_with($k, 'clients.'), ARRAY_FILTER_USE_KEY));
        $this->assertSame(['expenses.approve_branch' => 'all'], array_filter($parsed, fn ($k) => str_starts_with($k, 'expenses.'), ARRAY_FILTER_USE_KEY));
        $this->assertArrayHasKey('fleet.delete', $parsed);
        $this->assertArrayNotHasKey('fleet.approve_ho', $parsed, 'full never includes approvals');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Support\Access\Access;
use App\Support\Access\Reach;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Clients and employees switched over to permissions. Before, their pages had no
 * check of their own (anyone signed in got in; Director excepted). This pins what each
 * standard role reaches now, per module.
 */
class ClientsEmployeesAccessTest extends TestCase
{
    use RefreshDatabase;

    private const ROLES = [['Invoice', 'Accounts'], ['Finance Manager', 'Accounts'], ['Director', 'Administration'],
        ['Internal Auditor', 'Accounts'], ['Officer', 'Accounts'], ['Officer', 'Operations'], ['Admin Assistant', 'Administration'],
        ['Manager', 'Administration'], ['Manager', 'HR'], ['Manager', 'Operations'], ['Field Manager', 'Administration']];

    public function test_what_each_role_reaches(): void
    {
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        Role::create(['name' => 'Field Manager']);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        config(['access.mode' => 'log', 'access.enforce' => []]);

        $probe = [
            'list' => ['ClientController@index', 'EmployeeController@index'],
            'add' => ['ClientController@store', 'EmployeeController@store'],
            'edit' => ['ClientController@update', 'EmployeeController@update'],
            'approve' => ['ClientController@clientAproval', 'EmployeeController@employeesAproval'],
            'terminate' => ['ClientController@terminateClient', 'EmployeeController@terminateEmployee'],
        ];
        $routes = collect(Route::getRoutes()->getRoutes())->keyBy(fn ($r) => class_basename((string) $r->getControllerClass()) . '@' . $r->getActionMethod());

        $out = [];
        foreach (self::ROLES as $i => [$role, $dept]) {
            $user = User::create(['name' => "$role $dept", 'email' => "u$i@x.test", 'password' => 'x', 'field_id' => 1,
                'role_id' => Role::where('name', $role)->value('id'), 'department_id' => Department::where('name', $dept)->value('id')]);
            Access::flush();
            $row = [];
            foreach (['clients' => 0, 'employees' => 1] as $module => $n) {
                $can = array_keys(array_filter(array_map(fn ($actions) => Reach::check($user, $routes[$actions[$n]]) === null, $probe)));
                $row[] = $module . ':' . (implode('+', $can) ?: '-');
            }
            $out["$role @ $dept"] = implode('  ', $row);
        }
        $this->assertSame([
            'Invoice @ Accounts' => 'clients:list+add+edit+approve+terminate  employees:list+add+edit+approve+terminate',
            'Finance Manager @ Accounts' => 'clients:list+add+edit+terminate  employees:list+edit+terminate',
            'Director @ Administration' => 'clients:-  employees:-', // reports only (already enforced)
            'Internal Auditor @ Accounts' => 'clients:list  employees:list',
            'Officer @ Accounts' => 'clients:-  employees:list',
            'Officer @ Operations' => 'clients:-  employees:list',
            // Branch assistants add for their office; a branch approver approves first.
            'Admin Assistant @ Administration' => 'clients:list+add+edit  employees:list+add+edit+terminate',
            'Manager @ Administration' => 'clients:list+add+edit+approve+terminate  employees:list+add+edit+approve+terminate',
            'Manager @ HR' => 'clients:list  employees:list+add+edit+approve+terminate',
            'Manager @ Operations' => 'clients:list  employees:list',
            'Field Manager @ Administration' => 'clients:-  employees:-',
        ], $out);
    }

    public function test_approving_needs_the_approval_permission_for_that_office(): void
    {
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        \App\Models\Field::forceCreate(['name' => 'Accra']);
        $tema = \App\Models\Field::forceCreate(['name' => 'Tema']);
        $kumasi = \App\Models\Field::forceCreate(['name' => 'Kumasi']);
        $user = fn ($role, $dept, $field) => User::create(['name' => $role, 'email' => \Illuminate\Support\Str::random(8) . '@x.test', 'password' => 'x',
            'field_id' => $field, 'role_id' => Role::idOf($role), 'department_id' => Department::idOf($dept)]);
        $temaManager = $user(Role::MANAGER, Department::ADMINISTRATION, $tema->id);
        $fm = $user(Role::FINANCE_MANAGER, Department::ACCOUNTS, 1);
        $client = fn ($field) => \App\Models\Client::factory()->create(['field_id' => $field, 'status' => 'pending', 'bran_status' => 'pending', 'ho_status' => null]);
        $own = $client($tema->id);
        $other = $client($kumasi->id);

        $this->actingAs($temaManager)->post('/clientAproval', ['action_type' => 'branch', 'clients' => [$own->id, $other->id]]);
        $this->assertSame('approved', $own->fresh()->bran_status);
        $this->assertSame('pending', $other->fresh()->bran_status, 'not their office');

        // The Finance Manager holds no client approval: refused before the controller.
        $this->actingAs($fm)->post('/clientAproval', ['action_type' => 'headOffice', 'clients' => [$own->id]])->assertForbidden();
    }
}

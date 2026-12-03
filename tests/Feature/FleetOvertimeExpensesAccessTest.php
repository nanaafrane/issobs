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
 * Expenses, overtime and fleet switched over to permissions. Before, their pages had no
 * check of their own (anyone signed in got in; Director excepted). This pins what each
 * standard role reaches now, per module.
 */
class FleetOvertimeExpensesAccessTest extends TestCase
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
            'list' => ['ExpenseController@index', 'OvertimeController@index', 'VehicleController@index'],
            'add' => ['ExpenseController@store', 'OvertimeController@store', 'FuelController@store'],
            'approve' => ['ExpenseController@approve', 'OvertimeController@approve', 'FuelController@approve'],
        ];
        $routes = collect(Route::getRoutes()->getRoutes())->keyBy(fn ($r) => class_basename((string) $r->getControllerClass()) . '@' . $r->getActionMethod());

        $out = [];
        foreach (self::ROLES as $i => [$role, $dept]) {
            $user = User::create(['name' => "$role $dept", 'email' => "u$i@x.test", 'password' => 'x', 'field_id' => 1,
                'role_id' => Role::where('name', $role)->value('id'), 'department_id' => Department::where('name', $dept)->value('id')]);
            Access::flush();
            $row = [];
            foreach (['expenses' => 0, 'overtime' => 1, 'fleet' => 2] as $module => $n) {
                $can = array_keys(array_filter(array_map(fn ($actions) => Reach::check($user, $routes[$actions[$n]]) === null, $probe)));
                $row[] = $module . ':' . (implode('+', $can) ?: '-');
            }
            $out["$role @ $dept"] = implode('  ', $row);
        }
        $this->assertSame([
            'Invoice @ Accounts' => 'expenses:list  overtime:list  fleet:list',
            'Finance Manager @ Accounts' => 'expenses:list+add+approve  overtime:list+add+approve  fleet:list+add+approve',
            'Director @ Administration' => 'expenses:-  overtime:-  fleet:-', // reports only (already enforced)
            'Internal Auditor @ Accounts' => 'expenses:list  overtime:list  fleet:list',
            // The old menus never offered these pages to officers or branch assistants.
            'Officer @ Accounts' => 'expenses:-  overtime:-  fleet:-',
            'Officer @ Operations' => 'expenses:-  overtime:-  fleet:-',
            'Admin Assistant @ Administration' => 'expenses:-  overtime:-  fleet:-',
            'Manager @ Administration' => 'expenses:list+add  overtime:list+add+approve  fleet:list+add+approve',
            'Manager @ HR' => 'expenses:-  overtime:list+add  fleet:-',
            'Manager @ Operations' => 'expenses:-  overtime:list+add+approve  fleet:list+add+approve',
            'Field Manager @ Administration' => 'expenses:list+add+approve  overtime:list+add+approve  fleet:list+add+approve',
        ], $out);
    }
}

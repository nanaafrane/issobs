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
 * Payroll, invoices, attendance and users switched over to permissions. Before, their pages had no
 * check of their own (anyone signed in got in; Director excepted). This pins what each
 * standard role reaches now, per module.
 */
class PayrollInvoicesAttendanceUsersAccessTest extends TestCase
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
            'list' => ['SalaryController@index', 'InvoiceController@index', 'AttendanceController@index', 'RoleController@index'],
            'add' => ['SalaryController@store', 'InvoiceController@store', 'AttendanceController@mark', 'RoleController@store'],
            'pay' => ['PaymentRunController@start', null, null, null],
            'approve' => ['PayListController@act', null, 'AttendanceController@decide', null],
        ];
        $routes = collect(Route::getRoutes()->getRoutes())->keyBy(fn ($r) => class_basename((string) $r->getControllerClass()) . '@' . $r->getActionMethod());

        $out = [];
        foreach (self::ROLES as $i => [$role, $dept]) {
            $user = User::create(['name' => "$role $dept", 'email' => "u$i@x.test", 'password' => 'x', 'field_id' => 1,
                'role_id' => Role::where('name', $role)->value('id'), 'department_id' => Department::where('name', $dept)->value('id')]);
            Access::flush();
            $row = [];
            foreach (['payroll' => 0, 'invoices' => 1, 'attendance' => 2, 'users' => 3] as $module => $n) {
                $can = array_keys(array_filter(array_map(fn ($actions) => $actions[$n] !== null && Reach::check($user, $routes[$actions[$n]]) === null, $probe)));
                $row[] = $module . ':' . (implode('+', $can) ?: '-');
            }
            $out["$role @ $dept"] = implode('  ', $row);
        }
        // payroll "approve" = the pay-list post: saving (payroll.create) or confirming
        // (payroll.approve_ho); PayList::canSave / canDecide tell them apart.
        $this->assertSame([
            'Invoice @ Accounts' => 'payroll:list+add+approve  invoices:list+add  attendance:list+add  users:-',
            'Finance Manager @ Accounts' => 'payroll:list+add+pay+approve  invoices:list+add  attendance:list+add  users:-',
            'Director @ Administration' => 'payroll:approve  invoices:-  attendance:-  users:-',
            'Internal Auditor @ Accounts' => 'payroll:list  invoices:list  attendance:list  users:-',
            'Officer @ Accounts' => 'payroll:list+add+approve  invoices:-  attendance:-  users:-',
            'Officer @ Operations' => 'payroll:-  invoices:-  attendance:list+add  users:-',
            'Admin Assistant @ Administration' => 'payroll:-  invoices:list  attendance:-  users:-',
            'Manager @ Administration' => 'payroll:list  invoices:list  attendance:list+add+approve  users:-',
            'Manager @ HR' => 'payroll:list  invoices:-  attendance:list  users:list+add', // Departments & Roles
            'Manager @ Operations' => 'payroll:-  invoices:-  attendance:list+add+approve  users:-',
            'Field Manager @ Administration' => 'payroll:-  invoices:-  attendance:list+add  users:-',
        ], $out);
    }

}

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
 * Banking and creditors switched over to permissions (docs/access-control.md step 4): for
 * every standard role and every page and action, who gets through now against the role
 * lists the controllers used to check. The only differences are the ones listed here.
 */
class BankingAccessTest extends TestCase
{
    use RefreshDatabase;

    /** The old controller rules, by controller@method. */
    private const OLD = [
        'BankController@index' => 'ANY', 'BankController@show' => 'VIEW', 'BankController@store' => 'VIEW',
        'BankController@update' => 'VIEW', 'BankController@adjust' => 'CORRECT', 'BankController@toggle' => 'CORRECT',
        'BankController@destroy' => 'CORRECT',
        'BankDepositController@index' => 'DEPOSIT', 'BankDepositController@create' => 'ANY', 'BankDepositController@store' => 'DEPOSIT',
        'BankDepositController@show' => 'DEPOSIT', 'BankDepositController@reverse' => 'CORRECT_DEPOSIT', 'BankDepositController@markBanked' => 'CORRECT_DEPOSIT',
        'AccountMovementController@reverseTransfer' => 'CORRECT', 'AccountMovementController@cancelPayment' => 'CORRECT',
        'CashBookController@index' => 'VIEW', 'CashBookController@export' => 'VIEW',
        'CreditorController@reverse' => 'CORRECT',
    ];

    private const LISTS = [
        'ANY' => null,
        'VIEW' => ['Invoice', 'Finance Manager', 'Director'],
        'CORRECT' => ['Finance Manager', 'Director'],
        'CORRECT_DEPOSIT' => ['Finance Manager'],
        'DEPOSIT' => ['Invoice', 'Finance Manager'],
    ];

    private const ROLES = [['Invoice', 'Accounts'], ['Finance Manager', 'Accounts'], ['Director', 'Administration'],
        ['Internal Auditor', 'Accounts'], ['Officer', 'Accounts'], ['Officer', 'Operations'], ['Admin Assistant', 'Administration'],
        ['Manager', 'Administration'], ['Manager', 'HR'], ['Manager', 'Operations'], ['Field Manager', 'Administration']];

    public function test_who_gets_through(): void
    {
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        Role::create(['name' => 'Field Manager']);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        config(['access.mode' => 'log', 'access.enforce' => []]);

        $diff = [];
        foreach (self::ROLES as $i => [$role, $dept]) {
            $user = User::create(['name' => "$role $dept", 'email' => "u$i@x.test", 'password' => 'x', 'field_id' => 1,
                'role_id' => Role::where('name', $role)->value('id'), 'department_id' => Department::where('name', $dept)->value('id')]);
            Access::flush();
            foreach (Route::getRoutes() as $route) {
                $c = class_basename((string) $route->getControllerClass());
                if (! in_array($c, ['BankController', 'BankDepositController', 'AccountMovementController', 'CashBookController', 'CreditorController'], true)) {
                    continue;
                }
                $action = $c . '@' . $route->getActionMethod();
                $list = self::LISTS[self::OLD[$action] ?? 'VIEW'];
                $old = $list === null || in_array($role, $list, true);
                if ($role === 'Director') { // already enforced before: only through its permissions
                    $old = $old && Reach::check($user, $route) === null;
                }
                $new = Reach::check($user, $route) === null;
                if ($old !== $new) {
                    $diff[] = sprintf('%s @ %s %s %s', $role, $dept, $new ? 'GAINS' : 'LOSES', $action);
                }
            }
        }
        sort($diff);

        $reading = ['AccountMovementController@payments', 'AccountMovementController@showPayment', 'AccountMovementController@showTransfer',
            'AccountMovementController@transfers', 'BankController@show', 'CashBookController@export', 'CashBookController@index'];
        $expected = [];
        // Read-only pages their banking.view grant always named, but the role lists refused.
        foreach (['Internal Auditor @ Accounts', 'Officer @ Accounts', 'Officer @ Operations'] as $who) {
            foreach ($reading as $a) {
                $expected[] = "$who GAINS $a";
            }
        }
        foreach (['CreditorController@entry', 'CreditorController@index', 'CreditorController@show'] as $a) {
            $expected[] = "Internal Auditor @ Accounts GAINS $a";
        }
        // Company bank balances and the deposit form were open to anyone signed in (in no menu).
        foreach (['Admin Assistant @ Administration', 'Field Manager @ Administration', 'Manager @ Administration', 'Manager @ HR', 'Manager @ Operations'] as $who) {
            $expected[] = "$who LOSES BankController@index";
        }
        foreach (['Admin Assistant @ Administration', 'Field Manager @ Administration', 'Internal Auditor @ Accounts', 'Manager @ Administration',
            'Manager @ HR', 'Manager @ Operations', 'Officer @ Accounts', 'Officer @ Operations'] as $who) {
            $expected[] = "$who LOSES BankDepositController@create";
        }
        sort($expected);

        $this->assertSame($expected, array_values(array_unique($diff)));
    }

    public function test_corrections_and_pay_rules_are_the_finance_managers(): void
    {
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        $user = fn ($role, $dept) => User::create(['name' => $role, 'email' => \Illuminate\Support\Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => 1,
            'role_id' => Role::idOf($role), 'department_id' => Department::idOf($dept)]);
        $fm = $user(Role::FINANCE_MANAGER, Department::ACCOUNTS);
        $invoice = $user(Role::INVOICE_OFFICER, Department::ACCOUNTS);

        foreach (['banking.reverse', 'creditors.reverse', 'payroll.rules'] as $key) {
            $this->assertTrue($fm->canDo($key), $key);
            $this->assertFalse($invoice->canDo($key), $key);
        }
        foreach (['banking.edit', 'creditors.view', 'creditors.create', 'creditors.edit'] as $key) {
            $this->assertTrue($invoice->canDo($key), "the invoice officer keeps $key");
        }
        $this->actingAs($invoice)->get(route('pay-priority.index'))->assertForbidden();
        $this->actingAs($invoice)->get(route('absent-deductions.index'))->assertForbidden();
        $this->assertNotSame(403, $this->actingAs($fm)->get(route('pay-priority.index'))->status());
    }

    public function test_banking_is_checked_even_with_access_checks_off(): void
    {
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        config(['access.mode' => 'off']);
        $manager = User::create(['name' => 'M', 'email' => 'm@x.test', 'password' => 'x', 'field_id' => 1,
            'role_id' => Role::idOf(Role::MANAGER), 'department_id' => Department::idOf(Department::ADMINISTRATION)]);

        $this->actingAs($manager)->get(route('money.transfers'))->assertForbidden();
        config(['access.trial' => ['invoices']]);
        $this->assertNotSame(403, $this->actingAs($manager)->get('/invoice')->status(), 'on trial: off means off');
    }
}

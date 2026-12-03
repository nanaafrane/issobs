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
 * Receipts switched over to permissions. Before, receipt pages had no check of their own:
 * anyone signed in got in (Director excepted: enforced). Now each standard role reaches
 * what its grants say. This pins, per role, which receipt pages and actions it reaches.
 */
class ReceiptsAccessTest extends TestCase
{
    use RefreshDatabase;

    private const ROLES = [['Invoice', 'Accounts'], ['Finance Manager', 'Accounts'], ['Director', 'Administration'],
        ['Internal Auditor', 'Accounts'], ['Officer', 'Accounts'], ['Officer', 'Operations'], ['Admin Assistant', 'Administration'],
        ['Admin Assistant', 'HR'], ['Manager', 'Administration'], ['Manager', 'HR'], ['Manager', 'Operations'], ['Field Manager', 'Administration']];

    /** @return array<string, list<string>> "Role @ Dept" => what it reaches, as action kinds */
    private function reach(): array
    {
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        Role::create(['name' => 'Field Manager']);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        config(['access.mode' => 'log', 'access.enforce' => []]);

        $out = [];
        foreach (self::ROLES as $i => [$role, $dept]) {
            $user = User::create(['name' => "$role $dept", 'email' => "u$i@x.test", 'password' => 'x', 'field_id' => 1,
                'role_id' => Role::where('name', $role)->value('id'), 'department_id' => Department::where('name', $dept)->value('id')]);
            Access::flush();
            $kinds = [];
            foreach (Route::getRoutes() as $route) {
                $c = class_basename((string) $route->getControllerClass());
                if (! in_array($c, ['ReceiptController', 'MultiInvoiceReceiptController', 'CollectionController', 'TransactionController'], true)) {
                    continue;
                }
                if (Reach::check($user, $route) === null) {
                    $kinds[] = $c . '@' . $route->getActionMethod();
                }
            }
            sort($kinds);
            $out["$role @ $dept"] = $kinds;
        }

        return $out;
    }

    public function test_what_each_role_reaches(): void
    {
        $reach = $this->reach();
        $summary = [];
        foreach ($reach as $who => $actions) {
            $summary[$who] = [
                'list' => in_array('ReceiptController@index', $actions, true),
                'reports' => in_array('ReceiptController@report', $actions, true),
                'make' => in_array('MultiInvoiceReceiptController@store', $actions, true),
                'correct' => in_array('ReceiptController@update', $actions, true),
                'approve' => in_array('ReceiptController@receiptChannels', $actions, true),
                'void' => in_array('ReceiptController@destroy', $actions, true),
                'nothing' => $actions === [],
            ];
        }
        $this->assertSame([
            'Invoice @ Accounts' => 'list reports make correct',
            'Finance Manager @ Accounts' => 'list reports make correct approve void',
            'Director @ Administration' => 'reports',
            'Internal Auditor @ Accounts' => 'list reports',
            'Officer @ Accounts' => 'list reports',
            'Officer @ Operations' => 'list reports',
            'Admin Assistant @ Administration' => 'list reports make correct',
            'Admin Assistant @ HR' => 'list reports make correct',
            'Manager @ Administration' => 'list reports make correct approve',
            // No receipts grant: before, they reached every receipt page by typing its address.
            'Manager @ HR' => 'nothing',
            'Manager @ Operations' => 'nothing',
            'Field Manager @ Administration' => 'nothing',
        ], array_map(fn ($s) => implode(' ', array_keys(array_filter($s))), $summary));
    }

    public function test_a_branch_manager_approves_only_their_offices_receipts(): void
    {
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        $ho = \App\Models\Field::forceCreate(['name' => 'Accra']);
        $tema = \App\Models\Field::forceCreate(['name' => 'Tema']);
        $kumasi = \App\Models\Field::forceCreate(['name' => 'Kumasi']);
        $manager = User::create(['name' => 'Tema manager', 'email' => 'm@x.test', 'password' => 'x', 'field_id' => $tema->id,
            'role_id' => Role::idOf(Role::MANAGER), 'department_id' => Department::idOf(Department::ADMINISTRATION)]);

        $receipt = function (int $fieldId): int {
            $client = \App\Models\Client::factory()->create(['field_id' => $fieldId]);

            return \Illuminate\Support\Facades\DB::table('receipts')->insertGetId(['client_id' => $client->id, 'bran_status' => 'pending',
                'ho_status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        };
        $own = $receipt($tema->id);
        $other = $receipt($kumasi->id);

        $this->actingAs($manager)->post('/receiptChannels', ['action_type' => 'branch', 'receipts' => [$own, $other]]);

        $this->assertSame('approved', \Illuminate\Support\Facades\DB::table('receipts')->where('id', $own)->value('bran_status'));
        $this->assertSame('pending', \Illuminate\Support\Facades\DB::table('receipts')->where('id', $other)->value('bran_status'), 'not their office');
    }

    public function test_a_switched_module_on_trial_logs_instead_of_refusing(): void
    {
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        $hr = User::create(['name' => 'HR manager', 'email' => 'h@x.test', 'password' => 'x', 'field_id' => 1,
            'role_id' => Role::idOf(Role::MANAGER), 'department_id' => Department::idOf(Department::HR)]);
        $route = Route::getRoutes()->getByName('receipt.index');

        config(['access.mode' => 'log', 'access.trial' => []]);
        $this->assertTrue(Reach::check($hr, $route)['enforced']);

        config(['access.trial' => ['receipts']]);
        $this->assertFalse(Reach::check($hr, $route)['enforced'], 'logged for access:denials, not refused');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\employee;
use App\Models\Role;
use App\Models\Salary;
use App\Models\User;
use App\Support\Access\Access;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** "Add salary top ups" on salariesMonth, with salary ids as large as in production. */
class SalaryTopUpTest extends TestCase
{
    use RefreshDatabase;

    private User $fin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-20 10:00:00');
        DB::table('fields')->insert([['id' => 1, 'name' => 'Accra']]);
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        $this->fin = User::create(['name' => 'Finance', 'email' => 'fin@example.test', 'password' => Hash::make('x'), 'field_id' => 1,
            'department_id' => Department::idOf(Department::ACCOUNTS), 'role_id' => Role::idOf(Role::FINANCE_MANAGER)]);
        Access::flush();
        $client = Client::forceCreate(['name' => 'Site', 'business_name' => 'Site', 'phone_number' => '0', 'address' => 'x',
            'field_id' => 1, 'user_id' => $this->fin->id, 'status' => 'Active', 'ho_status' => 'approved']);
        foreach ([20278, 20279] as $id) {
            $e = new employee();
            $e->forceFill(['name' => 'Guard ' . $id, 'client_id' => $client->id, 'status' => 'Active', 'field_id' => 1, 'user_id' => $this->fin->id])->save();
            (new Salary())->forceFill(['id' => $id, 'salary_month' => '2026-12-01', 'employee_id' => $e->id, 'field_id' => 1, 'client_id' => $client->id,
                'location' => 'x', 'payment_type' => 'Cash', 'payment_status' => 'approved', 'basic_salary' => 1000, 'gross_salary' => 1000,
                'total_deductions' => 0, 'net_salary' => 1000, 'user_id' => $this->fin->id])->saveQuietly();
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_top_ups_are_added_and_the_page_opens_again(): void
    {
        $page = route('salaries.salariesMonth', ['month' => '2026-12']);
        $this->withoutExceptionHandling();
        $this->actingAs($this->fin)->from($page)
            ->post('/salariesBulkCash', ['action_type' => 'topup', 'salary' => [20278, 20279]])
            ->assertRedirect($page)->assertSessionHas('success');
        $this->assertSame(2, DB::table('salary_top_ups')->whereDate('salary_month', '2026-12-01')->where('status', 'pending')->count());
        $this->get($page)->assertOk()->assertSee('Guard 20278');
    }

    /** A mistyped year in a month picker ("20278-01") opens the current month, not an error page. */
    public function test_a_mistyped_month_does_not_break_the_salary_pages(): void
    {
        $this->actingAs($this->fin);
        foreach (['salariesMonth', 'salariesCreate', 'invToPayroll'] as $page) {
            $this->get("/{$page}?month=20278-01")->assertOk()->assertSee('December');
            $this->get("/{$page}?month=2026-11")->assertOk()->assertSee('November');
        }
    }
}

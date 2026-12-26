<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Field;
use App\Models\Role;
use App\Models\Salary;
use App\Models\User;
use App\Support\PaymentRuns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** The Excel button on the salary-payments people modal: the list as filtered on screen. */
class SalaryPaymentPeopleExportTest extends TestCase
{
    use RefreshDatabase;

    private User $fm;
    private Field $tema;
    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        $this->tema = Field::forceCreate(['name' => 'Tema']);
        $this->fm = User::create(['name' => 'FM', 'email' => Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => $this->tema->id,
            'role_id' => Role::idOf(Role::FINANCE_MANAGER), 'department_id' => Department::idOf(Department::ACCOUNTS)]);
        $this->client = Client::factory()->create(['field_id' => $this->tema->id, 'business_name' => 'Acme Ltd']);
    }

    private function salary(string $name, float $net, string $status = 'approved'): int
    {
        $emp = DB::table('employees')->insertGetId(['name' => $name, 'field_id' => $this->tema->id, 'user_id' => $this->fm->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('salaries')->insertGetId(['salary_month' => '2026-11-01', 'employee_id' => $emp, 'field_id' => $this->tema->id,
            'client_id' => $this->client->id, 'payment_type' => 'Cash', 'payment_status' => $status, 'net_salary' => $net,
            'gross_salary' => $net, 'basic_salary' => $net, 'shift' => 'Day', 'user_id' => $this->fm->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** The downloaded sheet's rows (title block, header, staff, totals). */
    private function sheet(array $q): array
    {
        $res = $this->actingAs($this->fm)->get(route('salary-payments.people.export', $q + ['month' => '2026-11']))->assertOk();

        return IOFactory::load($res->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, true, false);
    }

    private function names(array $rows): array
    {
        return collect(array_slice($rows, 4))->filter(fn ($r) => is_numeric($r[0]))->pluck(2)->sort()->values()->all();
    }

    public function test_each_card_downloads_its_list_with_the_filters_on_screen(): void
    {
        $paid = $this->salary('Ama Paid', 1000);
        $owed = $this->salary('Kofi Owed', 800);
        $this->salary('Yaw Held', 500, 'hold');
        PaymentRuns::recordSalary(Salary::find($paid));
        // Kofi was paid 800, then his net went up to 1,100: 300 outstanding.
        PaymentRuns::recordSalary(Salary::find($owed));
        DB::table('salaries')->where('id', $owed)->update(['net_salary' => 1100]);

        // Total salaries: everyone, with totals matching the modal.
        $json = $this->actingAs($this->fm)->getJson(route('salary-payments.people', ['month' => '2026-11']))->assertOk()->json();
        $rows = $this->sheet(['title' => 'Total salaries · November 2026']);
        $this->assertSame('Total salaries · November 2026', $rows[0][0]);
        $this->assertSame(['#', 'ID', 'Name', 'Role', 'Type', 'Status', 'Client', 'Category', 'Shift', 'Office', 'Bank / MoMo', 'Total salaries', 'Paid', 'Outstanding'], $rows[3]);
        $this->assertSame(['Ama Paid', 'Kofi Owed', 'Yaw Held'], $this->names($rows));
        $total = collect($rows)->firstWhere(0, 'Total');
        $this->assertEqualsWithDelta($json['totals']['base'], $total[11], 0.01);
        $this->assertEqualsWithDelta($json['totals']['left'], $total[13], 0.01);

        // Outstanding card, then the Main tab, then a search.
        $this->assertSame(['Kofi Owed', 'Yaw Held'], $this->names($this->sheet(['filter' => 'outstanding', 'show' => 'left'])));
        $this->assertSame(['Kofi Owed'], $this->names($this->sheet(['filter' => 'outstanding', 'show' => 'left', 'tab' => 'main'])));
        $this->assertSame(['Yaw Held'], $this->names($this->sheet(['search' => 'yaw'])));

        // Paid card; and the Paid toggle on the full list.
        $this->assertSame(['Ama Paid', 'Kofi Owed'], $this->names($this->sheet(['filter' => 'paid'])));
        $this->assertSame(['Ama Paid', 'Kofi Owed'], $this->names($this->sheet(['show' => 'paid'])));

        // A clicked field office.
        $this->assertSame(['Ama Paid', 'Kofi Owed', 'Yaw Held'], $this->names($this->sheet(['pick_type' => 'office', 'pick_key' => 'f' . $this->tema->id])));
        $this->assertSame([], $this->names($this->sheet(['pick_type' => 'office', 'pick_key' => 'f999'])));
    }

    public function test_the_modal_has_the_excel_button_and_others_cannot_download(): void
    {
        $this->actingAs($this->fm)->get(route('salary-payments.index', ['month' => '2026-11']))->assertOk()
            ->assertSee(json_encode(route('salary-payments.people.export')), false)->assertSee('spPeopleExcel', false);

        $nobody = User::create(['name' => 'N', 'email' => Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => $this->tema->id]);
        $this->actingAs($nobody)->get(route('salary-payments.people.export', ['month' => '2026-11']))->assertForbidden();
    }
}

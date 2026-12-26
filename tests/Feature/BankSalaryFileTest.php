<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Client;
use App\Models\Department;
use App\Models\Field;
use App\Models\Role;
use App\Models\Salary;
use App\Models\User;
use App\Support\PayList;
use App\Support\PaymentRuns;
use App\Support\SalaryBudget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * "Salary file for this bank" on every page that lists a bank's salaries: the guards listed, no others,
 * with the amounts on screen; and the number, role and shift of each guard on those lists.
 */
class BankSalaryFileTest extends TestCase
{
    use RefreshDatabase;

    private User $fm;
    private Field $tema;
    private Client $client;
    private Bank $gcb;
    private Bank $eco;
    private int $guardRole;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        $this->tema = Field::forceCreate(['name' => 'Tema']);
        $this->guardRole = Role::forceCreate(['name' => 'Night Supervisor'])->id;
        $this->fm = User::create(['name' => 'FM', 'email' => Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => $this->tema->id,
            'role_id' => Role::idOf(Role::FINANCE_MANAGER), 'department_id' => Department::idOf(Department::ACCOUNTS)]);
        $this->client = Client::factory()->create(['field_id' => $this->tema->id, 'business_name' => 'Acme Ltd']);
        $bank = fn ($name) => Bank::forceCreate(['name' => $name, 'branch' => 'x', 'acc_number' => Str::random(6), 'kind' => 'bank',
            'total' => 50000, 'opening_balance' => 50000, 'opening_date' => '2026-11-01', 'is_active' => true]);
        $this->gcb = $bank('GCB');
        $this->eco = $bank('Ecobank');
        $this->actingAs($this->fm);
    }

    private function salary(string $name, ?Bank $bank, float $net, string $status = 'pending'): int
    {
        $emp = DB::table('employees')->insertGetId(['name' => $name, 'field_id' => $this->tema->id, 'user_id' => $this->fm->id, 'role_id' => $this->guardRole,
            'status' => 'Active', 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('salaries')->insertGetId(['salary_month' => '2026-12-01', 'employee_id' => $emp, 'field_id' => $this->tema->id, 'client_id' => $this->client->id,
            'bank_id' => $bank?->id, 'payment_type' => $bank ? 'Bank' : 'Cash', 'payment_status' => $status, 'net_salary' => $net, 'account_number' => 'AC-' . $name,
            'basic_salary' => 1000, 'shift' => 'night', 'user_id' => $this->fm->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function rows(string $url): \Illuminate\Support\Collection
    {
        $file = $this->get($url)->assertOk()->baseResponse->getFile()->getPathname();

        return collect(IOFactory::load($file)->getSheet(0)->toArray(null, true, false));
    }

    /** [name => amount] of a bank file: guards from row 6, NET in column N. */
    private function bankFile(string $url): array
    {
        $rows = $this->rows($url);
        $this->assertSame(['NAME', 'ROLE', 'ACCOUNT NUMBER', 'NET'], [$rows[4][4], $rows[4][7], $rows[4][12], $rows[4][13]]);

        return $rows->slice(5)->filter(fn ($r) => is_numeric($r[0]))->mapWithKeys(fn ($r) => [$r[4] => round((float) $r[13], 2)])->sortKeys()->all();
    }

    private function fund(Bank $bank, float $amount): object
    {
        $this->post(route('salary-funding.store'), ['month' => '2026-12', 'channel' => 'bank', 'payment_date' => now()->toDateString(),
            'lines' => [['bank_id' => $bank->id, 'amount' => $amount]]])->assertSessionHasNoErrors();

        return \App\Support\SalaryFunding::openRun('2026-12-01', 'bank');
    }

    public function test_the_budget_has_excel_in_place_of_print_with_numbers_roles_and_shifts(): void
    {
        SalaryBudget::save([$this->salary('Kofi One', $this->gcb, 1500), $this->salary('Ama Two', $this->gcb, 1200), $this->salary('Esi Eco', $this->eco, 700), $this->salary('Yaw Momo', null, 900)]);
        $this->get(route('salary-budget.index', ['month' => '2026-12']))->assertOk()->assertDontSee('window.print()', false)
            ->assertSee('data-excel-list', false)->assertSee('Night Supervisor')->assertSee('shift-badge', false);

        $url = fn (array $q = []) => route('salary-budget.export', $q + ['month' => '2026-12']);
        $all = $this->rows($url());
        $this->assertSame(['#', 'ID', 'Name', 'Role', 'Status', 'Client', 'Category', 'Shift', 'Office', 'Bank / MoMo', 'Total salaries', 'Paid', 'Outstanding', 'Paid by others'], $all[3]);
        $this->assertSame([1, 'Ama Two', 'Night Supervisor', 'Acme Ltd', 'Tema', 'Night', 'GCB'], [$all[4][0], $all[4][2], $all[4][3], $all[4][5], $all[4][8], $all[4][7], $all[4][9]]);
        $this->assertEquals(['4 guards', 4300], [$all->firstWhere(0, 'Total')[1], $all->firstWhere(0, 'Total')[12]]);
        $this->assertEquals(900, $this->rows($url(['group' => 'momo-' . $this->tema->id]))->firstWhere(0, 'Total')[12]);
        $this->assertEquals(1500, $this->rows($url(['q' => 'KOFI']))->firstWhere(0, 'Total')[12]);

        $this->assertSame(['Ama Two' => 1200.0, 'Kofi One' => 1500.0], $this->bankFile($url(['group' => 'bank-' . $this->gcb->id, 'file' => 'bank'])));
        $this->assertSame(['Kofi One' => 1500.0], $this->bankFile($url(['group' => 'bank-' . $this->gcb->id, 'q' => 'kofi', 'file' => 'bank'])));
        // Only for one bank.
        $this->get($url(['file' => 'bank']))->assertRedirect()->assertSessionHas('error');
        $this->get($url(['group' => 'momo-' . $this->tema->id, 'file' => 'bank']))->assertRedirect()->assertSessionHas('error');
    }

    public function test_the_budget_table_has_the_columns_of_the_salary_payments_lists(): void
    {
        $id = $this->salary('Ama Part', $this->gcb, 1000);
        DB::table('salary_payments')->insert(['salary_month' => '2026-12-01', 'salary_id' => $id, 'kind' => 'salary', 'source' => 'creditor', 'amount' => 400, 'net_at_payment' => 1000, 'created_at' => now()]);
        SalaryBudget::save([$id]);
        $this->get(route('salary-budget.index', ['month' => '2026-12']))->assertOk()
            ->assertSeeInOrder(['>ID<', '>Name<', '>Role<', '>Status<', '>Client<', '>Category<', '>Shift<', 'Worked', '>Office<', '>Bank / MoMo<', '>Total salaries<', '>Paid<', '>Outstanding<'], false)
            ->assertSee('data-base="1000" data-paid="400" data-net="600"', false);
        $total = $this->rows(route('salary-budget.export', ['month' => '2026-12']))->firstWhere(0, 'Total');
        $this->assertEquals([1000, 400, 600], [$total[10], $total[11], $total[12]]);
    }

    public function test_the_clients_category_is_on_every_budget_and_payment_table(): void
    {
        DB::table('categories')->insert(['client_id' => $this->client->id, 'name' => 'Category B', 'category_month' => '2026-12-01', 'created_at' => now(), 'updated_at' => now()]);
        $id = $this->salary('Kofi One', $this->gcb, 1500);
        SalaryBudget::save([$id]);
        $top = DB::table('salary_top_ups')->insertGetId(['salary_id' => $id, 'salary_month' => '2026-12-01', 'field_id' => $this->tema->id, 'top_up_amount' => 50, 'status' => 'saved',
            'reason' => 'x', 'created_at' => now(), 'updated_at' => now()] + (\Illuminate\Support\Facades\Schema::hasColumn('salary_top_ups', 'user_id') ? ['user_id' => $this->fm->id] : []));

        $this->get(route('salary-budget.index', ['month' => '2026-12']))->assertOk()->assertSee('Category B');
        $this->assertSame('Category B', $this->rows(route('salary-budget.export', ['month' => '2026-12', 'q' => 'category b']))[4][6]);
        $people = collect($this->getJson(route('salary-payments.people', ['month' => '2026-12']))->json('people'));
        $this->assertSame(['Category B', 'Category B'], $people->pluck('category')->all());   // his salary and his top-up
        $this->assertSame('Category B', $this->rows(route('salary-payments.people.export', ['month' => '2026-12']))[4][7]);

        $run = $this->fund($this->gcb, 5000);
        PayList::save([$id]);
        $this->assertStringContainsString('Category B', $this->getJson(route('pay-list.data', $run->id) . '?draw=1&start=0&length=5')->json('data')[0][6]);
        $this->assertSame('Category B', $this->rows(route('pay-list.export', $run->id))[4][6]);
    }

    public function test_the_bank_month_file_follows_the_search_and_filters(): void
    {
        $this->salary('Kofi One', $this->gcb, 1500);
        $this->salary('Ama Two', $this->gcb, 1200);
        $this->salary('Held Guard', $this->gcb, 800, 'hold');
        $this->salary('Esi Eco', $this->eco, 700);
        $url = fn (array $q = []) => route('salaries.bankMonthData', [$this->gcb->id, '2026-12-01']) . '?' . http_build_query($q + ['export' => 'bank']);
        $this->assertSame(['Ama Two' => 1200.0, 'Kofi One' => 1500.0], $this->bankFile($url()));
        $this->assertSame(['Ama Two' => 1200.0], $this->bankFile($url(['search' => ['value' => 'ama']])));
        $this->assertStringContainsString('1 of 2 staff', $this->rows($url(['search' => ['value' => 'ama']]))[2][0]);
        $this->get(route('salaries.bankMonth', [$this->gcb->id, '2026-12-01']))->assertOk()->assertSee('Salary file for this bank');
        $this->get($url(['search' => ['value' => 'nobody']]))->assertRedirect()->assertSessionHas('error');
        // The whole month's file is as it was.
        $this->assertSame(['Ama Two' => 1200.0, 'Kofi One' => 1500.0], $this->bankFile('/exportBank/2026-12-01/' . $this->gcb->id));
    }

    public function test_the_pay_list_file_pays_what_this_payment_pays(): void
    {
        $a = $this->salary('Kofi One', $this->gcb, 1500);
        $b = $this->salary('Ama Two', $this->gcb, 1200);
        $e = $this->salary('Esi Eco', $this->eco, 700);
        $gone = $this->salary('Now Held', $this->gcb, 600);
        $run = $this->fund($this->gcb, 9000);
        PayList::save([$a, $b, $e, $gone]);
        PayList::confirm($run, [$a]);
        PayList::approve($run, [$a]);
        DB::table('salaries')->where('id', $gone)->update(['payment_status' => 'hold']);
        // Kofi also gets a top-up in this payment.
        $top = DB::table('salary_top_ups')->insertGetId(['salary_id' => $a, 'salary_month' => '2026-12-01', 'field_id' => $this->tema->id, 'top_up_amount' => 50, 'status' => 'approved',
            'reason' => 'x', 'created_at' => now(), 'updated_at' => now()] + (\Illuminate\Support\Facades\Schema::hasColumn('salary_top_ups', 'user_id') ? ['user_id' => $this->fm->id] : []));
        DB::table('salary_payments')->insert(['salary_month' => '2026-12-01', 'salary_top_up_id' => $top, 'payment_run_id' => $run->id, 'kind' => 'topup', 'source' => 'payment', 'amount' => 50, 'net_at_payment' => 50, 'created_at' => now()]);

        $url = fn (array $q = []) => route('pay-list.export', $run->id) . '?' . http_build_query($q + ['file' => 'bank', 'group' => 'bank-' . $this->gcb->id]);
        $this->assertSame(['Ama Two' => 1200.0, 'Kofi One' => 1550.0], $this->bankFile($url()));
        $this->assertStringContainsString('incl. top-up 50.00', $this->rows($url())->firstWhere(4, 'Kofi One')[2]);
        $this->assertSame(['Kofi One' => 1550.0], $this->bankFile($url(['status' => 'paid'])));
        $this->assertSame(['Ama Two' => 1200.0], $this->bankFile($url(['status' => 'saved'])));
        $this->assertSame(['Esi Eco' => 700.0], $this->bankFile($url(['group' => 'bank-' . $this->eco->id])));
        $this->get($url(['group' => '']))->assertRedirect()->assertSessionHas('error');

        $first = $this->getJson(route('pay-list.data', $run->id) . '?draw=1&start=1&length=1')->assertOk()->json('data')[0];
        $this->assertStringContainsString('>2<', $first[1]);
        $this->assertSame('Night Supervisor', $first[3]);
        $list = $this->rows(route('pay-list.export', $run->id));
        $this->assertSame([1, 'Night Supervisor'], [$list[4][0], $list[4][3]]);
        $this->assertStringContainsString('Night', $list[4][8]);
    }

    public function test_the_salary_payments_file_is_the_list_on_screen(): void
    {
        $paid = $this->salary('Kofi Paid', $this->gcb, 1500, 'approved');
        PaymentRuns::recordSalary(Salary::find($paid));
        DB::table('salaries')->where('id', $paid)->update(['net_salary' => 1800]);   // 300 still owed
        $part = $this->salary('Ama Part', $this->gcb, 1000);
        DB::table('salary_payments')->insert(['salary_month' => '2026-12-01', 'salary_id' => $part, 'kind' => 'salary', 'source' => 'creditor', 'amount' => 400, 'net_at_payment' => 1000, 'created_at' => now()]);
        $this->salary('Held Guard', $this->gcb, 800, 'hold');
        $this->salary('Esi Eco', $this->eco, 700);

        $url = fn (array $q) => route('salary-payments.people.export', $q + ['month' => '2026-12', 'file' => 'bank', 'bank' => $this->gcb->id, 'channel' => 'bank']);
        $this->assertSame(['Ama Part' => 600.0, 'Kofi Paid' => 1800.0], $this->bankFile($url([])));                       // what the company pays; nobody on hold
        $this->assertSame(['Ama Part' => 600.0, 'Kofi Paid' => 300.0], $this->bankFile($url(['show' => 'left'])));       // only what is still owed
        $this->assertSame(['Kofi Paid' => 1500.0], $this->bankFile($url(['show' => 'paid'])));                          // not what the creditor paid
        $this->assertSame(['Ama Part' => 600.0], $this->bankFile($url(['search' => 'ama'])));
        $this->assertSame(['Ama Part' => 600.0], $this->bankFile($url(['state' => 'pay'])));
        // A bank clicked in the "By bank" table of a wider list.
        $this->assertSame(['Esi Eco' => 700.0], $this->bankFile($url(['bank' => null, 'pick_type' => 'bank', 'pick_key' => 'b' . $this->eco->id])));
        $this->get($url(['bank' => null]))->assertRedirect()->assertSessionHas('error');
        $this->get($url(['run' => 'creditor']))->assertRedirect()->assertSessionHas('error');

        $p = collect($this->getJson(route('salary-payments.people', ['month' => '2026-12']))->json('people'))->firstWhere('name', 'Ama Part');
        $this->assertSame(['Night Supervisor', 'night'], [$p['role'], $p['shift']]);
        $this->get(route('salary-payments.index', ['month' => '2026-12']))->assertOk()->assertSee('Night Supervisor');
    }

    public function test_who_cannot_print_payroll_gets_no_bank_file(): void
    {
        $this->salary('Kofi One', $this->gcb, 1500);
        $nobody = User::create(['name' => 'N', 'email' => Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => $this->tema->id]);
        $this->actingAs($nobody);
        $this->get(route('salary-budget.export', ['month' => '2026-12']))->assertForbidden();
        $this->get(route('salaries.bankMonthData', [$this->gcb->id, '2026-12-01']) . '?export=bank')->assertForbidden();
    }
}

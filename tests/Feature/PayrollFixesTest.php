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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A guard whose net pay is still blank is never marked paid; New Receipt opens without a client;
 * "Move to Main" on the bank and MoMo hold pages releases the guard.
 */
class PayrollFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $fm;
    private Field $tema;
    private Client $acme;
    private Bank $gcb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        $this->tema = Field::forceCreate(['name' => 'Tema']);
        $this->fm = $this->user(Role::FINANCE_MANAGER);
        $this->acme = Client::factory()->create(['field_id' => $this->tema->id, 'business_name' => 'Acme Ltd']);
        $this->gcb = Bank::forceCreate(['name' => 'GCB', 'branch' => 'x', 'acc_number' => '1', 'kind' => 'bank', 'total' => 20000,
            'opening_balance' => 20000, 'opening_date' => '2026-11-01', 'is_active' => true]);
        $this->actingAs($this->fm);
    }

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'email' => Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => $this->tema->id,
            'role_id' => Role::idOf($role), 'department_id' => Department::idOf(Department::ACCOUNTS)]);
    }

    private function guard(string $name): int
    {
        $id = DB::table('employees')->insertGetId(['name' => $name, 'field_id' => $this->tema->id, 'client_id' => $this->acme->id, 'user_id' => $this->fm->id,
            'status' => 'Active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('guard_postings')->insert(['employee_id' => $id, 'client_id' => $this->acme->id, 'shift' => 'day', 'started_on' => '2026-11-01',
            'source' => 'live', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    /** $net null: as "Add to Salaries" leaves it. */
    private function salary(int $guard, ?float $net, string $status = 'pending', string $type = 'Bank'): int
    {
        return DB::table('salaries')->insertGetId(['salary_month' => '2026-11-01', 'employee_id' => $guard, 'field_id' => $this->tema->id,
            'client_id' => $this->acme->id, 'bank_id' => $type === 'Bank' ? $this->gcb->id : null, 'payment_type' => $type, 'payment_status' => $status,
            'net_salary' => $net, 'basic_salary' => 1500, 'user_id' => $this->fm->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function fund(): object
    {
        $this->post(route('salary-funding.store'), ['month' => '2026-11', 'channel' => 'bank', 'payment_date' => now()->toDateString(),
            'lines' => [['bank_id' => $this->gcb->id, 'amount' => 5000]]])->assertSessionHasNoErrors();

        return PaymentRuns::openRun('2026-11-01', 'bank');
    }

    private function act(object $run, string $act, array $ids)
    {
        return $this->post(route('pay-list.act', $run->id), ['act' => $act, 'ids' => $ids]);
    }

    public function test_a_blank_net_is_not_saved_to_the_pay_list(): void
    {
        $blank = $this->salary($this->guard('Kofi Blank'), null);
        $ok = $this->salary($this->guard('Yaw Ready'), 1200);
        $this->fund();
        $this->post('/salariesDeleteMultiple', ['action_type' => 'save', 'salary' => [$blank, $ok]])->assertSessionHas('success', fn ($m) => str_contains($m, 'Kofi Blank (net pay not worked out yet'));
        $this->assertSame([$ok], DB::table('salary_pay_list')->pluck('salary_id')->all());
        $this->post('/salariesDeleteMultiple', ['action_type' => 'save', 'salary' => [$blank]])->assertSessionHas('error');
    }

    public function test_a_blank_net_already_on_the_list_is_not_confirmed_or_approved(): void
    {
        $id = $this->salary($this->guard('Kofi Blank'), 1500);
        $ok = $this->salary($this->guard('Yaw Ready'), 1200);
        $run = $this->fund();
        PayList::save([$id, $ok]);
        DB::table('salaries')->where('id', $id)->update(['net_salary' => null]);

        $this->act($run, 'confirm', [$id])->assertSessionHas('error', fn ($m) => str_contains($m, 'Kofi Blank'))->assertSessionMissing('success');
        $this->act($run, 'confirm', [$id, $ok])->assertSessionHas('warning')->assertSessionHas('success');
        DB::table('salary_pay_list')->where('salary_id', $id)->update(['status' => 'confirmed', 'net_at_confirm' => 0]);   // confirmed before this fix
        $this->act($run, 'approve', [$id])->assertSessionHas('error', fn ($m) => str_contains($m, 'Kofi Blank'));
        $this->assertSame('pending', Salary::find($id)->payment_status);
        $this->assertSame(0, DB::table('salary_payments')->count());

        // Once the net is worked out he goes through as usual.
        DB::table('salaries')->where('id', $id)->update(['net_salary' => 1500]);
        $this->act($run, 'approve', [$id]);                     // changed since confirmed: back to Saved
        $this->act($run, 'confirm', [$id]);
        $this->act($run, 'approve', [$id, $ok])->assertSessionHas('success');
        $this->assertSame(['approved', 'approved'], Salary::whereIn('id', [$id, $ok])->pluck('payment_status')->all());
        $this->assertEquals(2700, DB::table('salary_payments')->sum('amount'));
    }

    public function test_a_receipt_waits_for_the_net_and_pays_only_its_part(): void
    {
        $guard = $this->guard('Kofi Blank');
        $inv = DB::table('invoices')->insertGetId(['client_id' => $this->acme->id, 'invoice_month' => '2026-11-01', 'total' => 5000, 'status' => 'unpaid', 'created_at' => now(), 'updated_at' => now()]);
        $id = $this->salary($guard, null);
        $this->post(route('receipt.multi.store'), ['client_id' => $this->acme->id, 'from' => 'Acme', 'receipt_month' => '2026-12-05', 'mode' => ['cash'], 'cash_amount' => 4400,
            'invoices' => [$inv => ['selected' => '1']], 'pay_salary' => ['on' => '1', 'month' => '2026-11', 'pick' => ["e$guard" => '1'], 'amount' => ["e$guard" => '600']]])
            ->assertSessionHasNoErrors();

        // Opening Salary payments links waiting lines: not while the net is blank.
        $this->get(route('salary-payments.index', ['month' => '2026-11']))->assertOk();
        $this->assertSame('pending', Salary::find($id)->payment_status);
        $this->assertSame('awaiting', DB::table('receipt_salary_payments')->value('status'));

        $salary = Salary::find($id);
        $salary->net_salary = 1500;
        $salary->save();
        $this->assertSame('paid', DB::table('receipt_salary_payments')->value('status'));
        $this->assertSame('pending', Salary::find($id)->payment_status);
        $this->assertEquals(900, Salary::find($id)->toPay());
    }

    public function test_new_receipt_opens_before_a_client_is_chosen(): void
    {
        $this->get(route('receipt.multi.create'))->assertOk()->assertSee('Load invoices');
        $this->get(route('receipt.multi.create', ['client_id' => $this->acme->id]))->assertOk()->assertSee('const psClient = ' . $this->acme->id . ';', false);
    }

    public function test_move_to_main_on_the_bank_and_momo_hold_pages(): void
    {
        $bank = $this->salary($this->guard('Kofi Held'), 1500, 'hold');
        $momo = $this->salary($this->guard('Yaw Rejected'), 1200, 'rejected', 'Cash');
        foreach ([[route('salaries.bankholdMonth', [$this->gcb->id, '2026-11-01']), $bank], [route('salaries.cashholdMonth', [$this->tema->id, '2026-11-01']), $momo]] as [$url, $id]) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertSame(1, preg_match("/salary_action_type'\)\.value='(\w+)'[^>]*>.*?Move to Main/s", $html, $m));
            $this->post('/salariesDeleteMultiple', ['action_type' => $m[1], 'salary' => [$id]])->assertSessionHas('success');
            $this->assertSame('pending', Salary::find($id)->payment_status);
        }

        // Only who may hold may release.
        DB::table('salaries')->where('id', $bank)->update(['payment_status' => 'hold']);
        $this->actingAs($this->user(Role::INVOICE_OFFICER));
        $this->get(route('salaries.bankholdMonth', [$this->gcb->id, '2026-11-01']))->assertOk()->assertDontSee('Move to Main');
        $this->post('/salariesDeleteMultiple', ['action_type' => 'main', 'salary' => [$bank]])->assertSessionHas('error');
        $this->assertSame('hold', Salary::find($bank)->payment_status);
    }
}

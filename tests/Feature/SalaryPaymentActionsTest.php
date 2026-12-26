<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Client;
use App\Models\Department;
use App\Models\Field;
use App\Models\Role;
use App\Models\Salary;
use App\Models\SalaryTopUps;
use App\Models\User;
use App\Support\PayList;
use App\Support\SalaryBudget;
use App\Support\SalaryFunding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** Working the salaries from the lists of the Salary payments page (App\Support\SalaryActions). */
class SalaryPaymentActionsTest extends TestCase
{
    use RefreshDatabase;

    private User $fm;
    private Field $tema;
    private Client $client;
    private Bank $gcb;
    private Bank $wallet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        $this->tema = Field::forceCreate(['name' => 'Tema']);
        $this->fm = $this->user(Role::FINANCE_MANAGER);
        $this->client = Client::factory()->create(['field_id' => $this->tema->id, 'business_name' => 'Acme Ltd']);
        $bank = fn ($name, $kind, $total) => Bank::forceCreate(['name' => $name, 'branch' => 'x', 'acc_number' => Str::random(6), 'kind' => $kind,
            'total' => $total, 'opening_balance' => $total, 'opening_date' => '2026-11-01', 'is_active' => true]);
        $this->gcb = $bank('GCB', 'bank', 20000);
        $this->wallet = $bank('MoMo Wallet', 'momo', 20000);
        $this->actingAs($this->fm);
    }

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'email' => Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => $this->tema->id,
            'role_id' => Role::idOf($role), 'department_id' => Department::idOf(Department::ACCOUNTS)]);
    }

    private function salary(string $name, ?Bank $bank = null, ?float $net = 900, string $status = 'pending', array $more = []): int
    {
        $emp = DB::table('employees')->insertGetId(['name' => $name, 'field_id' => $this->tema->id, 'user_id' => $this->fm->id,
            'status' => 'Active', 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('salaries')->insertGetId($more + ['salary_month' => '2026-12-01', 'employee_id' => $emp, 'field_id' => $this->tema->id,
            'client_id' => $this->client->id, 'bank_id' => $bank?->id, 'payment_type' => $bank ? 'Bank' : 'Cash', 'payment_status' => $status,
            'net_salary' => $net, 'basic_salary' => 1000, 'shift' => 'Day', 'user_id' => $this->fm->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function fundMomo(float $amount): object
    {
        $this->post(route('salary-funding.store'), ['month' => '2026-12', 'channel' => 'momo', 'payment_date' => now()->toDateString(),
            'wallet_id' => $this->wallet->id, 'wallet_amount' => $amount])->assertSessionHasNoErrors();

        return SalaryFunding::openRun('2026-12-01', 'momo');
    }

    private function act(string $act, array $ids, array $more = [])
    {
        return $this->postJson(route('salary-payments.people.act'), ['act' => $act, 'ids' => implode(',', $ids)] + $more);
    }

    private function pay(object $run, array $ids): void
    {
        PayList::save($ids);
        PayList::confirm($run, $ids);
        $this->assertSame(count($ids), PayList::approve($run, $ids)['approved']);
    }

    private function payStatus(int $id): string
    {
        return (string) DB::table('salaries')->where('id', $id)->value('payment_status');
    }

    /** name => row of the list */
    private function rows(array $q = [])
    {
        return collect($this->getJson(route('salary-payments.people', $q + ['month' => '2026-12']))->assertOk()->json('people'))->keyBy('name');
    }

    public function test_a_guard_goes_from_budget_to_pay_list_and_off_it_in_the_list(): void
    {
        $a = $this->salary('Ama');
        $b = $this->salary('Kofi', null, 700);
        $this->act('save', [$a])->assertOk()->assertJson(['level' => 'error']);   // no funds yet
        $this->act('budget', [$a, $b])->assertOk()->assertJson(['level' => 'success']);
        $this->assertTrue($this->rows()['Ama']['budget']);
        $this->assertSame(1600.0, SalaryBudget::total('2026-12-01', 'momo')['amount']);

        $run = $this->fundMomo(1000);
        $this->assertEquals(1000, $this->getJson(route('salary-payments.people', ['month' => '2026-12']))->json('funds.momo.free'));
        // Together they are more than the funds: nothing saved without a reason.
        $this->act('save', [$a, $b])->assertJson(['level' => 'error']);
        $this->assertSame(0, DB::table('salary_pay_list')->count());
        $this->act('save', [$a])->assertJson(['level' => 'success']);
        $row = $this->rows()['Ama'];
        $this->assertSame(['listed', 'saved', $run->id, false], [$row['state'], $row['list'], $row['list_run'], $row['budget']]);
        $this->act('unlist', [$a])->assertJson(['level' => 'success']);
        $this->assertSame('pay', $this->rows()['Ama']['state']);
        $this->act('save', [$a, $b], ['reason' => 'Approved by the director'])->assertJson(['level' => 'success']);
        $this->assertSame(2, DB::table('salary_pay_list')->where('status', 'saved')->count());
    }

    public function test_hold_takes_a_guard_off_the_pay_list_and_never_touches_a_paid_one(): void
    {
        [$paid, $listed, $plain] = [$this->salary('Paid'), $this->salary('Listed'), $this->salary('Plain')];
        $run = $this->fundMomo(5000);
        $this->pay($run, [$paid]);
        PayList::save([$listed]);

        $this->act('hold', [$paid, $listed, $plain], ['reason' => 'Uniform not returned'])->assertOk()
            ->assertJson(['level' => 'warning'])->assertJsonFragment(['message' => '2 guards put on hold. Skipped: Paid (paid already, unapprove him first).']);
        $this->assertSame(['approved', 'hold', 'hold'], [$this->payStatus($paid), $this->payStatus($listed), $this->payStatus($plain)]);
        $this->assertSame('removed', DB::table('salary_pay_list')->where('salary_id', $listed)->value('status'));
        $this->assertSame(['held', 'Uniform not returned'], [$this->rows()['Listed']['state'], $this->rows()['Listed']['note']]);

        $this->act('main', [$listed, $plain, $paid])->assertJson(['level' => 'warning']);
        $this->assertSame(['pending', 'pending'], [$this->payStatus($listed), $this->payStatus($plain)]);
    }

    /** The old Master page can put a paid guard on hold. Back to main he is paid, not pending: he would be paid twice. */
    public function test_a_guard_held_after_he_was_paid_goes_back_to_paid(): void
    {
        $id = $this->salary('Yaw');
        $run = $this->fundMomo(5000);
        $this->pay($run, [$id]);
        $this->post('/salariesBulkCash', ['action_type' => 'hold', 'salary' => [$id]]);
        $this->assertSame('hold', $this->payStatus($id));
        $this->act('delete', [$id])->assertJson(['level' => 'error']);
        $this->act('main', [$id])->assertOk()->assertSee('marked paid again');
        $this->assertSame('approved', $this->payStatus($id));
        $this->assertSame(1, DB::table('salary_payments')->where('salary_id', $id)->count());
    }

    public function test_unapprove_needs_a_note_and_gives_the_money_back(): void
    {
        $id = $this->salary('Esi');
        $run = $this->fundMomo(5000);
        $this->pay($run, [$id]);
        $this->act('unapprove', [$id], ['reason' => 'no'])->assertJson(['level' => 'error']);
        $this->assertSame('approved', $this->payStatus($id));
        $this->act('unapprove', [$id], ['reason' => 'Wrong wallet number'])->assertJson(['level' => 'success']);
        $this->assertSame('pending', $this->payStatus($id));
        $this->assertSame(0, DB::table('salary_payments')->where('salary_id', $id)->count());
        $this->assertEquals(20000, $this->wallet->fresh()->total);
    }

    public function test_a_top_up_is_added_paid_and_reversed_in_the_list(): void
    {
        [$a, $b] = [$this->salary('Ama'), $this->salary('Kofi')];
        $run = $this->fundMomo(5000);
        $this->pay($run, [$a]);
        // One added on the Transactions page, never filled in: used, not doubled.
        $this->post('/salariesBulkCash', ['action_type' => 'topup', 'salary' => [$a]]);
        $this->act('topup', [$a], ['amounts' => [$a => 120]])->assertJson(['level' => 'error']);   // no reason
        $this->act('topup', [$a, $b], ['amounts' => [$a => 120, $b => 50], 'reason' => 'Overtime missed'])->assertJson(['level' => 'warning'])->assertSee('Kofi');
        $top = SalaryTopUps::sole();
        $this->assertEquals(['saved', 120, 'Cash', 'Overtime missed'], [$top->status, $top->top_up_amount, $top->payment_type, $top->reason]);
        $this->act('topup', [$a], ['amounts' => [$a => 10], 'reason' => 'Again'])->assertJson(['level' => 'error']);
        $this->assertSame('topup', $this->rows(['row' => 'topup'])['Ama']['state']);

        $this->act('topup_pay', [$top->id])->assertJson(['level' => 'success']);
        $this->act('topup_pay', [$top->id])->assertJson(['level' => 'error']);   // not twice
        $this->assertEquals(120, DB::table('salary_payments')->where('salary_top_up_id', $top->id)->sum('amount'));
        $this->assertEquals(20000 - 900 - 120, $this->wallet->fresh()->total);
        $this->act('topup_delete', [$top->id])->assertJson(['level' => 'error']);
        $this->act('topup_reverse', [$top->id])->assertJson(['level' => 'success']);
        $this->assertEquals(20000 - 900, $this->wallet->fresh()->total);
        $this->assertSame('reversed', $top->fresh()->status);
    }

    public function test_only_salaries_nobody_paid_are_deleted(): void
    {
        [$paid, $free, $part] = [$this->salary('Paid'), $this->salary('Free'), $this->salary('Part')];
        $run = $this->fundMomo(5000);
        $this->pay($run, [$paid]);
        PayList::save([$free]);
        DB::table('salary_payments')->insert(['salary_month' => '2026-12-01', 'salary_id' => $part, 'kind' => 'salary', 'source' => 'receipt', 'receipt_id' => 7,
            'amount' => 400, 'net_at_payment' => 900, 'created_at' => now()]);
        $this->assertEquals(500, $this->rows()['Part']['to_pay']);
        $this->act('delete', [$paid, $free, $part])->assertJson(['level' => 'warning']);
        $this->assertEqualsCanonicalizing([$paid, $part], DB::table('salaries')->pluck('id')->all());
        $this->assertSame(0, DB::table('salary_pay_list')->whereIn('status', PayList::LIVE)->count());
    }

    public function test_who_can_do_what(): void
    {
        $id = $this->salary('Ama');
        $all = ['save', 'budget', 'unlist', 'hold', 'main', 'unapprove', 'topup', 'topup_pay', 'topup_reverse', 'topup_delete', 'delete'];
        $allowed = [
            Role::INVOICE_OFFICER => ['save', 'budget', 'unlist'],   // adds to payroll, pays nothing out
            Role::INTERNAL_AUDITOR => [],
            Role::DIRECTOR => [],                                    // confirms and approves on the pay list page
        ];
        foreach ($allowed as $role => $can) {
            $this->actingAs($this->user($role));
            foreach ($all as $act) {
                $this->assertSame(in_array($act, $can, true) ? 200 : 403, $this->act($act, [$id])->status(), "$role $act");
            }
        }
        $this->assertSame('pending', $this->payStatus($id));
        $this->actingAs($this->user(Role::INTERNAL_AUDITOR))->get(route('salary-payments.index', ['month' => '2026-12']))->assertOk()->assertDontSee('Choose guards to pay');
        $this->actingAs($this->fm)->get(route('salary-payments.index', ['month' => '2026-12']))->assertOk()->assertSee('Choose guards to pay');
        $this->act('approve', [$id])->assertStatus(422);
        $this->act('save', [])->assertStatus(422);
    }

    public function test_filters_reach_excel_and_the_details_load_apart(): void
    {
        $this->salary('First', null, 900, 'pending', ['pay_priority' => 2, 'pay_priority_reason' => 'Pay first']);
        $this->salary('Later', $this->gcb);
        $this->salary('Held', null, 900, 'hold', ['hold_reason' => 'Absent']);
        $budgeted = $this->salary('Planned');
        $this->act('budget', [$budgeted]);
        $names = function (array $q) {
            $file = $this->get(route('salary-payments.people.export', $q + ['month' => '2026-12']))->assertOk()->baseResponse->getFile()->getPathname();

            return collect(array_slice(IOFactory::load($file)->getActiveSheet()->toArray(null, true, false), 4))->pluck(1)->filter()
                ->reject(fn ($n) => str_ends_with($n, ' staff'))->values()->all();
        };
        $this->assertSame(['First'], $names(['priority' => 'flagged']));
        $this->assertSame(['Held'], $names(['state' => 'held']));
        $this->assertSame(['Planned'], $names(['state' => 'budget']));
        $this->assertCount(4, $names(['category' => 'none', 'invoice' => 'inv-none']));
        $this->assertSame([], $names(['category' => 'Category A']));

        $d = $this->getJson(route('salary-payments.people.details', ['month' => '2026-12', 'clients' => 1, 'ids' => (string) $budgeted]))->assertOk()->json();
        $this->assertSame('inv-none', $d['invoices'][$this->client->id]['key']);
        $this->assertStringContainsString('No attendance', $d['worked'][$budgeted]);
    }
}

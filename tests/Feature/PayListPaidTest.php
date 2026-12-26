<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Department;
use App\Models\Field;
use App\Models\Role;
use App\Models\SalaryTopUps;
use App\Models\User;
use App\Support\PayList;
use App\Support\SalaryActions;
use App\Support\SalaryFunding;
use App\Support\SalaryUnapproval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** Approved staff stay on their pay list as Paid; and the deduction lists of the Salaries report. */
class PayListPaidTest extends TestCase
{
    use RefreshDatabase;

    private User $fm;
    private array $offices;
    private Bank $gcb;
    private Bank $eco;
    private Bank $wallet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        $this->offices = [Field::forceCreate(['name' => 'Tema']), Field::forceCreate(['name' => 'Kumasi'])];
        $this->fm = $this->user(Role::FINANCE_MANAGER);
        $bank = fn ($name, $kind) => Bank::forceCreate(['name' => $name, 'branch' => 'x', 'acc_number' => Str::random(6), 'kind' => $kind,
            'total' => 50000, 'opening_balance' => 50000, 'opening_date' => '2026-11-01', 'is_active' => true]);
        [$this->gcb, $this->eco, $this->wallet] = [$bank('GCB', 'bank'), $bank('Ecobank', 'bank'), $bank('MoMo Wallet', 'momo')];
        $this->actingAs($this->fm);
    }

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'email' => Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => $this->offices[0]->id,
            'role_id' => Role::idOf($role), 'department_id' => Department::idOf(Department::ACCOUNTS)]);
    }

    private function salary(string $name, ?Bank $bank = null, int $office = 0, array $more = []): int
    {
        $emp = DB::table('employees')->insertGetId(['name' => $name, 'field_id' => $this->offices[$office]->id, 'user_id' => $this->fm->id,
            'status' => 'Active', 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('salaries')->insertGetId($more + ['salary_month' => '2026-12-01', 'employee_id' => $emp, 'field_id' => $this->offices[$office]->id,
            'bank_id' => $bank?->id, 'payment_type' => $bank ? 'Bank' : 'Cash', 'payment_status' => 'pending', 'net_salary' => 900, 'basic_salary' => 1000,
            'user_id' => $this->fm->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function fund(string $channel): object
    {
        $this->post(route('salary-funding.store'), ['month' => '2026-12', 'channel' => $channel, 'payment_date' => now()->toDateString()]
            + ($channel === 'momo' ? ['wallet_id' => $this->wallet->id, 'wallet_amount' => 9000] : ['lines' => [['bank_id' => $this->gcb->id, 'amount' => 9000]]]))->assertSessionHasNoErrors();

        return SalaryFunding::openRun('2026-12-01', $channel);
    }

    private function table(object $run, array $q = []): array
    {
        return $this->getJson(route('pay-list.data', $run->id) . '?' . http_build_query($q + ['draw' => 1, 'start' => 0, 'length' => 50]))->assertOk()->json();
    }

    public function test_approved_staff_stay_on_the_list_as_paid_per_bank_and_office(): void
    {
        $a = $this->salary('Ama Paid', $this->gcb);
        $b = $this->salary('Kofi Paid', $this->eco, 1);
        $c = $this->salary('Yaw Waits', $this->gcb);
        $run = $this->fund('bank');
        PayList::save([$a, $b, $c]);
        PayList::confirm($run, [$a, $b]);
        PayList::approve($run, [$a, $b]);

        $j = $this->table($run);
        $this->assertSame(3, $j['recordsTotal']);
        $this->assertStringContainsString('Yaw Waits', $j['data'][0][2]);        // what is still to do comes first
        $this->assertSame([$c], array_column($j['ticks'], 'id'));                // a paid one is never ticked
        $this->assertStringNotContainsString('checkbox', $j['data'][1][0]);
        $this->assertSame(2, $this->table($run, ['status' => 'paid'])['recordsTotal']);
        $j = $this->table($run, ['status' => 'paid', 'group' => 'bank-' . $this->eco->id]);
        $this->assertSame(1, $j['recordsTotal']);
        $this->assertStringContainsString('Kofi Paid', $j['data'][0][2]);
        $this->assertSame(1, $this->table($run, ['status' => 'saved'])['recordsTotal']);

        $this->get(route('pay-list.show', $run->id))->assertOk()->assertSee('Paid 2')->assertSee('Ecobank')->assertSee('1,800.00');
        $this->get(route('salary-payments.index', ['month' => '2026-12']))->assertOk()->assertSee('1 saved · 0 confirmed · 2 paid');

        // What was funded and what is left do not change by showing them.
        $this->assertSame(900.0, PayList::listed($run)['saved']['amount']);
        $this->assertSame(9000.0 - 1800 - 900, PayList::free($run, 'bank'));

        // An action sent with a paid one does nothing to him.
        $this->post(route('pay-list.act', $run->id), ['act' => 'remove', 'ids' => [$a]]);
        $this->assertSame('approved', DB::table('salaries')->where('id', $a)->value('payment_status'));

        SalaryUnapproval::run([$a], 'Wrong account number');
        $this->assertSame(1, $this->table($run, ['status' => 'paid'])['recordsTotal']);
    }

    public function test_paid_adds_up_to_the_payment_with_top_ups_after_closing_and_in_excel(): void
    {
        $a = $this->salary('Ama');
        $b = $this->salary('Esi', null, 1);
        $run = $this->fund('momo');
        PayList::save([$a, $b]);
        PayList::confirm($run, [$a, $b]);
        PayList::approve($run, [$a, $b]);
        SalaryActions::run('topup', [$a], ['amounts' => [$a => 120], 'reason' => 'Overtime missed']);
        SalaryActions::run('topup_pay', [SalaryTopUps::sole()->id]);

        $rows = PayList::paidRows($run);
        $this->assertCount(3, $rows);
        $this->assertSame(3, PayList::paidCount($run));
        $this->assertEqualsWithDelta(SalaryFunding::paid($run), $rows->sum('net'), 0.001);
        $this->assertStringContainsString('top-up', collect($this->table($run)['data'])->pluck(10)->implode(' '));

        DB::table('payment_runs')->where('id', $run->id)->update(['status' => 'closed']);
        $this->assertSame(3, $this->table($run)['recordsTotal']);
        $this->get(route('pay-list.show', $run->id))->assertOk()->assertSee('Closed')->assertDontSee('id="plMove"', false);

        $sheet = function (array $q) use ($run) {
            $file = $this->get(route('pay-list.export', $run->id) . '?' . http_build_query($q))->assertOk()->baseResponse->getFile()->getPathname();

            return collect(IOFactory::load($file)->getActiveSheet()->toArray(null, true, false));
        };
        $this->assertEquals(1920, $sheet([])->firstWhere(0, 'Total')[11]);
        $this->assertEquals(900, $sheet(['group' => 'momo-' . $this->offices[1]->id])->firstWhere(0, 'Total')[11]);
        $this->assertSame('1 on the list', $sheet(['q' => 'esi'])->firstWhere(0, 'Total')[1]);
    }

    public function test_a_director_sees_the_rows_of_the_list_he_approves(): void
    {
        $a = $this->salary('Ama');
        $run = $this->fund('momo');
        PayList::save([$a]);
        $this->actingAs($this->user(Role::DIRECTOR));
        $this->get(route('pay-list.show', $run->id))->assertOk();
        $this->assertSame(1, $this->table($run)['recordsTotal']);
    }

    public function test_deductions_list_their_offices_and_staff_with_search_and_excel(): void
    {
        $this->salary('Ama Mensah', null, 0, ['tax' => 50, 'iou' => 20]);
        $kofi = $this->salary('Kofi Owusu', null, 1, ['tax' => 30, 'payment_status' => 'approved']);
        $this->salary('Held Guard', null, 0, ['tax' => 99, 'payment_status' => 'hold']);
        $this->salary('No Tax', null, 0, ['tax' => 0]);
        $this->salary('Other Month', null, 0, ['tax' => 7, 'salary_month' => '2026-11-01']);
        $this->salary('Pension', null, 0, ['ssnit_tobe_paid13_5' => 135, 'ssnit_tier1_0_5' => 5, 'ssnit_tier2_5' => 50, 'ssnit_comp_cont_13' => 130]);
        $get = fn (array $q) => $this->getJson(route('salaries.report.item', $q + ['period' => 'monthly', 'month' => '2026-12']))->assertOk()->json();

        $d = $get(['item' => 'tax']);
        $this->assertSame(['Kumasi', 'Tema'], array_column($d['offices'], 'name'));
        $this->assertEquals([80, 2], [$d['total']['amounts'][0], $d['total']['staff']]);
        $this->assertSame(['Kofi Owusu', 'Ama Mensah'], array_column($d['staff'], 'name'));
        $this->assertSame(['Ama Mensah'], array_column($get(['item' => 'tax', 'office' => $this->offices[0]->id])['staff'], 'name'));
        $this->assertSame(['Kofi Owusu'], array_column($get(['item' => 'tax', 'search' => 'owu'])['staff'], 'name'));
        $no = employee_no(DB::table('salaries')->where('id', $kofi)->value('employee_id'));
        $this->assertSame(['Kofi Owusu'], array_column($get(['item' => 'tax', 'search' => $no])['staff'], 'name'));
        $this->assertCount(3, $get(['item' => 'tax', 'period' => 'quarterly'])['staff']);
        $d = $get(['item' => 'ssnit_tobe_paid13_5']);
        $this->assertSame(['Tier 1', 'Tier 2', 'Contribution 13%', 'Contribution 13.5%'], $d['columns']);
        $this->assertEquals([5, 50, 130, 135], $d['staff'][0]['amounts']);
        $this->getJson(route('salaries.report.item', ['item' => 'net_salary', 'month' => '2026-12']))->assertStatus(422);

        $file = $this->get(route('salaries.report.item.export', ['item' => 'tax', 'month' => '2026-12']))->assertOk()->baseResponse->getFile()->getPathname();
        $total = collect(IOFactory::load($file)->getActiveSheet()->toArray(null, true, false))->firstWhere(0, 'Total');
        $this->assertEquals(['2 staff', 80], [$total[2], $total[8]]);
        // The same totals as the old page behind the tax tab.
        $this->get('/salariesTaxMonth/' . $this->offices[0]->id . '/December 2026')->assertOk()->assertSee('50.00')->assertDontSee('HELD GUARD');
    }

    /** The report page itself uses MySQL functions: only where the tests run on MySQL. */
    public function test_report_page_shows_the_items(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            $this->markTestSkipped('The Salaries report needs MySQL.');
        }
        $this->salary('Ama Mensah', null, 0, ['tax' => 50, 'overtime' => 75]);
        $this->get(route('salaries.report', ['month' => '2026-12']))->assertOk()->assertSee('Deductions and earnings, by staff')->assertSee('data-item="tax"', false)->assertSee('data-item="overtime"', false);
    }
}

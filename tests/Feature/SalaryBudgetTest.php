<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Department;
use App\Models\Field;
use App\Models\Role;
use App\Models\Salary;
use App\Models\User;
use App\Support\PayList;
use App\Support\SalaryBudget;
use App\Support\SalaryFunding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Guards chosen before funding, what the payment needs, then funded and moved to the pay list. */
class SalaryBudgetTest extends TestCase
{
    use RefreshDatabase;

    private User $fm;
    private Field $tema;
    private Bank $gcb;
    private Bank $eco;
    private Bank $wallet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        $this->tema = Field::forceCreate(['name' => 'Tema']);
        $this->fm = $this->user(Role::FINANCE_MANAGER);
        $bank = fn ($name, $kind, $total) => Bank::forceCreate(['name' => $name, 'branch' => 'x', 'acc_number' => Str::random(6), 'kind' => $kind,
            'total' => $total, 'opening_balance' => $total, 'opening_date' => '2026-11-01', 'is_active' => true]);
        $this->gcb = $bank('GCB', 'bank', 20000);
        $this->eco = $bank('Ecobank', 'bank', 1000);
        $this->wallet = $bank('MoMo Wallet', 'momo', 5000);
        $this->actingAs($this->fm);
    }

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'email' => Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => $this->tema->id,
            'role_id' => Role::idOf($role), 'department_id' => Department::idOf(Department::ACCOUNTS)]);
    }

    private function salary(string $name, ?Bank $bank, ?float $net, string $status = 'pending', string $month = '2026-12-01'): int
    {
        $emp = DB::table('employees')->insertGetId(['name' => $name, 'field_id' => $this->tema->id, 'user_id' => $this->fm->id,
            'status' => 'Active', 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('salaries')->insertGetId(['salary_month' => $month, 'employee_id' => $emp, 'field_id' => $this->tema->id,
            'bank_id' => $bank?->id, 'payment_type' => $bank ? 'Bank' : 'Cash', 'payment_status' => $status, 'net_salary' => $net,
            'basic_salary' => 1000, 'shift' => 'Day', 'user_id' => $this->fm->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function budget(array $ids)
    {
        return $this->post('/salariesDeleteMultiple', ['action_type' => 'budget', 'salary' => $ids]);
    }

    private function fund(string $channel, array $data)
    {
        return $this->post(route('salary-funding.store'), $data + ['month' => '2026-12', 'channel' => $channel, 'payment_date' => now()->toDateString()]);
    }

    public function test_guards_are_budgeted_before_any_funding_and_nothing_is_paid_or_reserved(): void
    {
        $a = $this->salary('Kofi Bank', $this->gcb, 1500);
        $b = $this->salary('Ama Eco', $this->eco, 1200);
        $c = $this->salary('Yaw Momo', null, 900);
        $this->salary('Not Chosen', $this->gcb, 5000);
        $skip = [$this->salary('Blank Net', $this->gcb, null), $this->salary('Held Guard', $this->gcb, 700, 'hold')];
        $this->budget([$a, $b, $c, ...$skip])->assertSessionHas('success', fn ($m) => str_contains($m, 'Bank GH₵ 2,700.00, MoMo GH₵ 900.00')
            && str_contains($m, 'Blank Net (net pay not worked out') && str_contains($m, 'Held Guard (hold)'));
        $this->budget([$a])->assertSessionHas('error');

        $this->assertSame([0, 0, 0], [DB::table('payment_runs')->count(), DB::table('salary_pay_list')->count(), DB::table('payment_run_funds')->count()]);
        $this->assertSame('pending', Salary::find($a)->payment_status);
        $this->assertEquals(['n' => 2, 'amount' => 2700.0, 'free' => 0.0, 'to_fund' => 2700.0, 'funded' => false, 'run' => null], SalaryBudget::plan('2026-12-01', 'bank'));
        $this->assertSame(0, SalaryBudget::total('2026-11-01', 'bank')['n']);

        $eco = SalaryBudget::groups(SalaryBudget::salaries('2026-12-01'))['bank']->firstWhere('name', 'Ecobank');
        $this->assertEquals([1200, 1000, 200], [$eco->amount, $eco->free, $eco->short]);

        $this->get(route('salary-budget.index', ['month' => '2026-12']))->assertOk()->assertSee('3,600.00')->assertSee('Kofi Bank')->assertDontSee('Not Chosen');
        $this->get(route('salary-funding.create', ['month' => '2026-12', 'channel' => 'bank', 'budget' => 1]))->assertOk()->assertSee('Use the budget');
        $this->get(route('salary-payments.index', ['month' => '2026-12']))->assertOk()->assertSee('Salary budget:');
        $cells = json_encode($this->getJson(route('salaries.bankMonthData', [$this->gcb->id, '2026-12-01']) . '?draw=1&start=0&length=50')->json('data'));
        $this->assertSame(1, substr_count($cells, '>Budget<'));
    }

    public function test_funding_moves_the_budget_of_that_channel_to_the_pay_list(): void
    {
        $a = $this->salary('Kofi Bank', $this->gcb, 1500);
        $c = $this->salary('Yaw Momo', null, 900);
        $this->budget([$a, $c]);
        $this->fund('bank', ['lines' => [['bank_id' => $this->gcb->id, 'amount' => 1500]], 'budget_to_list' => '2026-12'])->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($m) => str_contains($m, '1 guard(s) (GH₵ 1,500.00) moved from the budget'));
        $this->assertSame([$a => 'saved'], DB::table('salary_pay_list')->pluck('status', 'salary_id')->all());
        $this->assertSame([$c], DB::table('salary_budget_list')->pluck('salary_id')->all());

        // MoMo: funded without the tick, then moved from the budget page; confirmed and approved as usual.
        $this->fund('momo', ['wallet_id' => $this->wallet->id, 'wallet_amount' => 900])->assertSessionHasNoErrors();
        $this->assertSame(1, SalaryBudget::total('2026-12-01', 'momo')['n']);
        $this->get(route('salary-budget.index', ['month' => '2026-12']))->assertOk()->assertSee('Move 1 to the pay list');
        $this->post(route('salary-budget.act'), ['act' => 'pay_list', 'month' => '2026-12', 'channel' => 'momo'])->assertSessionHas('success');
        $run = SalaryFunding::openRun('2026-12-01', 'momo');
        PayList::confirm($run, [$c]);
        $this->assertSame(1, PayList::approve($run, [$c])['approved']);
        $this->assertSame(0, DB::table('salary_budget_list')->count());
    }

    public function test_short_funds_leave_the_guards_in_the_budget_and_show_what_is_missing(): void
    {
        $a = $this->salary('Kofi Bank', $this->gcb, 1500);
        $b = $this->salary('Ama Bank', $this->gcb, 1200);
        $this->budget([$a, $b]);
        $this->fund('bank', ['lines' => [['bank_id' => $this->gcb->id, 'amount' => 2000]], 'budget_to_list' => '2026-12'])
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'still in the budget'));
        $this->assertSame(0, DB::table('salary_pay_list')->count());
        $p = SalaryBudget::plan('2026-12-01', 'bank');
        $this->assertEquals([2700, 2000, 700], [$p['amount'], $p['free'], $p['to_fund']]);
        $this->post(route('salary-budget.act'), ['act' => 'pay_list', 'month' => '2026-12', 'channel' => 'bank'])->assertSessionHas('error');

        // Taking one off makes it fit.
        $this->post(route('salary-budget.act'), ['act' => 'remove', 'month' => '2026-12', 'ids' => [$b]])->assertSessionHas('success');
        $this->post(route('salary-budget.act'), ['act' => 'pay_list', 'month' => '2026-12', 'channel' => 'bank'])->assertSessionHas('success');
        $this->assertSame('pending', Salary::find($b)->payment_status);
    }

    public function test_the_budget_follows_changes_to_the_salaries(): void
    {
        $a = $this->salary('Kofi Bank', $this->gcb, 1500);
        $b = $this->salary('Ama Bank', $this->gcb, 1200);
        $this->budget([$a, $b]);
        DB::table('salaries')->where('id', $a)->update(['net_salary' => 1450]);
        DB::table('salaries')->where('id', $b)->update(['payment_status' => 'hold']);
        $this->assertEquals(['n' => 1, 'amount' => 1450.0], SalaryBudget::total('2026-12-01', 'bank'));
        // A creditor paid part: only the balance is budgeted.
        DB::table('salary_payments')->insert(['salary_month' => '2026-12-01', 'salary_id' => $a, 'kind' => 'salary', 'source' => 'creditor', 'amount' => 450, 'net_at_payment' => 1450, 'created_at' => now()]);
        $this->assertEquals(1000, SalaryBudget::total('2026-12-01', 'bank')['amount']);
        // Saved straight to the pay list: no longer in the budget.
        $this->fund('bank', ['lines' => [['bank_id' => $this->gcb->id, 'amount' => 1000]]]);
        PayList::save([$a]);
        $this->assertSame(0, SalaryBudget::total('2026-12-01', 'bank')['n']);
    }

    /** Each bank / office row lists its own guards: the row and its guards carry the same key, and add up. */
    public function test_banks_and_offices_are_linked_to_their_guards(): void
    {
        $this->test_guards_are_budgeted_before_any_funding_and_nothing_is_paid_or_reserved();
        $salaries = \App\Support\SalaryBudget::salaries('2026-12-01');
        $groups = collect(\App\Support\SalaryBudget::groups($salaries))->flatten(1);
        $html = $this->get(route('salary-budget.index', ['month' => '2026-12']))->assertOk()->getContent();
        $this->assertNotEmpty($groups);
        foreach ($groups as $g) {
            $mine = $salaries->filter(fn ($s) => \App\Support\SalaryBudget::groupKey($s) === $g->key);
            $this->assertSame([$g->staff, $g->amount], [$mine->count(), round($mine->sum(fn ($s) => $s->toPay()), 2)]);
            $this->assertStringContainsString('class="sb-g" data-group="' . $g->key . '"', $html);
            $this->assertSame($g->staff, substr_count($html, '<tr data-group="' . $g->key . '"'));
        }
        $this->assertSame($salaries->count(), $groups->sum('staff'));
    }

    public function test_who_can_see_and_change_the_budget(): void
    {
        $a = $this->salary('Kofi Bank', $this->gcb, 1500);
        $this->actingAs($this->user(Role::INVOICE_OFFICER));
        $this->budget([$a])->assertSessionHas('success');
        $this->actingAs($this->user(Role::DIRECTOR));
        $this->get(route('salary-budget.index', ['month' => '2026-12']))->assertOk()->assertSee('Kofi Bank')->assertDontSee('Fund Bank');
        $this->actingAs($this->user(Role::INTERNAL_AUDITOR));
        $this->get(route('salary-budget.index', ['month' => '2026-12']))->assertOk()->assertDontSee('id="sbRemove"', false);
        $this->post(route('salary-budget.act'), ['act' => 'remove', 'month' => '2026-12', 'ids' => [$a]])->assertForbidden();
        $this->assertSame(1, DB::table('salary_budget_list')->count());
    }
}

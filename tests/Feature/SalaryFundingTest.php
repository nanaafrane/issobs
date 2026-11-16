<?php

namespace Tests\Feature;

use App\Models\AccountPayment;
use App\Models\Bank;
use App\Models\Client;
use App\Models\Department;
use App\Models\employee;
use App\Models\Expense;
use App\Models\Field;
use App\Models\Role;
use App\Models\Salary;
use App\Models\User;
use App\Support\SalaryFunding;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Salary funding: money out of Accounts first, approvals against it, close with return / carry. */
class SalaryFundingTest extends TestCase
{
    use RefreshDatabase;

    private User $fm;
    private Field $field;
    private Client $client;
    private Bank $gcb;
    private Bank $eco;
    private Bank $wallet;
    private array $s = [];   // name => Salary

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-25 10:00'));
        // The salary-payments page uses MySQL's DATE_FORMAT; give SQLite the same.
        DB::connection()->getPdo()->sqliteCreateFunction('DATE_FORMAT', fn ($d, $f) => $d ? date(strtr($f, ['%Y' => 'Y', '%m' => 'm', '%d' => 'd']), strtotime($d)) : null, 2);
        $dept = Department::create(['name' => 'Accounts']);
        $this->fm = User::factory()->create(['department_id' => $dept->id, 'role_id' => Role::create(['name' => 'Finance Manager', 'department_id' => $dept->id])->id]);
        $this->field = Field::create(['name' => 'Accra', 'user_id' => $this->fm->id, 'number' => '0300000000']);
        $this->fm->update(['field_id' => $this->field->id]);
        $this->client = Client::create(['name' => 'DVLA', 'business_name' => 'DVLA HQ', 'phone_number' => '0240000000', 'address' => 'Accra',
            'field_id' => $this->field->id, 'status' => 'active', 'ho_status' => 'approved', 'user_id' => $this->fm->id]);
        $this->gcb = $this->account('GCB Main', 'bank', 100000);
        $this->eco = $this->account('Ecobank Ops', 'bank', 50000);
        $this->wallet = $this->account('Company MoMo', 'momo', 5000);

        foreach (['ama' => ['Bank', 1500], 'kofi' => ['Bank', 1200], 'yaw' => ['Cash', 900], 'esi' => ['Cash', 800]] as $name => [$type, $net]) {
            $e = new employee();
            $e->forceFill(['name' => strtoupper($name), 'status' => 'Active', 'ho_status' => 'approved', 'client_id' => $this->client->id,
                'field_id' => $this->field->id, 'basic_salary' => $net, 'payment_type' => $type, 'user_id' => $this->fm->id])->save();
            DB::table('payment_infos')->insert(['employee_id' => $e->id, 'bank_id' => $type === 'Bank' ? $this->gcb->id : null, 'acc_number' => '1',
                'user_id' => $this->fm->id, 'created_at' => now(), 'updated_at' => now()]);
            $s = new Salary();
            $s->forceFill(['employee_id' => $e->id, 'salary_month' => '2026-11-01', 'field_id' => $this->field->id, 'client_id' => $this->client->id,
                'payment_type' => $type, 'bank_id' => $type === 'Bank' ? $this->gcb->id : null,
                'basic_salary' => $net, 'net_salary' => $net, 'payment_status' => 'pending'])->save();
            $this->s[$name] = $s;
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function account(string $name, string $kind, float $balance): Bank
    {
        $b = Bank::create(['name' => $name, 'kind' => $kind, 'branch' => 'HQ', 'acc_number' => $name]);
        $b->forceFill(['total' => $balance])->save();

        return $b;
    }

    private function fund(string $channel, array $lines)
    {
        return $this->actingAs($this->fm)->post(route('salary-funding.store'), [
            'month' => '2026-11', 'channel' => $channel, 'payment_date' => '2026-11-25', 'lines' => $lines,
        ]);
    }

    /** Pay the way the pages do now: save to the pay list, confirm, approve. */
    private function approve(array $names, array $extra = [])
    {
        $ids = array_map(fn ($n) => $this->s[$n]->id, $names);
        $res = $this->actingAs($this->fm)->post('/salariesDeleteMultiple', $extra + ['action_type' => 'save', 'salary' => $ids]);
        if (session('error')) {
            return $res;
        }
        $run = (int) DB::table('salary_pay_list')->whereIn('salary_id', $ids)->value('payment_run_id');
        $this->actingAs($this->fm)->post(route('pay-list.act', $run), ['act' => 'confirm', 'ids' => $ids]);

        return $this->actingAs($this->fm)->post(route('pay-list.act', $run), ['act' => 'approve', 'ids' => $ids, 'reason' => $extra['override_reason'] ?? null]);
    }

    public function test_funding_pays_out_of_several_accounts_and_opens_the_payment(): void
    {
        $this->actingAs($this->fm)->get(route('salary-funding.create', ['month' => '2026-11', 'channel' => 'bank']))->assertOk()
            ->assertSee('Fund salaries')->assertSee('GH₵ 2,700.00');   // pending Bank salaries

        $this->fund('bank', [
            ['bank_id' => $this->gcb->id, 'method' => 'cheque', 'reference' => '004512', 'amount' => 2000],
            ['bank_id' => $this->eco->id, 'method' => 'cheque', 'reference' => '110233', 'amount' => 1000],
        ])->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, 'GH₵ 3,000.00 paid out for Bank salaries'));

        $run = SalaryFunding::openRun('2026-11-01', 'bank');
        $this->assertSame(['bank', 3000.0, 3000.0], [$run->channel, SalaryFunding::funded($run), SalaryFunding::left($run)]);
        $payments = AccountPayment::orderBy('id')->get();
        $this->assertSame([['salaries', 'issued', '004512', 2000.0], ['salaries', 'issued', '110233', 1000.0]],
            $payments->map(fn ($p) => [$p->category, $p->status, $p->reference, (float) $p->amount])->all());
        $this->assertSame([98000.0, 49000.0], [(float) $this->gcb->fresh()->total, (float) $this->eco->fresh()->total]);
        $this->assertSame(3000.0, (float) Expense::sum('amount'));
        $this->assertSame('Salaries', DB::table('expense_types')->where('id', Expense::first()->expense_type_id)->value('name'));

        // Funding again adds to the open payment.
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'method' => 'transfer', 'reference' => 'TRF9', 'amount' => 500]]);
        $this->assertSame(3500.0, SalaryFunding::left(SalaryFunding::openRun('2026-11-01', 'bank')));
        $this->assertSame(1, DB::table('payment_runs')->count());
    }

    public function test_momo_salaries_are_funded_from_the_company_wallet_only(): void
    {
        $this->fund('momo', [['bank_id' => $this->gcb->id, 'method' => 'momo', 'amount' => 1000]])
            ->assertSessionHasErrors(['lines.0.bank_id' => 'MoMo salaries are paid from the company MoMo wallet. Fund the wallet first (Accounts > Move money), then pay from it here.']);
        $this->fund('momo', [['bank_id' => $this->wallet->id, 'reference' => 'MM1', 'amount' => 1700]])->assertSessionHas('success');
        $run = SalaryFunding::openRun('2026-11-01', 'momo');
        $this->assertSame(['momo', 1700.0], [$run->channel, SalaryFunding::left($run)]);
        $this->assertSame(3300.0, (float) $this->wallet->fresh()->total);
        // The bank channel is still unfunded: one open payment per channel.
        $this->assertNull(SalaryFunding::openRun('2026-11-01', 'bank'));
    }

    public function test_approving_draws_on_the_funds_and_is_blocked_beyond_them(): void
    {
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'method' => 'cheque', 'reference' => '1', 'amount' => 2000]]);

        // Ama + Kofi = 2,700 > 2,000: blocked, nothing approved.
        $this->approve(['ama', 'kofi'])->assertSessionHas('error', fn ($m) => str_contains($m, 'GH₵ 700.00 more than the GH₵ 2,000.00 still free'));
        $this->assertSame('pending', $this->s['ama']->fresh()->payment_status);

        // Ama alone fits.
        $this->approve(['ama'])->assertSessionHas('success');
        $run = SalaryFunding::openRun('2026-11-01', 'bank');
        $this->assertSame([1500.0, 500.0], [SalaryFunding::paid($run), SalaryFunding::left($run)]);

        // MoMo salaries: no funds at all -> blocked; a Finance Manager's reason lets it through, and is kept.
        $this->approve(['yaw'])->assertSessionHas('error', fn ($m) => str_contains($m, 'No funds for MoMo salaries of November 2026'));
        $this->approve(['yaw'], ['override_reason' => 'Guard travelling, paid from petty cash'])->assertSessionHas('success');
        $this->assertSame('approved', $this->s['yaw']->fresh()->payment_status);
        $this->assertSame(2, DB::table('payment_run_overrides')->count());   // once to save, once to approve
        $o = DB::table('payment_run_overrides')->orderBy('id')->first();
        $this->assertSame(['momo', 900.0, 900.0, 'Guard travelling, paid from petty cash'], [$o->channel, (float) $o->amount, (float) $o->over_by, $o->reason]);
    }

    public function test_the_approval_pages_show_the_funds_bar(): void
    {
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'method' => 'cheque', 'reference' => '1', 'amount' => 2000]]);
        $this->actingAs($this->fm)->get('/salariesBankMonth/' . $this->gcb->id . '/2026-11-01')->assertOk()
            ->assertSee('id="fundsBar"', false)->assertSee('Bank salaries · November 2026')->assertSee('Funded <strong>2,000.00</strong>', false)
            ->assertSee('data-net="1500"', false)->assertSee('data-channel="bank"', false)->assertSee('Fill to funds')->assertSee('Save to pay list');
        $this->actingAs($this->fm)->get('/salariesCashMonth/' . $this->field->id . '/2026-11-01')->assertOk()
            ->assertSee('No funds for MoMo salaries this month.')->assertSee('Fund MoMo salaries');
        $this->actingAs($this->fm)->get('/salariesClientMonth/' . $this->client->id . '/2026-11-01')->assertOk()
            ->assertSee('Bank salaries · November 2026')->assertSee('MoMo salaries · November 2026');
        $this->actingAs($this->fm)->get(route('salary-payments.index', ['month' => '2026-11']))->assertOk()
            ->assertSee('Payment 1 · Bank')->assertSee('GCB Main · cheque #1')->assertSee('Fund MoMo salaries');
    }

    public function test_closing_returns_what_is_left_to_the_accounts(): void
    {
        $this->fund('bank', [
            ['bank_id' => $this->gcb->id, 'method' => 'cheque', 'reference' => '1', 'amount' => 1000],
            ['bank_id' => $this->eco->id, 'method' => 'cheque', 'reference' => '2', 'amount' => 1000],
        ]);
        $this->approve(['ama'])->assertSessionHas('success');
        $run = SalaryFunding::openRun('2026-11-01', 'bank');

        $this->actingAs($this->fm)->post(route('salary-payments.close', $run->id))->assertSessionHasErrors('close_choice');   // a choice is needed
        $this->actingAs($this->fm)->post(route('salary-payments.close', $run->id), ['close_choice' => 'return'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'GH₵ 500.00 returned'));

        $run = DB::table('payment_runs')->find($run->id);
        $this->assertSame(['closed', 'return', 500.0], [$run->status, $run->close_choice, (float) $run->returned]);
        $this->assertSame(0.0, SalaryFunding::left($run));
        $this->assertSame([99000.0, 49500.0], [(float) $this->gcb->fresh()->total, (float) $this->eco->fresh()->total]);   // latest line refunded
        $this->assertSame(1500.0, (float) Expense::sum('amount'));   // expenses = what was paid
    }

    public function test_closing_can_carry_the_rest_to_the_next_payment(): void
    {
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'method' => 'cheque', 'reference' => '1', 'amount' => 2000]]);
        $this->approve(['ama']);
        $first = SalaryFunding::openRun('2026-11-01', 'bank');
        $this->actingAs($this->fm)->post(route('salary-payments.close', $first->id), ['close_choice' => 'carry'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'GH₵ 500.00 carried to the next Bank payment'));
        $this->assertNull(SalaryFunding::openRun('2026-11-01', 'bank'));

        // The next funding opens Payment 2, with the 500 carried in.
        $this->fund('bank', [['bank_id' => $this->eco->id, 'method' => 'cheque', 'reference' => '3', 'amount' => 1000]]);
        $second = SalaryFunding::openRun('2026-11-01', 'bank');
        $this->assertSame([2, 1500.0], [(int) $second->number, SalaryFunding::left($second)]);
        $this->assertSame($second->id, (int) DB::table('payment_runs')->find($first->id)->carried_to_run_id);
        $this->approve(['kofi'])->assertSessionHas('success');   // 1,200 fits in 1,500
        $this->assertSame(300.0, SalaryFunding::left($second));
    }
}

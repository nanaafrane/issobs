<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Department;
use App\Models\Field;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Funding salaries. Bank: the money is already in the salary bank, so funding only says which
 * bank and how much (no cheque, no cash), never more than it holds. MoMo: money is sent from
 * bank(s) into the wallet as a transfer. And the people behind the salary payments numbers.
 */
class SalaryFundingTest extends TestCase
{
    use RefreshDatabase;

    private User $fm;
    private Field $tema;
    private Field $tdi;
    private Bank $gcb;
    private Bank $eco;
    private Bank $wallet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        $this->tema = Field::forceCreate(['name' => 'Tema']);
        $this->tdi = Field::forceCreate(['name' => 'Takoradi']);
        $this->fm = User::create(['name' => 'FM', 'email' => Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => $this->tema->id,
            'role_id' => Role::idOf(Role::FINANCE_MANAGER), 'department_id' => Department::idOf(Department::ACCOUNTS)]);
        $bank = fn ($name, $kind, $total) => Bank::forceCreate(['name' => $name, 'branch' => 'x', 'acc_number' => Str::random(6), 'kind' => $kind,
            'total' => $total, 'opening_balance' => $total, 'opening_date' => '2026-11-01', 'is_active' => true]);
        $this->gcb = $bank('GCB', 'bank', 20000);
        $this->eco = $bank('Ecobank', 'bank', 1000);
        $this->wallet = $bank('MoMo Wallet', 'momo', 0);
    }

    private function salary(Field $field, ?Bank $bank, float $net, string $status = 'pending', array $extra = []): int
    {
        $emp = DB::table('employees')->insertGetId(['name' => 'Guard ' . Str::random(4), 'field_id' => $field->id, 'user_id' => $this->fm->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('salaries')->insertGetId($extra + ['salary_month' => '2026-12-01', 'employee_id' => $emp, 'field_id' => $field->id,
            'bank_id' => $bank?->id, 'payment_type' => $bank ? 'Bank' : 'Cash', 'payment_status' => $status, 'net_salary' => $net,
            'gross_salary' => $net, 'basic_salary' => $net, 'shift' => 'Day', 'user_id' => $this->fm->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_bank_funding_uses_the_salary_bank_without_cheque_or_cash(): void
    {
        $this->salary($this->tema, $this->gcb, 1500);
        $this->actingAs($this->fm)->post(route('salary-funding.store'), [
            'month' => '2026-12', 'channel' => 'bank', 'payment_date' => now()->toDateString(),
            'lines' => [['bank_id' => $this->gcb->id, 'amount' => 1500]],
        ])->assertRedirect(route('salary-payments.index', ['month' => '2026-12']));

        $fund = DB::table('payment_run_funds')->first();
        $this->assertSame('bank', $fund->method);
        $this->assertNull($fund->account_transfer_id);
        $this->assertSame(0, DB::table('account_transfers')->count());
        $this->assertEqualsWithDelta(18500, (float) $this->gcb->fresh()->total, 0.001);
        $this->assertSame('bank', DB::table('payment_runs')->value('channel'));
    }

    public function test_bank_funding_beyond_what_the_bank_holds_is_refused(): void
    {
        $this->actingAs($this->fm)->from(route('salary-funding.create'))->post(route('salary-funding.store'), [
            'month' => '2026-12', 'channel' => 'bank', 'payment_date' => now()->toDateString(),
            'lines' => [['bank_id' => $this->eco->id, 'amount' => 5000]],
        ])->assertSessionHasErrors('lines.0.amount');

        $this->assertSame(0, DB::table('payment_runs')->count());
        $this->assertEqualsWithDelta(1000, (float) $this->eco->fresh()->total, 0.001);
    }

    public function test_momo_funding_transfers_from_banks_into_the_wallet(): void
    {
        $this->actingAs($this->fm)->post(route('salary-funding.store'), [
            'month' => '2026-12', 'channel' => 'momo', 'payment_date' => now()->toDateString(), 'wallet_id' => $this->wallet->id,
            'lines' => [['bank_id' => $this->gcb->id, 'amount' => 3000, 'reference' => 'TRF-1'], ['bank_id' => $this->eco->id, 'amount' => 500]],
        ])->assertRedirect();

        $transfers = DB::table('account_transfers')->orderBy('id')->get();
        $this->assertCount(2, $transfers);
        $this->assertSame([$this->wallet->id, $this->wallet->id], $transfers->pluck('to_bank_id')->map(fn ($v) => (int) $v)->all());
        $funds = DB::table('payment_run_funds')->orderBy('id')->get();
        $this->assertSame([$this->gcb->id, $this->eco->id], $funds->pluck('source_bank_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame((int) $transfers[0]->id, (int) $funds[0]->account_transfer_id);
        $this->assertEqualsWithDelta(17000, (float) $this->gcb->fresh()->total, 0.001);
        $this->assertEqualsWithDelta(500, (float) $this->eco->fresh()->total, 0.001);
        // The wallet received 3,500 and paid it out for the salaries.
        $this->assertEqualsWithDelta(0, (float) $this->wallet->fresh()->total, 0.001);
        $this->assertEqualsWithDelta(3500, \App\Support\SalaryFunding::left(DB::table('payment_runs')->first()), 0.001);
    }

    public function test_momo_funding_cannot_send_from_a_bank_into_itself_or_skip_the_wallet(): void
    {
        $this->actingAs($this->fm)->post(route('salary-funding.store'), [
            'month' => '2026-12', 'channel' => 'momo', 'payment_date' => now()->toDateString(), 'wallet_id' => $this->gcb->id,
            'lines' => [['bank_id' => $this->eco->id, 'amount' => 100]],
        ])->assertSessionHasErrors('wallet_id');
        $this->assertSame(0, DB::table('account_transfers')->count());
    }

    public function test_people_lists_main_and_hold_with_bank_and_momo_totals_for_one_office(): void
    {
        $this->salary($this->tema, $this->gcb, 1500);
        $this->salary($this->tema, $this->eco, 1200, 'hold');
        $this->salary($this->tema, null, 900);
        $this->salary($this->tdi, $this->gcb, 2000);   // another office: not in the Tema list

        $d = $this->actingAs($this->fm)->getJson(route('salary-payments.people', ['month' => '2026-12', 'field' => $this->tema->id]))->assertOk()->json();
        $this->assertSame(3, $d['count']);
        $this->assertSame(2, $d['rows']['main']['staff']);
        $this->assertEqualsWithDelta(2400, $d['rows']['main']['net'], 0.001);
        $this->assertSame(1, $d['rows']['hold']['staff']);
        $banks = collect($d['channels']['banks'])->keyBy('name');
        $this->assertEqualsWithDelta(1500, $banks['GCB']['net'], 0.001);   // only Tema's GCB staff
        $this->assertEqualsWithDelta(1200, $banks['Ecobank']['hold'], 0.001);
        $this->assertEqualsWithDelta(900, $d['channels']['momo']['net'], 0.001);
        $this->assertArrayHasKey('shift', $d['people'][0]);
        $this->assertArrayHasKey('client', $d['people'][0]);

        $hold = $this->getJson(route('salary-payments.people', ['month' => '2026-12', 'row' => 'hold']))->json();
        $this->assertSame(1, $hold['count']);
    }

    public function test_salary_payments_page_shows_hold_card_and_offices(): void
    {
        $this->salary($this->tema, $this->gcb, 1500);
        $this->salary($this->tema, $this->gcb, 1100, 'hold');
        DB::table('salary_top_ups')->insert(['salary_id' => DB::table('salaries')->min('id'), 'salary_month' => '2026-12-01', 'field_id' => $this->tema->id,
            'user_id' => $this->fm->id, 'top_up_amount' => 250, 'status' => 'saved', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->fm)->get(route('salary-payments.index', ['month' => '2026-12']))->assertOk()
            ->assertSee('Total salaries')->assertSee('Salaries on hold')->assertSee('1,100.00')
            ->assertSee('By field office')->assertSee('2,850.00');   // 1,500 + 1,100 + 250 top-up
    }
}

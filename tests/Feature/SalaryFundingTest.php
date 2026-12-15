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
 * Funding salaries reserves money; approving salaries pays it out.
 * Bank: reserved in the salary bank (no cheque, no cash, nothing moves), never more than is
 * free. MoMo: money is moved bank(s) -> wallet as a transfer and reserved there. Approving on
 * the pay list takes the money out, unapproving puts it back, closing releases what is left.
 * And the people behind the salary payments numbers.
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

    private function fund(string $channel, array $lines, array $extra = [])
    {
        return $this->actingAs($this->fm)->post(route('salary-funding.store'), $extra + [
            'month' => '2026-12', 'channel' => $channel, 'payment_date' => now()->toDateString(), 'lines' => $lines,
        ]);
    }

    /** Save, confirm and approve salaries on the pay list, as the screens do. */
    private function approve(array $ids): array
    {
        $this->actingAs($this->fm);
        $saved = \App\Support\PayList::save($ids);
        $run = DB::table('payment_runs')->find(array_key_first($saved['runs']) ?: DB::table('payment_runs')->where('status', 'open')->value('id'));
        \App\Support\PayList::confirm($run, $ids);

        return \App\Support\PayList::approve($run, $ids);
    }

    private function balance(Bank $b): float
    {
        return round((float) $b->fresh()->total, 2);
    }

    public function test_bank_funding_reserves_in_the_salary_bank_and_approving_pays_it_out(): void
    {
        $a = $this->salary($this->tema, $this->gcb, 1500);
        $b = $this->salary($this->tema, $this->gcb, 1200);
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'amount' => 3000]])->assertRedirect(route('salary-payments.index', ['month' => '2026-12']));

        // Reserved, not taken: no cheque, no transfer, the balance is untouched.
        $fund = DB::table('payment_run_funds')->first();
        $this->assertTrue((bool) $fund->reserve);
        $this->assertSame('bank', $fund->method);
        $this->assertSame(0, DB::table('account_transfers')->count());
        $this->assertSame(0, DB::table('account_payments')->count());
        $this->assertSame(20000.0, $this->balance($this->gcb));
        $this->assertSame(17000.0, \App\Support\SalaryFunding::free($this->gcb->fresh()));

        // Approving two salaries takes exactly 2,700 out of GCB, in one payment.
        $r = $this->approve([$a, $b]);
        $this->assertSame(2, $r['approved']);
        $this->assertSame(17300.0, $this->balance($this->gcb));
        $this->assertSame(1, DB::table('account_payments')->count());
        $this->assertEqualsWithDelta(2700, (float) DB::table('account_payments')->value('amount'), 0.001);
        $this->assertSame('salaries', DB::table('account_payments')->value('category'));
        $this->assertSame(0, DB::table('salary_payments')->whereNull('account_payment_id')->count());
        $this->assertEqualsWithDelta(2700, (float) DB::table('payment_run_funds')->value('used'), 0.001);
        $this->assertEqualsWithDelta(300, \App\Support\SalaryFunding::left(DB::table('payment_runs')->first()), 0.001);
    }

    public function test_unapproving_puts_the_money_back_on_the_bank(): void
    {
        $a = $this->salary($this->tema, $this->gcb, 1500);
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'amount' => 1500]]);
        $this->approve([$a]);
        $this->assertSame(18500.0, $this->balance($this->gcb));

        $this->assertNull(\App\Support\PaymentRuns::removeSalaryPayment($a));
        $this->assertSame(20000.0, $this->balance($this->gcb));
        $this->assertEqualsWithDelta(0, (float) DB::table('payment_run_funds')->value('used'), 0.001);
        $this->assertEqualsWithDelta(0, (float) DB::table('expenses')->value('amount'), 0.001);
    }

    public function test_closing_releases_what_is_left_and_checks_the_bank_statement(): void
    {
        $a = $this->salary($this->tema, $this->gcb, 1500);
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'amount' => 4000]]);
        $this->approve([$a]);
        $run = DB::table('payment_runs')->first();

        // A difference with the bank statement is flagged, never a stop.
        $this->post(route('salary-payments.close', $run->id), ['bank_reported' => 1490])->assertSessionHasNoErrors()
            ->assertSessionHas('warning', fn ($w) => str_contains($w, 'difference GH₵ -10.00'));
        $run = DB::table('payment_runs')->first();
        $this->assertSame('closed', $run->status);
        $this->assertSame('release', $run->close_choice);
        $this->assertEqualsWithDelta(2500, (float) $run->returned, 0.001);
        $this->assertEqualsWithDelta(1490, (float) $run->bank_reported, 0.001);
        // Released money never left: GCB only paid the 1,500 salary, and none of it is reserved now.
        $this->assertSame(18500.0, $this->balance($this->gcb));
        $this->assertSame(18500.0, \App\Support\SalaryFunding::free($this->gcb->fresh()));
    }

    public function test_funding_beyond_what_the_system_shows_goes_ahead_with_a_warning(): void
    {
        // Ecobank shows 1,000 in the system; the real balance may simply not be recorded yet.
        $this->fund('bank', [['bank_id' => $this->eco->id, 'amount' => 5000]])->assertSessionHasNoErrors()
            ->assertSessionHas('warning', fn ($w) => str_contains($w, 'Ecobank') && str_contains($w, 'up to date'));
        $this->assertSame(1, DB::table('payment_runs')->count());
        $this->assertSame(-4000.0, \App\Support\SalaryFunding::free($this->eco->fresh()));

        $alerts = collect(\App\Support\SalaryFunding::balanceAlerts())->keyBy('bank');
        $this->assertEqualsWithDelta(4000, $alerts['Ecobank']['short'], 0.001);
        // The reminder is on Fund salaries, not on the salary payments page.
        $this->actingAs($this->fm)->get(route('salary-funding.create', ['month' => '2026-12', 'channel' => 'bank']))->assertSee('Update these balances before the next salary payment');
        $this->get(route('salary-payments.index', ['month' => '2026-12']))->assertDontSee('Update these balances before the next salary payment')
            ->assertDontSee('What each payment paid, per office');
    }

    public function test_approving_goes_ahead_when_the_wallet_shows_too_little(): void
    {
        $m = $this->salary($this->tema, null, 900);
        // 900 reserved though the wallet shows 0 in the system: allowed, flagged.
        $this->fund('momo', [['bank_id' => $this->wallet->id, 'amount' => 900]], ['wallet_id' => $this->wallet->id])->assertSessionHasNoErrors();

        $r = $this->approve([$m]);
        $this->assertSame(1, $r['approved']);
        $this->assertSame(-900.0, $this->balance($this->wallet));
        $this->assertSame(0, DB::table('salary_payments')->whereNull('account_payment_id')->count());
        $this->assertStringContainsString('MoMo Wallet', (string) session('warning'));
        $this->assertNotEmpty(\App\Support\SalaryFunding::balanceAlerts());

        // Recording the money that really came in clears the alert.
        app(\App\Services\Banking\AccountBook::class)->transfer(['to_bank_id' => $this->wallet->id, 'transfer_date' => now()->toDateString(),
            'lines' => [['from_bank_id' => $this->gcb->id, 'method' => 'transfer', 'amount' => 900]]]);
        $this->assertSame([], \App\Support\SalaryFunding::balanceAlerts());
    }

    public function test_momo_funding_moves_money_into_the_wallet_and_approving_pays_from_it(): void
    {
        $m = $this->salary($this->tema, null, 900);
        $this->fund('momo', [['bank_id' => $this->gcb->id, 'amount' => 3000, 'reference' => 'TRF-1'], ['bank_id' => $this->eco->id, 'amount' => 500]],
            ['wallet_id' => $this->wallet->id])->assertRedirect();

        $transfers = DB::table('account_transfers')->orderBy('id')->get();
        $this->assertCount(2, $transfers);
        $this->assertSame([$this->wallet->id, $this->wallet->id], $transfers->pluck('to_bank_id')->map(fn ($v) => (int) $v)->all());
        $funds = DB::table('payment_run_funds')->orderBy('id')->get();
        $this->assertSame([$this->gcb->id, $this->eco->id], $funds->pluck('source_bank_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([$this->wallet->id, $this->wallet->id], $funds->pluck('bank_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame((int) $transfers[0]->id, (int) $funds[0]->account_transfer_id);
        $this->assertSame(17000.0, $this->balance($this->gcb));
        $this->assertSame(500.0, $this->balance($this->eco));
        // In the wallet, all of it reserved.
        $this->assertSame(3500.0, $this->balance($this->wallet));
        $this->assertSame(0.0, \App\Support\SalaryFunding::free($this->wallet->fresh()));

        $this->approve([$m]);
        $this->assertSame(2600.0, $this->balance($this->wallet));
        $this->assertEqualsWithDelta(2600, \App\Support\SalaryFunding::left(DB::table('payment_runs')->first()), 0.001);
    }

    public function test_paying_a_difference_takes_it_from_the_reserved_bank(): void
    {
        $a = $this->salary($this->tema, $this->gcb, 1500);
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'amount' => 2000]]);
        $this->approve([$a]);
        DB::table('salaries')->where('id', $a)->update(['net_salary' => 1650]);   // net went up after payment

        $r = \App\Support\PaymentRuns::payDifferences('2026-12-01');
        $this->assertSame(1, $r['count']);
        $this->assertSame(18350.0, $this->balance($this->gcb));
        $this->assertSame(2, DB::table('account_payments')->count());
    }

    public function test_salaries_approved_before_funding_are_paid_out_when_funded(): void
    {
        $a = $this->salary($this->tema, $this->gcb, 1500);
        $this->actingAs($this->fm);
        // Approved with no funds (a Finance Manager's override): recorded, nothing to pay from yet.
        \App\Support\PaymentRuns::recordSalary(\App\Models\Salary::find($a));
        $this->assertSame(20000.0, $this->balance($this->gcb));

        $this->fund('bank', [['bank_id' => $this->gcb->id, 'amount' => 2000]]);
        $this->assertSame(18500.0, $this->balance($this->gcb));
        $this->assertEqualsWithDelta(500, \App\Support\SalaryFunding::left(DB::table('payment_runs')->first()), 0.001);
    }

    public function test_one_payment_can_pay_bank_and_momo(): void
    {
        $bankGuard = $this->salary($this->tema, $this->gcb, 1500);
        $momoGuard = $this->salary($this->tema, null, 900);
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'amount' => 1500]]);
        $p1 = DB::table('payment_runs')->first();

        // MoMo joins the open Bank payment instead of starting its own.
        $this->fund('momo', [['bank_id' => $this->gcb->id, 'amount' => 900]], ['wallet_id' => $this->wallet->id, 'join_run_id' => $p1->id])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('payment_runs')->count());
        $run = DB::table('payment_runs')->first();
        $this->assertNull($run->channel);
        $this->assertSame(['bank', 'momo'], \App\Support\SalaryFunding::channelsOf($run));
        $this->assertStringContainsString('Bank + MoMo', \App\Support\PaymentRuns::label($run));
        $this->assertEqualsWithDelta(1500, \App\Support\SalaryFunding::left($run, 'bank'), 0.001);
        $this->assertEqualsWithDelta(900, \App\Support\SalaryFunding::left($run, 'momo'), 0.001);

        // Both kinds approved together: each paid from its own kind of account.
        $r = $this->approve([$bankGuard, $momoGuard]);
        $this->assertSame(2, $r['approved']);
        $this->assertSame(17600.0, $this->balance($this->gcb));     // 20,000 - 900 to the wallet - 1,500 salary
        $this->assertSame(0.0, $this->balance($this->wallet));      // 900 in, 900 out
        $this->assertEqualsWithDelta(0, \App\Support\SalaryFunding::left($run, 'bank'), 0.001);
        $this->assertEqualsWithDelta(0, \App\Support\SalaryFunding::left($run, 'momo'), 0.001);

        // Funding more of either goes into the same payment.
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'amount' => 100]]);
        $this->assertSame(1, DB::table('payment_runs')->count());
    }

    public function test_momo_can_still_be_a_separate_payment(): void
    {
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'amount' => 1500]]);
        $this->fund('momo', [['bank_id' => $this->gcb->id, 'amount' => 900]], ['wallet_id' => $this->wallet->id]);
        $runs = DB::table('payment_runs')->orderBy('number')->get();
        $this->assertSame(['bank', 'momo'], $runs->pluck('channel')->all());
        $this->assertSame(['open', 'open'], $runs->pluck('status')->all());
    }

    public function test_bank_salaries_are_paid_from_the_staffs_own_bank_when_it_is_funded(): void
    {
        $ecoGuard = $this->salary($this->tema, $this->eco, 800);
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'amount' => 2000], ['bank_id' => $this->eco->id, 'amount' => 900]]);
        $this->approve([$ecoGuard]);
        $this->assertSame(200.0, $this->balance($this->eco));
        $this->assertSame(20000.0, $this->balance($this->gcb));
    }

    public function test_a_payment_funded_the_old_way_still_closes_the_old_way(): void
    {
        // Funded before reserving: the money already left at funding (reserve = false).
        $run = \App\Support\PaymentRuns::start('2026-12-01', null, null, null, null, false, 'bank');
        DB::table('payment_run_funds')->insert(['payment_run_id' => $run->id, 'kind' => 'fund', 'reserve' => false, 'bank_id' => $this->gcb->id,
            'method' => 'transfer', 'amount' => 1000, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertFalse(\App\Support\SalaryFunding::isReserve($run));
        $this->actingAs($this->fm)->post(route('salary-payments.close', $run->id), ['close_choice' => 'carry'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(1000, (float) DB::table('payment_runs')->value('carried_out'), 0.001);
        $this->assertSame(20000.0, $this->balance($this->gcb));
    }

    public function test_momo_can_use_money_already_in_the_wallet_with_no_bank(): void
    {
        $this->wallet->forceFill(['total' => 2500])->save();
        // As the form sends it: the wallet amount, and an untouched blank bank row.
        $this->fund('momo', [['bank_id' => '', 'amount' => '', 'reference' => '']], ['wallet_id' => $this->wallet->id, 'wallet_amount' => 2000])
            ->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, 'already in it') && ! str_contains($m, 'moved in'));

        $this->assertSame(0, DB::table('account_transfers')->count());
        $fund = DB::table('payment_run_funds')->first();
        $this->assertSame($this->wallet->id, (int) $fund->bank_id);
        $this->assertEqualsWithDelta(2000, (float) $fund->amount, 0.001);
        $this->assertSame(2500.0, $this->balance($this->wallet));
        $this->assertSame(500.0, \App\Support\SalaryFunding::free($this->wallet->fresh()));
    }

    public function test_momo_can_use_the_wallet_and_top_it_up_from_a_bank_together(): void
    {
        $this->wallet->forceFill(['total' => 800])->save();
        $this->fund('momo', [['bank_id' => $this->gcb->id, 'amount' => 1200]], ['wallet_id' => $this->wallet->id, 'wallet_amount' => 800])
            ->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, '800.00 already in it') && str_contains($m, '1,200.00 moved in'));

        $this->assertSame(1, DB::table('account_transfers')->count());
        $this->assertSame(2000.0, $this->balance($this->wallet));
        $this->assertSame(18800.0, $this->balance($this->gcb));
        $this->assertEqualsWithDelta(2000, \App\Support\SalaryFunding::left(DB::table('payment_runs')->first(), 'momo'), 0.001);
    }

    public function test_momo_with_no_wallet_amount_and_no_bank_says_what_to_enter(): void
    {
        $this->fund('momo', [['bank_id' => '', 'amount' => '']], ['wallet_id' => $this->wallet->id])
            ->assertSessionHasErrors(['lines' => 'Enter how much to use from the money already in the wallet, or add a bank to move money from (or both).']);
        $this->assertSame(0, DB::table('payment_runs')->count());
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
        $this->assertSame(3, $d['totals']['staff']);
        $this->assertSame(2, $d['totals']['rows']['main']['staff']);
        $this->assertEqualsWithDelta(2400, $d['totals']['rows']['main']['base'], 0.001);
        $this->assertSame(1, $d['totals']['rows']['hold']['staff']);
        $banks = collect($d['by_channel'])->keyBy('name');
        $this->assertEqualsWithDelta(1500, $banks['GCB']['base'], 0.001);   // only Tema's GCB staff
        $this->assertEqualsWithDelta(1200, $banks['Ecobank']['rows']['hold']['base'], 0.001);
        $this->assertEqualsWithDelta(900, $banks['MoMo']['base'], 0.001);
        // Every group has the same figures: staff, base, paid (staff · amount), left (staff · amount).
        $this->assertSame(['staff', 'base', 'paid_staff', 'paid', 'left_staff', 'left'], array_slice(array_keys($banks['GCB']), 4, 6));
        $this->assertSame(3, $d['totals']['left_staff']);
        $this->assertArrayHasKey('shift', $d['people'][0]);
        $this->assertArrayHasKey('client', $d['people'][0]);

        $hold = $this->getJson(route('salary-payments.people', ['month' => '2026-12', 'row' => 'hold']))->json();
        $this->assertSame(1, $hold['totals']['staff']);
    }

    public function test_one_office_shows_each_bank_across_all_offices_too(): void
    {
        $this->salary($this->tema, $this->gcb, 1500);
        $this->salary($this->tdi, $this->gcb, 2000);
        $this->salary($this->tdi, $this->gcb, 1000);

        $d = $this->actingAs($this->fm)->getJson(route('salary-payments.people', ['month' => '2026-12', 'field' => $this->tema->id, 'row' => 'main']))->json();
        $gcbKey = 'b' . $this->gcb->id;
        $this->assertEqualsWithDelta(1500, $d['by_channel'][0]['base'], 0.001);
        $this->assertSame(1, $d['by_channel'][0]['staff']);
        $this->assertEqualsWithDelta(4500, $d['by_channel_all'][$gcbKey]['base'], 0.001);
        $this->assertSame(3, $d['by_channel_all'][$gcbKey]['staff']);
        // Every office at once: no comparison needed.
        $this->assertNull($this->getJson(route('salary-payments.people', ['month' => '2026-12']))->json('by_channel_all'));
    }

    public function test_each_payment_carries_on_from_what_the_ones_before_left_outstanding(): void
    {
        $a = $this->salary($this->tema, $this->gcb, 1500);
        $b = $this->salary($this->tema, $this->gcb, 1200);
        $c = $this->salary($this->tdi, $this->gcb, 1000);
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'amount' => 1500]]);
        $this->approve([$a]);                                        // Payment 1 pays A
        $p1 = DB::table('payment_runs')->first();
        $this->post(route('salary-payments.close', $p1->id))->assertSessionHasNoErrors();
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'amount' => 1200]]);
        $this->approve([$b]);                                        // Payment 2 pays B
        $p2 = DB::table('payment_runs')->where('number', 2)->first();

        $one = $this->getJson(route('salary-payments.people', ['month' => '2026-12', 'run' => $p1->id]))->json();
        $this->assertSame(['base' => 'Brought forward', 'paid' => 'Paid in this payment', 'left' => 'Outstanding after'], $one['labels']);
        $this->assertEqualsWithDelta(3700, $one['totals']['base'], 0.001);
        $this->assertEqualsWithDelta(1500, $one['totals']['paid'], 0.001);
        $this->assertEqualsWithDelta(2200, $one['totals']['left'], 0.001);
        $this->assertSame(1, $one['totals']['paid_staff']);
        $this->assertSame(2, $one['totals']['left_staff']);

        // Payment 2 starts from Payment 1's outstanding: A is no longer in it.
        $two = $this->getJson(route('salary-payments.people', ['month' => '2026-12', 'run' => $p2->id]))->json();
        $this->assertEqualsWithDelta(2200, $two['totals']['base'], 0.001);
        $this->assertEqualsWithDelta(1200, $two['totals']['paid'], 0.001);
        $this->assertEqualsWithDelta(1000, $two['totals']['left'], 0.001);
        $this->assertSame(2, $two['totals']['staff']);
        // By field office: paid and outstanding staff per office.
        $offices = collect($two['by_office'])->keyBy('name');
        $this->assertSame([1, 0], [$offices['Tema']['paid_staff'], $offices['Tema']['left_staff']]);
        $this->assertSame([0, 1], [$offices['Takoradi']['paid_staff'], $offices['Takoradi']['left_staff']]);
        $this->assertNotContains($a, collect($two['people'])->pluck('id')->all());
        $this->assertEqualsWithDelta(1200, $two['by_channel'][0]['paid'], 0.001);

        // One office of Payment 2: Takoradi's C still owed; GCB across all offices alongside.
        $tdi = $this->getJson(route('salary-payments.people', ['month' => '2026-12', 'run' => $p2->id, 'field' => $this->tdi->id, 'row' => 'main']))->json();
        $this->assertEqualsWithDelta(1000, $tdi['totals']['left'], 0.001);
        $this->assertEqualsWithDelta(1200, $tdi['by_channel_all']['b' . $this->gcb->id]['paid'], 0.001);
    }

    public function test_report_has_bank_rows_by_bank_and_momo_rows_by_office_with_their_own_totals(): void
    {
        $a = $this->salary($this->tema, $this->gcb, 1500);
        $this->salary($this->tdi, $this->gcb, 1000);
        $this->salary($this->tema, $this->eco, 700, 'hold');
        $m = $this->salary($this->tema, null, 900);
        $this->salary($this->tdi, null, 600);
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'amount' => 1500]]);
        $this->fund('momo', [['bank_id' => $this->gcb->id, 'amount' => 900]], ['wallet_id' => $this->wallet->id, 'join_run_id' => DB::table('payment_runs')->value('id')]);
        $this->approve([$a, $m]);
        $run = (string) DB::table('payment_runs')->value('id');

        $r = \App\Support\PaymentRuns::report('2026-12-01');
        $rows = collect($r['rows']);
        // Bank: one row per bank (both offices' GCB staff together); MoMo: one row per office.
        $gcb = $rows->where('channel', 'bank')->where('bank_id', $this->gcb->id)->where('row', 'main')->first();
        $this->assertSame(2, $gcb['staff']);
        $this->assertEqualsWithDelta(2500, $gcb['owed'], 0.001);
        $this->assertEqualsWithDelta(1000, $gcb['balance'][$run], 0.001);
        $this->assertSame(1, $rows->where('channel', 'bank')->where('bank_id', $this->eco->id)->where('row', 'hold')->count());
        $this->assertSame(['Takoradi', 'Tema'], $rows->where('channel', 'momo')->pluck('office')->values()->all());
        $this->assertSame('bank', $rows->first()['channel']);   // Bank section first

        $bank = $r['totals']['channels']['bank'];
        $momo = $r['totals']['channels']['momo'];
        $this->assertEqualsWithDelta(3200, $bank['owed'], 0.001);
        $this->assertEqualsWithDelta(1500, $bank['paid'][$run], 0.001);
        $this->assertEqualsWithDelta(1700, $bank['balance'][$run], 0.001);
        $this->assertEqualsWithDelta(1500, $momo['owed'], 0.001);
        $this->assertEqualsWithDelta(600, $momo['balance'][$run], 0.001);
        $this->assertEqualsWithDelta(4700, $r['totals']['owed'], 0.001);
        $this->assertEqualsWithDelta(2300, $r['totals']['balance'][$run], 0.001);

        // A bank's list: only its staff, with the offices they are in.
        $d = $this->getJson(route('salary-payments.people', ['month' => '2026-12', 'channel' => 'bank', 'bank' => $this->gcb->id, 'row' => 'main', 'run' => $run]))->json();
        $this->assertSame(2, $d['totals']['staff']);
        $this->assertEqualsWithDelta(1000, $d['totals']['left'], 0.001);
        $this->assertEqualsWithDelta(['Takoradi' => 1000, 'Tema' => 1500], collect($d['by_office'])->pluck('base', 'name')->sortKeys()->all(), 0.001);
        $this->assertSame(['Takoradi' => 0, 'Tema' => 1], collect($d['by_office'])->pluck('paid_staff', 'name')->sortKeys()->all());
        // An office's MoMo list: only its MoMo staff.
        $t = $this->getJson(route('salary-payments.people', ['month' => '2026-12', 'channel' => 'momo', 'field' => $this->tdi->id]))->json();
        $this->assertSame(1, $t['totals']['staff']);
        $this->assertEqualsWithDelta(600, $t['totals']['base'], 0.001);
        // MoMo lists have the same field-office breakdown as bank lists.
        $this->assertSame([['name' => 'Takoradi', 'staff' => 1, 'paid_staff' => 0, 'left_staff' => 1]],
            collect($t['by_office'])->map(fn ($o) => array_intersect_key($o, array_flip(['name', 'staff', 'paid_staff', 'left_staff'])))->values()->all());

        $this->get(route('salary-payments.index', ['month' => '2026-12']))->assertOk()
            ->assertSee('Bank salaries')->assertSee('MoMo salaries')->assertSee('Total Bank')->assertSee('Total MoMo');
    }

    public function test_payment_card_shows_money_released_and_the_fundings_that_make_it_up(): void
    {
        $this->wallet->forceFill(['total' => 600])->save();
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'amount' => 3000, 'reference' => 'GCB-SAL-1']]);
        $run = DB::table('payment_runs')->first();
        $this->fund('momo', [['bank_id' => $this->eco->id, 'amount' => 400]], ['wallet_id' => $this->wallet->id, 'wallet_amount' => 600, 'join_run_id' => $run->id]);

        $c = \App\Support\SalaryFunding::card(DB::table('payment_runs')->first());
        $this->assertEqualsWithDelta(4000, $c['released'], 0.001);
        $this->assertEqualsWithDelta(3000, $c['channels']['bank']['released'], 0.001);
        $this->assertEqualsWithDelta(1000, $c['channels']['momo']['released'], 0.001);
        $this->assertSame(['already in the wallet', 'moved into the wallet'], $c['channels']['momo']['sources']->pluck('how')->all());
        $this->assertSame('Ecobank → MoMo Wallet', $c['channels']['momo']['sources'][1]->name);
        $this->assertNotNull($c['channels']['momo']['sources'][1]->transfer_id);

        $this->get(route('salary-payments.index', ['month' => '2026-12']))->assertOk()
            ->assertSee('Money released')->assertSee('4,000.00')->assertSee('reserved in the bank')
            ->assertSee('already in the wallet')->assertSee('Ecobank → MoMo Wallet')->assertSee('#GCB-SAL-1');
    }

    public function test_only_the_open_payment_starts_expanded_and_report_tables_start_folded(): void
    {
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'amount' => 100]]);
        $this->post(route('salary-payments.close', DB::table('payment_runs')->value('id')));
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'amount' => 200]]);
        $open = DB::table('payment_runs')->where('status', 'open')->first();

        $html = $this->get(route('salary-payments.index', ['month' => '2026-12']))->assertOk()->getContent();
        $this->assertStringContainsString('id="pcBody' . $open->id . '" data-bs-parent="#pcList"', $html);
        $this->assertSame(1, substr_count($html, 'class="collapse show" id="pcBody'));
        $this->assertStringContainsString('class="collapse show" id="pcBody' . $open->id . '"', $html);
        $this->assertStringNotContainsString('foldOutstanding', $html);
        foreach (['foldReport', 'foldChanged'] as $fold) {
            $this->assertStringContainsString('class="collapse sp-fold" id="' . $fold . '"', $html);
        }
    }

    public function test_salary_payments_links_to_the_salaries_page_of_the_same_month(): void
    {
        $this->actingAs($this->fm)->get(route('salary-payments.index', ['month' => '2026-12']))->assertOk()
            ->assertSee('id="salaryMonthNav"', false)
            ->assertSee(route('salaries.salariesMonth', ['month' => '2026-12']), false)
            ->assertSee('Salaries · December 2026');
    }

    public function test_report_counts_staff_paid_and_staff_in_the_balance_for_each_payment(): void
    {
        $a = $this->salary($this->tema, $this->gcb, 1500);
        $b = $this->salary($this->tdi, $this->gcb, 1000);
        $m = $this->salary($this->tema, null, 900);
        $this->salary($this->tdi, null, 600);
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'amount' => 1500]]);
        $this->fund('momo', [['bank_id' => $this->gcb->id, 'amount' => 900]], ['wallet_id' => $this->wallet->id, 'join_run_id' => DB::table('payment_runs')->value('id')]);
        $this->approve([$a, $m]);
        $p1 = (string) DB::table('payment_runs')->value('id');
        $this->post(route('salary-payments.close', $p1));
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'amount' => 1000]]);
        $this->approve([$b]);
        $p2 = (string) DB::table('payment_runs')->where('number', 2)->value('id');

        $t = \App\Support\PaymentRuns::report('2026-12-01')['totals'];
        // Payment 1 paid 2 people, 2 left; Payment 2 paid 1 more, 1 left (the Takoradi MoMo guard).
        $this->assertSame([2, 2], [$t['paid_staff'][$p1], $t['balance_staff'][$p1]]);
        $this->assertSame([1, 1], [$t['paid_staff'][$p2], $t['balance_staff'][$p2]]);
        $this->assertSame([1, 1, 0], [$t['channels']['bank']['paid_staff'][$p1], $t['channels']['bank']['balance_staff'][$p1], $t['channels']['bank']['balance_staff'][$p2]]);
        $this->assertSame([1, 1, 1], [$t['channels']['momo']['paid_staff'][$p1], $t['channels']['momo']['balance_staff'][$p1], $t['channels']['momo']['balance_staff'][$p2]]);

        // Summary-card lists: banks hold Bank staff only; MoMo staff by field office.
        $d = $this->getJson(route('salary-payments.people', ['month' => '2026-12']))->json();
        $this->assertSame(['GCB'], array_column($d['by_bank'], 'name'));
        $this->assertSame(2, $d['by_bank'][0]['staff']);
        $this->assertSame(['Takoradi' => 1, 'Tema' => 1], collect($d['by_office_momo'])->pluck('staff', 'name')->sortKeys()->all());
        $this->assertSame(['Takoradi' => 1, 'Tema' => 0], collect($d['by_office_momo'])->pluck('left_staff', 'name')->sortKeys()->all());

        $this->get(route('salary-payments.index', ['month' => '2026-12']))->assertOk()->assertSee('title="Staff that make up the balance"', false);
    }

    public function test_salary_payments_page_shows_hold_card_without_office_section(): void
    {
        $this->salary($this->tema, $this->gcb, 1500);
        $this->salary($this->tema, $this->gcb, 1100, 'hold');
        DB::table('salary_top_ups')->insert(['salary_id' => DB::table('salaries')->min('id'), 'salary_month' => '2026-12-01', 'field_id' => $this->tema->id,
            'user_id' => $this->fm->id, 'top_up_amount' => 250, 'status' => 'saved', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->fm)->get(route('salary-payments.index', ['month' => '2026-12']))->assertOk()
            ->assertSee('Total salaries')->assertSee('Salaries on hold')->assertSee('1,100.00')
            ->assertSee('2,850.00')   // 1,500 + 1,100 + 250 top-up
            ->assertDontSee('id="spOffices"', false);
    }

    /** Payment closed with Bank + MoMo guards listed (one Bank guard already confirmed). */
    private function closedWithList(array $bank, array $momo): object
    {
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'amount' => 5000]]);
        $first = DB::table('payment_runs')->first();
        $this->fund('momo', [['bank_id' => $this->gcb->id, 'amount' => 2000]], ['wallet_id' => $this->wallet->id, 'join_run_id' => $first->id]);
        $this->assertSame([], \App\Support\PayList::save(array_merge($bank, $momo))['problems']);
        \App\Support\PayList::confirm($first, [$bank[0]]);
        $this->post(route('salary-payments.close', $first->id))->assertSessionHas('success', fn ($m) => str_contains($m, 'still on its pay list'));

        return DB::table('payment_runs')->find($first->id);
    }

    public function test_guards_left_on_a_closed_payment_move_to_the_next_one(): void
    {
        $bank = [$this->salary($this->tema, $this->gcb, 1500), $this->salary($this->tema, $this->gcb, 1200)];
        $momo = [$this->salary($this->tema, null, 900)];
        $ids = array_merge($bank, $momo);
        $old = $this->closedWithList($bank, $momo);

        // Nowhere to go yet: nothing changes, and the page says to fund first.
        $this->get(route('pay-list.show', $old->id))->assertOk()->assertSee('fund it first')->assertSee('id="plMove"', false);
        $this->post(route('pay-list.act', $old->id), ['act' => 'move', 'ids' => $ids])->assertSessionHas('error');
        $this->assertSame(3, DB::table('salary_pay_list')->where('payment_run_id', $old->id)->count());

        // Only Bank funded: Bank guards move, the MoMo guard stays and is reported.
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'amount' => 3000]]);
        $new = DB::table('payment_runs')->where('status', 'open')->first();
        $gcb = $this->balance($this->gcb);
        $this->post(route('pay-list.act', $old->id), ['act' => 'move', 'ids' => $ids])
            ->assertSessionHas('success')->assertSessionHas('error', fn ($m) => str_contains($m, '1 MoMo not moved'));
        $this->assertSame(2, DB::table('salary_pay_list')->where('payment_run_id', $new->id)->where('status', 'saved')->whereNull('confirmed_by')->count());
        $this->assertSame($momo, DB::table('salary_pay_list')->where('payment_run_id', $old->id)->pluck('salary_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame($gcb, $this->balance($this->gcb));
        $this->assertSame(300.0, \App\Support\PayList::free($new, 'bank'));

        // MoMo funded into the same payment: he follows, and the user lands on the new list.
        $this->fund('momo', [['bank_id' => $this->gcb->id, 'amount' => 1000]], ['wallet_id' => $this->wallet->id, 'join_run_id' => $new->id]);
        $this->post(route('pay-list.act', $old->id), ['act' => 'move', 'ids' => $momo])->assertRedirect(route('pay-list.show', $new->id));

        // Confirm and approve: all paid in the new payment, none in the closed one.
        $this->post(route('pay-list.act', $new->id), ['act' => 'confirm', 'ids' => $ids]);
        $this->post(route('pay-list.act', $new->id), ['act' => 'approve', 'ids' => $ids])->assertSessionHas('success');
        $this->assertEqualsWithDelta(3600, (float) DB::table('salary_payments')->where('payment_run_id', $new->id)->sum('amount'), 0.001);
        $this->assertSame(0, DB::table('salary_payments')->where('payment_run_id', $old->id)->count());
    }

    public function test_moving_beyond_the_funds_needs_a_reason_and_skips_held_or_flags_changed_salaries(): void
    {
        $a = $this->salary($this->tema, $this->gcb, 1500);
        $b = $this->salary($this->tema, $this->gcb, 1200);
        $held = $this->salary($this->tema, $this->gcb, 700);
        $old = $this->closedWithList([$a, $b, $held], [$this->salary($this->tema, null, 900)]);
        DB::table('salaries')->where('id', $held)->update(['payment_status' => 'hold']);
        DB::table('salaries')->where('id', $a)->update(['net_salary' => 1600]);
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'amount' => 2000]]);
        $new = DB::table('payment_runs')->where('status', 'open')->first();
        $on = fn () => DB::table('salary_pay_list')->where('payment_run_id', $new->id)->count();

        $this->post(route('pay-list.act', $old->id), ['act' => 'move', 'ids' => [$a, $b, $held]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, '800.00 more than'));
        $this->assertSame(0, $on());

        $this->post(route('pay-list.act', $old->id), ['act' => 'move', 'ids' => [$a, $b, $held], 'reason' => 'Transfer arrives today'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, '(hold)'));
        $this->assertSame(2, $on());
        $this->assertEqualsWithDelta(800, (float) DB::table('payment_run_overrides')->value('over_by'), 0.001);
        $this->assertEqualsWithDelta(1500, \App\Support\PayList::rows($new)->firstWhere('id', $a)->changed, 0.001);

        // An open payment's list does not move: funds are added to it instead.
        $this->post(route('pay-list.act', $new->id), ['act' => 'move', 'ids' => [$a]])->assertSessionHas('error', fn ($m) => str_contains($m, 'still open'));
    }

    public function test_payment_report_downloads_to_excel_with_the_figures_on_the_page(): void
    {
        $a = $this->salary($this->tema, $this->gcb, 1500);
        $this->salary($this->tdi, $this->gcb, 1000.55);
        $this->salary($this->tema, $this->eco, 700, 'hold');
        $m = $this->salary($this->tema, null, 900);
        $late = $this->salary($this->tdi, null, 600);
        DB::table('salary_top_ups')->insert(['salary_id' => $a, 'salary_month' => '2026-12-01', 'field_id' => $this->tema->id,
            'user_id' => $this->fm->id, 'top_up_amount' => 250, 'status' => 'saved', 'created_at' => now(), 'updated_at' => now()]);
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'amount' => 1500]]);
        $first = DB::table('payment_runs')->value('id');
        $this->fund('momo', [['bank_id' => $this->gcb->id, 'amount' => 900]], ['wallet_id' => $this->wallet->id, 'join_run_id' => $first]);
        $this->approve([$a, $m]);
        $this->post(route('salary-payments.close', $first));
        DB::table('payment_runs')->where('id', $first)->update(['funds_released' => 2500]);
        $this->fund('momo', [['bank_id' => $this->gcb->id, 'amount' => 600]], ['wallet_id' => $this->wallet->id]);
        $this->approve([$late]);

        $html = $this->get(route('salary-payments.index', ['month' => '2026-12']))->assertOk()->assertSee('id="spReportExcel"', false)->getContent();
        $file = $this->get(route('salary-payments.export', ['month' => '2026-12', 'table' => 'report']))->assertOk()
            ->assertDownload('DECEMBER_2026_PAYMENT_REPORT.xlsx')->baseResponse->getFile()->getPathname();
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet();
        $this->assertSame('Payment report', $sheet->getTitle());

        // Every line of figures on the page, cell by cell, against the sheet.
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $num = fn ($v) => in_array(trim((string) $v), ['', '–'], true) ? 0.0 : round((float) str_replace(',', '', trim((string) $v)), 2);
        $page = [];
        foreach ((new \DOMXPath($dom))->query('//table[@id="spReport"]/*[self::tbody or self::tfoot]/tr') as $tr) {
            $cells = [];
            foreach ($tr->getElementsByTagName('td') as $td) {
                $cells[] = $td->textContent;
            }
            if (count($cells) > 2) {
                $page[] = array_map($num, array_slice($cells, 1));
            }
        }
        $excel = [];
        foreach (array_slice($sheet->toArray(null, false, false), 3) as $line) {
            if (array_filter(array_slice($line, 1), fn ($v) => $v !== null)) {
                $excel[] = array_map($num, array_slice($line, 1));
            }
        }
        $this->assertCount(10, $page);   // 3 bank rows, 2 MoMo rows, 2 channel totals, total, funds, variance
        $this->assertSame($page, $excel);
        $this->assertIsNumeric($sheet->getCell('C5')->getValue());   // real numbers, not text
        $labels = array_column($sheet->toArray(null, false, false), 0);
        $this->assertContains('Ecobank · Hold', $labels);
        $this->assertContains('Total MoMo', $labels);

        // The other Excel (old sheet layout) is still there.
        $this->get(route('salary-payments.export', ['month' => '2026-12']))->assertOk()->assertDownload('DECEMBER_2026_SALARY_PAYMENT_REPORT.xlsx');
        // A month with no salaries still downloads.
        $this->get(route('salary-payments.export', ['month' => '2025-01', 'table' => 'report']))->assertOk();
    }
}

<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Client;
use App\Models\Department;
use App\Models\Field;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\Salary;
use App\Models\User;
use App\Support\PaymentRuns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pay salary with a receipt: the client paid guards at its location their salary and deducted
 * it from what it paid on our invoice (App\Services\Receipts\ReceiptSalaries).
 */
class ReceiptPaySalaryTest extends TestCase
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

    private function guard(string $shift = 'day', ?Client $client = null): int
    {
        $emp = DB::table('employees')->insertGetId(['name' => 'Guard ' . Str::random(4), 'field_id' => $this->tema->id, 'user_id' => $this->fm->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('guard_postings')->insert(['employee_id' => $emp, 'client_id' => ($client ?? $this->client)->id, 'shift' => $shift,
            'started_on' => '2026-10-01', 'ended_on' => null, 'source' => 'live', 'created_at' => now(), 'updated_at' => now()]);

        return $emp;
    }

    private function salary(int $employeeId, float $net, string $status = 'pending', string $type = 'Cash'): int
    {
        return DB::table('salaries')->insertGetId(['salary_month' => '2026-11-01', 'employee_id' => $employeeId, 'field_id' => $this->tema->id,
            'client_id' => $this->client->id, 'payment_type' => $type, 'payment_status' => $status, 'net_salary' => $net,
            'gross_salary' => $net, 'basic_salary' => $net, 'shift' => 'Day', 'user_id' => $this->fm->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function invoice(float $total): int
    {
        return DB::table('invoices')->insertGetId(['client_id' => $this->client->id, 'invoice_month' => '2026-11-01', 'total' => $total,
            'status' => 'unpaid', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function form(int $invoice, array $picks, array $extra = []): array
    {
        return array_replace_recursive([
            'client_id' => $this->client->id, 'from' => 'Acme', 'receipt_month' => '2026-12-05',
            'mode' => ['cash'], 'cash_amount' => 0,
            'invoices' => [$invoice => ['selected' => '1']],
            'pay_salary' => ['on' => '1', 'month' => '2026-11', 'pick' => array_fill_keys(array_keys($picks), '1'), 'amount' => array_filter($picks, fn ($v) => $v !== null)],
        ], $extra);
    }

    public function test_a_receipt_pays_generated_salaries_and_settles_the_invoice_in_full(): void
    {
        $a = $this->salary($this->guard('day'), 1500);
        $b = $this->salary($this->guard('night'), 1200, 'hold');
        $other = $this->salary($this->guard('day'), 900);
        $inv = $this->invoice(10000);

        $this->actingAs($this->fm)->post(route('receipt.multi.store'), $this->form($inv, ["s$a" => null, "s$b" => '1200.00'], ['cash_amount' => 7300]))
            ->assertSessionHasNoErrors()->assertRedirect();

        $receipt = Receipt::latest('id')->first();
        $this->assertEquals(2700, (float) $receipt->dAmount);
        $this->assertEquals(2700, (float) $receipt->salary_amount);
        $this->assertSame('completed', DB::table('invoices')->where('id', $inv)->value('status'));
        $this->assertEquals(2700, (float) DB::table('receipt_allocations')->where('receipt_id', $receipt->id)->value('salary_amount'));

        // Paid with the net (nothing typed: all of it), no payment run, no money out.
        foreach ([[$a, 1500], [$b, 1200]] as [$id, $net]) {
            $s = Salary::find($id);
            $this->assertSame('approved', $s->payment_status);
            $this->assertSame($receipt->id, (int) $s->paid_by_receipt_id);
            $this->assertDatabaseHas('salary_payments', ['salary_id' => $id, 'payment_run_id' => null, 'receipt_id' => $receipt->id, 'source' => 'receipt', 'amount' => $net]);
        }
        $this->assertSame('pending', Salary::find($other)->payment_status);
        $this->assertSame(0, DB::table('payment_runs')->count());
        $this->assertSame(0, DB::table('account_payments')->count());

        // The salary payments report: its own column, counted as paid; the guard not ticked is outstanding.
        $report = PaymentRuns::report('2026-11-01');
        $this->assertSame('receipt', collect($report['columns'])->firstWhere('key', 'receipt')['key']);
        $this->assertEquals(2700, $report['totals']['paid']['receipt']);
        $this->assertEquals(900, $report['totals']['outstanding']);
        $this->assertEquals(['paid' => 2700.0, 'staff' => 2], $report['by_receipt']);
        $this->actingAs($this->fm)->get(route('salary-payments.index', ['month' => '2026-11']))
            ->assertOk()->assertSee('Paid with receipts')->assertSee(receipt_no($receipt->id));
        $people = $this->getJson(route('salary-payments.people', ['month' => '2026-11', 'run' => 'receipt']))->assertOk()->json();
        $this->assertEquals(2700, $people['totals']['paid']);

        // The client's ledger shows the salaries apart from other deductions.
        $this->assertDatabaseHas('client_ledger_entries', ['receipt_id' => $receipt->id, 'source_key' => 'receipt:' . $receipt->id . ':salaries', 'credit' => 2700]);
        $this->actingAs($this->fm)->get(route('receipt.show', $receipt->id))->assertOk()->assertSee('Salaries paid with this receipt');
    }

    public function test_the_guard_list_by_shift_and_what_cannot_be_picked(): void
    {
        $open = $this->salary($this->guard('night'), 1000);
        $paid = $this->salary($this->guard('day'), 800, 'approved');
        DB::table('salary_payments')->insert(['payment_run_id' => 1, 'salary_month' => '2026-11-01', 'salary_id' => $paid, 'kind' => 'salary', 'source' => 'approve', 'amount' => 800, 'created_at' => now()]);
        $waiting = $this->guard('rotate');
        $this->guard('day', Client::factory()->create(['field_id' => $this->tema->id]));   // posted elsewhere

        $d = $this->actingAs($this->fm)->getJson(route('receipt.salaries.guards', ['client_id' => $this->client->id, 'month' => '2026-11']))->assertOk()->json();
        $this->assertCount(3, $d['guards']);
        $by = collect($d['guards'])->keyBy('key');
        $this->assertSame('paid', $by["s$paid"]['state']);
        $this->assertFalse($by["s$paid"]['pickable']);
        $this->assertSame('open', $by["s$open"]['state']);
        $this->assertSame('awaiting', $by["e$waiting"]['state']);
        $this->assertSame(['Day', 'Night', 'Rotate'], collect($d['guards'])->pluck('shift')->all());

        // An already paid salary is refused.
        $inv = $this->invoice(5000);
        $this->post(route('receipt.multi.store'), $this->form($inv, ["s$paid" => null], ['cash_amount' => 4200]))->assertSessionHasErrors('pay_salary');
        $this->assertSame(0, Receipt::count());
    }

    public function test_salaries_alone_with_no_money_and_more_than_the_invoice_owes_is_refused(): void
    {
        $a = $this->salary($this->guard(), 1500);
        $inv = $this->invoice(1000);
        $this->actingAs($this->fm)->post(route('receipt.multi.store'), $this->form($inv, ["s$a" => null], ['mode' => []]))->assertSessionHasErrors('pay_salary');

        $inv2 = $this->invoice(1500);
        $form = $this->form($inv2, ["s$a" => null]);
        unset($form['mode'], $form['cash_amount'], $form['invoices'][$inv]);
        $this->post(route('receipt.multi.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame('completed', DB::table('invoices')->where('id', $inv2)->value('status'));
        $this->assertSame('approved', Salary::find($a)->payment_status);
    }

    public function test_awaiting_a_salary_not_generated_yet_links_when_it_is(): void
    {
        $emp = $this->guard('day');
        $inv = $this->invoice(3000);
        $this->actingAs($this->fm)->post(route('receipt.multi.store'), $this->form($inv, ["e$emp" => '1300'], ['cash_amount' => 1700]))->assertSessionHasNoErrors();
        $receipt = Receipt::latest('id')->first();
        $this->assertDatabaseHas('receipt_salary_payments', ['receipt_id' => $receipt->id, 'employee_id' => $emp, 'salary_id' => null, 'status' => 'awaiting', 'amount' => 1300]);

        // Generated later with a higher net (an earning): the client's part is paid, the balance waits for the pay list.
        $salary = Salary::create(['salary_month' => '2026-11-01', 'employee_id' => $emp, 'field_id' => $this->tema->id, 'client_id' => $this->client->id,
            'payment_type' => 'Cash', 'payment_status' => 'pending', 'net_salary' => 1350]);
        $salary->refresh();
        $this->assertSame('pending', $salary->payment_status);
        $this->assertNull($salary->paid_by_receipt_id);
        $this->assertEquals(50, $salary->toPay());
        $this->assertDatabaseHas('receipt_salary_payments', ['receipt_id' => $receipt->id, 'salary_id' => $salary->id, 'status' => 'paid']);
        $this->assertTrue(PaymentRuns::changedAfterPayment('2026-11-01')->isEmpty());
        $this->assertEquals(50, PaymentRuns::report('2026-11-01')['breakdown']['not_paid']);
    }

    public function test_voiding_or_editing_the_receipt_takes_the_salaries_back(): void
    {
        $a = $this->salary($this->guard(), 1500);
        $b = $this->salary($this->guard(), 1000);
        $inv = $this->invoice(5000);
        $this->actingAs($this->fm)->post(route('receipt.multi.store'), $this->form($inv, ["s$a" => null, "s$b" => null], ['cash_amount' => 2500]))->assertSessionHasNoErrors();
        $receipt = Receipt::latest('id')->first();

        // Unapproving from payroll is refused: it is changed from the receipt.
        $r = \App\Support\SalaryUnapproval::run([$a], 'Paid by mistake');
        $this->assertCount(1, $r['blocked']);
        $this->assertSame('approved', Salary::find($a)->payment_status);

        // Edit: only one guard now, the rest as cash.
        $this->put(route('receipt.update', $receipt->id), [
            'from' => 'Acme', 'receipt_month' => '2026-12-05', 'mode' => ['cash'], 'cash_amount' => 3500,
            'invoices' => [$inv => ['selected' => '1']],
            'pay_salary' => ['on' => '1', 'month' => '2026-11', 'pick' => ["s$a" => '1']],
        ])->assertSessionHasNoErrors();
        $this->assertSame('approved', Salary::find($a)->payment_status);
        $this->assertSame('pending', Salary::find($b)->payment_status);
        $this->assertNull(Salary::find($b)->paid_by_receipt_id);
        $this->assertSame(0, DB::table('salary_payments')->where('salary_id', $b)->count());
        $this->assertEquals(1500, (float) $receipt->fresh()->salary_amount);

        $this->delete(url('receipt/' . $receipt->id), ['void_reason' => 'Entered against the wrong client'])->assertSessionHasNoErrors();
        $this->assertSame('pending', Salary::find($a)->payment_status);
        $this->assertSame(0, DB::table('salary_payments')->count());
        $this->assertSame(0, DB::table('receipt_salary_payments')->count());
    }

    public function test_an_invoice_already_paid_and_deposited_pays_salaries_from_its_deduction(): void
    {
        $a = $this->salary($this->guard(), 1500);
        $b = $this->salary($this->guard(), 1200);
        $inv = $this->invoice(10000);
        // Paid earlier: 8,000 cash + 2,000 recorded as an ordinary deduction, then deposited.
        $this->actingAs($this->fm)->post(route('receipt.multi.store'), [
            'client_id' => $this->client->id, 'from' => 'Acme', 'receipt_month' => '2026-12-01', 'mode' => ['cash'], 'cash_amount' => 8000,
            'invoices' => [$inv => ['selected' => '1', 'deduction' => 2000]], 'description' => 'Guards paid by client',
        ])->assertSessionHasNoErrors();
        $receipt = Receipt::latest('id')->first();
        DB::table('collections')->where('receipt_id', $receipt->id)->update(['status' => 'Deposited']);
        $this->assertSame('completed', DB::table('invoices')->where('id', $inv)->value('status'));

        $this->get(route('receipt.salaries.edit', $receipt->id))->assertOk()->assertSee('Pay salary with receipt');

        // More than the deduction: refused.
        $this->post(route('receipt.salaries.save', $receipt->id), ['pay_salary' => ['month' => '2026-11', 'pick' => ["s$a" => '1', "s$b" => '1']]])
            ->assertSessionHasErrors('pay_salary');
        $this->assertSame('pending', Salary::find($a)->payment_status);

        $this->post(route('receipt.salaries.save', $receipt->id), ['pay_salary' => ['month' => '2026-11', 'pick' => ["s$a" => '1']]])
            ->assertSessionHasNoErrors()->assertRedirect(route('receipt.show', $receipt->id));
        $receipt->refresh();
        $this->assertEquals(2000, (float) $receipt->dAmount);              // money and settlement unchanged
        $this->assertEquals(1500, (float) $receipt->salary_amount);
        $this->assertSame('completed', DB::table('invoices')->where('id', $inv)->value('status'));
        $this->assertSame('approved', Salary::find($a)->payment_status);
        $this->assertDatabaseHas('client_ledger_entries', ['source_key' => 'receipt:' . $receipt->id . ':salaries', 'credit' => 1500, 'reverses_id' => null]);

        // Untick everyone: back to an ordinary deduction.
        $this->post(route('receipt.salaries.save', $receipt->id), ['pay_salary' => ['month' => '2026-11']])->assertSessionHasNoErrors();
        $this->assertSame('pending', Salary::find($a)->payment_status);
        $this->assertNull($receipt->fresh()->salary_amount);
    }

    public function test_salaries_menu_item_and_salary_summary_are_gone(): void
    {
        $labels = collect(\App\Support\Menu::for($this->fm))->pluck('items')->flatten(1)->pluck('links')->flatten(1)->pluck('label');
        $this->assertContains('Salary payments', $labels->all());
        $this->assertNotContains('Salaries', $labels->all());
        $this->assertStringNotContainsString('Salary Summary', file_get_contents(resource_path('views/salaries/salariesmonth.blade.php')));
    }

    public function test_salaries_written_into_the_deduction_are_not_counted_twice(): void
    {
        $a = $this->salary($this->guard(), 1500);
        $inv = $this->invoice(10000);
        // The form puts the salaries in the Deduction: 500 penalty + 1,500 salaries = 2,000.
        $this->actingAs($this->fm)->post(route('receipt.multi.store'), $this->form($inv, ["s$a" => null],
            ['cash_amount' => 8000, 'invoices' => [$inv => ['selected' => '1', 'deduction' => 2000]], 'description' => 'Late posting penalty']))
            ->assertSessionHasNoErrors();
        $receipt = Receipt::latest('id')->first();
        $this->assertEquals(2000, (float) $receipt->dAmount);
        $this->assertEquals(1500, (float) $receipt->salary_amount);
        $this->assertSame('completed', DB::table('invoices')->where('id', $inv)->value('status'));

        // The edit screen shows the whole deduction with the salaries in it, and the payment as saved.
        $html = $this->get(route('receipt.multi.edit', $receipt->id))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="invoices\['.$inv.'\]\[deduction\]" value="2000.00"/', $html);
        $this->assertMatchesRegularExpression('/class="mi-sal-held" name="invoices\['.$inv.'\]\[salary_held\]" value="1500"/', $html);
    }

    public function test_the_edit_screen_shows_the_payment_of_an_older_receipt(): void
    {
        foreach (['cash', 'momo', 'cheque', 'transfer', 'other payments'] as $m) {
            DB::table('receipt_mode')->insert(['name' => $m]);
        }
        $inv = $this->invoice(3000);
        $id = DB::table('receipts')->insertGetId(['client_id' => $this->client->id, 'invoice_id' => $inv, 'mode' => 'Cash', 'cash_amount' => 3000,
            'from' => 'Acme', 'receipt_month' => '2026-11-20', 'total' => 3000, 'status' => 'completed', 'created_at' => now(), 'updated_at' => now()]);
        $html = $this->actingAs($this->fm)->get(route('receipt.multi.edit', $id))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="mode_cash" class="form-check-input mi-mode" value="cash"\s+checked/', $html);
        $this->assertStringContainsString('value="3000"', $html);
    }
}

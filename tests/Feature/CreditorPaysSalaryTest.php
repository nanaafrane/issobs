<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Client;
use App\Models\Creditor;
use App\Models\CreditorEntry;
use App\Models\Department;
use App\Models\Expense;
use App\Models\Field;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\Salary;
use App\Models\User;
use App\Support\PayList;
use App\Support\PaymentRuns;
use App\Support\SalaryUnapproval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * A director pays a guard's salary from his own money (Creditors > Paid on our behalf > Guard
 * salary): the company owes the director, the guard is paid, and payroll pays only the balance.
 */
class CreditorPaysSalaryTest extends TestCase
{
    use RefreshDatabase;

    private User $fm;
    private Field $tema;
    private Client $acme;
    private Bank $gcb;
    private Creditor $director;
    private int $guard;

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
        $this->director = Creditor::create(['name' => 'Mr <Boss>', 'kind' => 'director', 'opening_balance' => 1000, 'opening_date' => '2026-01-01', 'balance' => 1000]);
        $this->guard = DB::table('employees')->insertGetId(['name' => 'Kofi Mensah', 'field_id' => $this->tema->id, 'user_id' => $this->fm->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('guard_postings')->insert(['employee_id' => $this->guard, 'client_id' => $this->acme->id, 'shift' => 'day', 'started_on' => '2026-11-01',
            'source' => 'live', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->fm);
    }

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'email' => Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => $this->tema->id,
            'role_id' => Role::idOf($role), 'department_id' => Department::idOf(Department::ACCOUNTS)]);
    }

    private function salary(float $net = 2700, string $status = 'pending'): int
    {
        return DB::table('salaries')->insertGetId(['salary_month' => '2026-11-01', 'employee_id' => $this->guard, 'field_id' => $this->tema->id,
            'client_id' => $this->acme->id, 'bank_id' => $this->gcb->id, 'payment_type' => 'Bank', 'payment_status' => $status, 'net_salary' => $net,
            'gross_salary' => $net, 'basic_salary' => $net, 'shift' => 'Day', 'user_id' => $this->fm->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function pays(int $salary, $amount): TestResponse
    {
        return $this->post(route('creditors.onBehalf', $this->director), ['what' => 'salary', 'salary_id' => $salary, 'amount' => $amount, 'entry_date' => now()->toDateString()]);
    }

    private function reverse(CreditorEntry $e): TestResponse
    {
        return $this->post(route('creditors.reverse', $e), ['reversal_reason' => 'Wrong guard chosen']);
    }

    private function approve(int $id, float $funds): array
    {
        $this->post(route('salary-funding.store'), ['month' => '2026-11', 'channel' => 'bank', 'payment_date' => now()->toDateString(),
            'lines' => [['bank_id' => $this->gcb->id, 'amount' => $funds]]])->assertSessionHasNoErrors();
        $run = PaymentRuns::openRun('2026-11-01', 'bank');
        $this->assertSame([], PayList::save([$id])['problems']);
        PayList::confirm($run, [$id]);

        return PayList::approve($run, [$id]);
    }

    public function test_the_director_pays_all_of_it_the_guard_is_paid_and_the_company_owes_the_director(): void
    {
        $id = $this->salary();
        $this->assertEquals([['id' => $id, 'left' => 2700]], collect($this->getJson(route('creditors.salaries', ['month' => '2026-11']))->assertOk()->json('guards'))
            ->map(fn ($g) => ['id' => $g['id'], 'left' => $g['left']])->all());
        $this->pays($id, 2700)->assertSessionHasNoErrors()->assertSessionHas('success');

        $e = CreditorEntry::latest('id')->first();
        $this->assertSame(['on_behalf', $id], [$e->kind, (int) $e->salary_id]);
        $this->assertStringContainsString('Kofi Mensah', $e->description);
        $this->assertEquals(3700, (float) $this->director->fresh()->balance);
        $this->assertEquals(20000, (float) $this->gcb->fresh()->total);
        $this->assertSame('approved', Salary::find($id)->payment_status);
        $this->assertSame([], $this->getJson(route('creditors.salaries', ['month' => '2026-11']))->json('guards'));

        // Counted once as a Salaries expense, paid by the creditor (not awaiting payment).
        $x = Expense::where('creditor_entry_id', $e->id)->get();
        $this->assertCount(1, $x);
        $this->assertSame('Salaries', $x[0]->type->name);
        $this->assertEquals(2700, (float) $x[0]->amount);
        $this->assertSame(0, Expense::awaitingPayment()->count());

        // Its own column in the report, not "paid with receipts"; no payment run.
        $r = PaymentRuns::report('2026-11-01');
        $this->assertSame(['creditor'], array_column($r['columns'], 'key'));
        $this->assertEquals([2700, 0, 0], [$r['totals']['paid']['creditor'], $r['totals']['outstanding'], $r['by_receipt']['paid']]);
        $this->assertSame(0, DB::table('payment_runs')->count());
        $this->get(route('salary-payments.index', ['month' => '2026-11']))->assertOk()->assertSee('Paid by creditors')->assertSee('Mr <Boss>');
        $people = $this->getJson(route('salary-payments.people', ['month' => '2026-11', 'run' => 'creditor']))->assertOk()->json();
        $this->assertEquals(2700, $people['totals']['paid']);
        $this->get(route('salary-payments.export', ['month' => '2026-11', 'table' => 'report']))->assertOk();
        $this->get(route('creditors.show', $this->director))->assertOk()->assertSee('Guard salary')->assertSee(route('salaries.show', $id));

        // Not from payroll, only by reversing the entry.
        $u = SalaryUnapproval::run([$id], 'Paid by mistake');
        $this->assertStringContainsString('entry #' . $e->id, $u['blocked'][0]);
        $this->pays($id, 100)->assertSessionHasErrors('salary_id');
    }

    public function test_the_director_pays_part_and_the_balance_goes_through_the_pay_list(): void
    {
        $id = $this->salary();
        $this->pays($id, 2700.5)->assertSessionHasErrors('amount');
        $this->pays($id, 1500)->assertSessionHasNoErrors();
        $e = CreditorEntry::latest('id')->first();
        $s = Salary::find($id);
        $this->assertSame('pending', $s->payment_status);
        $this->assertEquals([1500, 0, 1200], [$s->paidByOthers(), $s->clientPaid(), $s->toPay()]);

        // Shown on the salary page, the name escaped, the entry a link.
        $cells = implode(' ', \Illuminate\Support\Arr::flatten($this->getJson(route('salaries.bankMonthData', [$this->gcb->id, '2026-11-01']) . '?draw=1&start=0&length=50')->json('data')));
        $this->assertStringContainsString('Net 2,700.00 · Mr &lt;Boss&gt; paid 1,500.00 (<a href="' . route('creditors.entry', $e->id) . '"', $cells);

        $this->assertSame(1200.0, $this->approve($id, 1200)['amount']);
        $this->assertEquals(18800, (float) $this->gcb->fresh()->total);
        $r = PaymentRuns::report('2026-11-01');
        $this->assertEquals([1500, 1200, 0], [$r['totals']['paid']['creditor'], $r['totals']['paid_total'] - 1500, $r['totals']['outstanding']]);
        $this->assertEquals(2700, (float) Expense::sum('amount'));

        // The balance is paid: unapprove it first, then the entry can be reversed.
        $this->reverse($e)->assertSessionHasErrors('reversal_reason');
        $this->assertSame(1, SalaryUnapproval::run([$id], 'Wrong account number')['done']);
        $this->assertEquals(1200, Salary::find($id)->toPay());
        $this->reverse($e)->assertSessionHasNoErrors();
        $this->assertEquals(2700, Salary::find($id)->toPay());
        $this->assertEquals([1000, 20000], [(float) $this->director->fresh()->balance, (float) $this->gcb->fresh()->total]);
        $this->assertSame(0, Expense::where('description', 'like', '%paid by%')->count());
        $this->assertSame(0, Expense::awaitingPayment()->count());
    }

    public function test_a_client_and_the_director_can_each_pay_part(): void
    {
        $id = $this->salary(2700, 'hold');
        $this->pays($id, 1000)->assertSessionHasNoErrors();
        $e = CreditorEntry::latest('id')->first();
        $this->assertSame('hold', Salary::find($id)->payment_status);
        $inv = DB::table('invoices')->insertGetId(['client_id' => $this->acme->id, 'invoice_month' => '2026-11-01', 'total' => 5000, 'status' => 'unpaid', 'created_at' => now(), 'updated_at' => now()]);
        $this->post(route('receipt.multi.store'), ['client_id' => $this->acme->id, 'from' => 'Acme', 'receipt_month' => '2026-12-05', 'mode' => ['cash'], 'cash_amount' => 3300,
            'invoices' => [$inv => ['selected' => '1']], 'pay_salary' => ['on' => '1', 'month' => '2026-11', 'pick' => ["s$id" => '1'], 'amount' => ["s$id" => '1700']]])->assertSessionHasNoErrors();
        $s = Salary::find($id);
        $this->assertSame('approved', $s->payment_status);
        $this->assertStringContainsString('client paid 1,700.00', \App\Support\SalaryBalance::text($s));
        $this->assertStringContainsString('Mr <Boss> paid 1,000.00', \App\Support\SalaryBalance::text($s));
        $this->assertSame(['receipt', 'creditor'], array_column(PaymentRuns::report('2026-11-01')['columns'], 'key'));

        // Each is taken back on its own.
        $this->reverse($e)->assertSessionHasNoErrors();
        $this->assertEquals(['pending', 1000.0], [Salary::find($id)->payment_status, Salary::find($id)->toPay()]);
        $this->assertNull(Salary::find($id)->paid_by_receipt_id);
        $this->delete(url('receipt/' . Receipt::max('id')), ['void_reason' => 'Entered against the wrong client'])->assertSessionHasNoErrors();
        $this->assertEquals(2700, Salary::find($id)->toPay());
    }

    public function test_it_needs_creditors_and_payroll_pay_out_permission(): void
    {
        $id = $this->salary();
        $invoice = $this->user(Role::INVOICE_OFFICER);
        $this->actingAs($invoice);
        $this->assertTrue($invoice->canDo('creditors.create'));
        $this->assertFalse($invoice->canDo('payroll.pay'));
        $this->get(route('creditors.show', $this->director))->assertOk()->assertDontSee('id="whatSalary"', false);
        $this->getJson(route('creditors.salaries', ['month' => '2026-11']))->assertForbidden();
        $this->pays($id, 2700)->assertForbidden();
        $this->assertSame('pending', Salary::find($id)->payment_status);
        // An ordinary payment on our behalf is as before.
        $this->post(route('creditors.onBehalf', $this->director), ['payee' => 'Printer', 'amount' => 50, 'entry_date' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertEquals(1050, (float) $this->director->fresh()->balance);
    }
}

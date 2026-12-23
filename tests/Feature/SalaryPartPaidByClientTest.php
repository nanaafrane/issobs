<?php

namespace Tests\Feature;

use App\Exports\SalaryBankExport;
use App\Models\Bank;
use App\Models\Client;
use App\Models\Department;
use App\Models\Field;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\Salary;
use App\Models\User;
use App\Support\PayList;
use App\Support\PaymentRuns;
use App\Support\SalaryFunding;
use App\Support\SalaryUnapproval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * One salary, two payers: a guard worked at two clients in the month and nets 2,700. One client
 * paid him 1,500 (deducted on its receipt), the company pays the 1,200 balance through the pay
 * list (App\Support\SalaryBalance).
 */
class SalaryPartPaidByClientTest extends TestCase
{
    use RefreshDatabase;

    private User $fm;
    private Field $tema;
    private Client $acme;
    private Client $beta;
    private Bank $gcb;
    private int $guard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        $this->tema = Field::forceCreate(['name' => 'Tema']);
        $this->fm = User::create(['name' => 'FM', 'email' => Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => $this->tema->id,
            'role_id' => Role::idOf(Role::FINANCE_MANAGER), 'department_id' => Department::idOf(Department::ACCOUNTS)]);
        $this->acme = Client::factory()->create(['field_id' => $this->tema->id, 'business_name' => 'Acme Ltd']);
        $this->beta = Client::factory()->create(['field_id' => $this->tema->id, 'business_name' => 'Beta Ltd']);
        $this->gcb = Bank::forceCreate(['name' => 'GCB', 'branch' => 'x', 'acc_number' => '1', 'kind' => 'bank', 'total' => 20000,
            'opening_balance' => 20000, 'opening_date' => '2026-11-01', 'is_active' => true]);
        $this->guard = $this->guard('Kofi Mensah', [$this->acme, $this->beta]);
        $this->actingAs($this->fm);
    }

    private function guard(string $name, array $clients): int
    {
        $emp = DB::table('employees')->insertGetId(['name' => $name, 'field_id' => $this->tema->id, 'user_id' => $this->fm->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        foreach ($clients as $i => $c) {
            DB::table('guard_postings')->insert(['employee_id' => $emp, 'client_id' => $c->id, 'shift' => 'day', 'started_on' => $i ? '2026-11-16' : '2026-11-01',
                'ended_on' => $i ? null : '2026-11-15', 'source' => 'live', 'created_at' => now(), 'updated_at' => now()]);
        }

        return $emp;
    }

    private function salary(float $net = 2700, string $status = 'pending', ?int $guard = null): int
    {
        return DB::table('salaries')->insertGetId(['salary_month' => '2026-11-01', 'employee_id' => $guard ?? $this->guard, 'field_id' => $this->tema->id,
            'client_id' => $this->beta->id, 'bank_id' => $this->gcb->id, 'payment_type' => 'Bank', 'payment_status' => $status, 'net_salary' => $net,
            'gross_salary' => $net, 'basic_salary' => $net, 'shift' => 'Day', 'user_id' => $this->fm->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** A receipt of the client for an invoice of 5,000: salaries in $paid ([key => amount]), the rest in cash. */
    private function receipt(Client $client, array $paid): TestResponse
    {
        $inv = DB::table('invoices')->insertGetId(['client_id' => $client->id, 'invoice_month' => '2026-11-01', 'total' => 5000,
            'status' => 'unpaid', 'created_at' => now(), 'updated_at' => now()]);

        return $this->post(route('receipt.multi.store'), ['client_id' => $client->id, 'from' => 'Client', 'receipt_month' => '2026-12-05',
            'mode' => ['cash'], 'cash_amount' => 5000 - array_sum(array_map('floatval', $paid)), 'invoices' => [$inv => ['selected' => '1']],
            'pay_salary' => ['on' => '1', 'month' => '2026-11', 'pick' => array_map(fn () => '1', $paid), 'amount' => $paid]]);
    }

    private function fund(float $amount): object
    {
        $this->post(route('salary-funding.store'), ['month' => '2026-11', 'channel' => 'bank', 'payment_date' => now()->toDateString(),
            'lines' => [['bank_id' => $this->gcb->id, 'amount' => $amount]]])->assertSessionHasNoErrors();

        return PaymentRuns::openRun('2026-11-01', 'bank');
    }

    private function approve(object $run, int $id): array
    {
        $this->assertSame([], PayList::save([$id])['problems']);
        PayList::confirm($run, [$id]);

        return PayList::approve($run, [$id]);
    }

    public function test_client_pays_1500_and_the_company_approves_only_the_1200_balance(): void
    {
        $id = $this->salary();
        $this->receipt($this->acme, ["s$id" => '1500'])->assertSessionHasNoErrors();
        $receipt = Receipt::latest('id')->first();
        $this->assertEquals(1500, (float) $receipt->salary_amount);

        // Still pending, the net whole, 1,200 to pay.
        $s = Salary::find($id);
        $this->assertSame(['pending', null], [$s->payment_status, $s->paid_by_receipt_id]);
        $this->assertEquals([2700, 1500, 1200], [(float) $s->net_salary, $s->clientPaid(), $s->toPay()]);

        // The report: 1,500 with receipts, 1,200 not paid yet, nothing under "other" or "changed".
        $r = PaymentRuns::report('2026-11-01');
        $this->assertEquals([2700, 1500, 1200], [$r['totals']['owed'], $r['totals']['paid']['receipt'], $r['totals']['outstanding']]);
        $this->assertEquals([1200, 0], [$r['breakdown']['not_paid'], $r['breakdown']['other']]);
        $this->assertTrue($r['changed']->isEmpty());
        $this->assertEquals(1200, SalaryFunding::bankNeeds('2026-11-01')->firstWhere('id', $this->gcb->id)->pending);

        // Funding just 1,200 is enough; the pay list and the bank pay 1,200.
        $run = $this->fund(1200);
        $this->assertSame([], PayList::save([$id])['problems']);
        $this->assertEquals(1200, PayList::listed($run)['saved']['amount']);
        $this->getJson(route('pay-list.data', $run->id) . '?draw=1&start=0&length=50')->assertOk()->assertSee('client paid 1,500.00');
        PayList::confirm($run, [$id]);
        $this->assertEquals(['approved' => 1, 'amount' => 1200.0, 'changed' => [], 'problem' => null], PayList::approve($run, [$id]));

        $this->assertSame('approved', Salary::find($id)->payment_status);
        $this->assertEquals([1500, 1200], DB::table('salary_payments')->where('salary_id', $id)->orderBy('id')->pluck('amount')->map(fn ($a) => (float) $a)->all());
        $this->assertEquals(18800, (float) $this->gcb->fresh()->total);
        $r = PaymentRuns::report('2026-11-01');
        $this->assertEquals([1500, 1200, 0], [$r['totals']['paid']['receipt'], $r['totals']['paid'][(string) $run->id], $r['totals']['outstanding']]);
        $this->get(route('salary-payments.index', ['month' => '2026-11']))->assertOk()->assertSee('1,200.00 paid by the company');
        $this->get(route('receipt.show', $receipt->id))->assertOk()->assertSee('1,200.00 paid by the company');
    }

    public function test_every_screen_and_the_bank_file_show_what_is_to_pay(): void
    {
        $id = $this->salary();
        $whole = $this->salary(1000, 'pending', $this->guard('Ama Serwaa', [$this->beta]));
        $this->receipt($this->acme, ["s$id" => '1500'])->assertSessionHasNoErrors();

        $data = $this->getJson(route('salaries.bankMonthData', [$this->gcb->id, '2026-11-01']) . '?draw=1&start=0&length=50')->assertOk()->json();
        $cells = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Net 2,700.00 · client paid 1,500.00', $cells);
        $this->assertStringContainsString('data-net=\"1200\"', $cells);
        $this->get(route('salaries.bankMonth', [$this->gcb->id, '2026-11-01']))->assertOk()->assertSee('2,200.00')->assertDontSee('3,700.00');
        $this->get('salariesClientMonth/' . $this->beta->id . '/2026-11-01')->assertOk()->assertSee('data-net="1200"', false)->assertSee('client paid 1,500.00');

        $csv = $this->get(route('salaries.bankMonthData', [$this->gcb->id, '2026-11-01']) . '?export=csv')->streamedContent();
        $lines = array_map('str_getcsv', array_filter(explode("\n", trim($csv))));
        $kofi = array_combine($lines[0], collect($lines)->first(fn ($l) => in_array('KOFI MENSAH', $l, true)));
        $this->assertSame('1,200.00', $kofi['NET SALARY']);
        $this->assertStringContainsString('client paid 1,500.00', $kofi['CLIENT PAID PART']);

        $export = new SalaryBankExport('2026-11-01', $this->gcb->id, ['GCB', 'November']);
        $rows = $export->query()->get()->mapWithKeys(fn ($s) => [$s->id => $export->map($s)]);
        $this->assertEquals([1200, 1000], [$rows[$id][13], $rows[$whole][13]]);   // column N, NET
        $this->assertCount(count($export->headings()[3]), $rows[$id]);
        $this->assertSame('', $rows[$whole][18]);
    }

    public function test_receipt_numbers_open_the_receipt_on_every_salary_page(): void
    {
        $id = $this->salary();
        $this->receipt($this->acme, ["s$id" => '1000'])->assertSessionHasNoErrors();
        $this->receipt($this->beta, ["s$id" => '500'])->assertSessionHasNoErrors();
        $links = Receipt::orderBy('id')->pluck('id')->map(fn ($r) => '<a href="' . route('receipt.show', $r) . '" title="Open the receipt">' . receipt_no($r) . '</a>');
        $run = $this->fund(1200);
        PayList::save([$id]);
        $see = function (string $url, bool $json = false) use ($links) {
            $r = $this->get($url)->assertOk();
            $html = $json ? implode(' ', \Illuminate\Support\Arr::flatten($r->json('data'))) : $r->getContent();
            $links->each(fn ($a) => $this->assertStringContainsString($a, $html, $url));
        };
        $see(route('salaries.bankMonthData', [$this->gcb->id, '2026-11-01']) . '?draw=1&start=0&length=50', true);
        $see(route('pay-list.data', $run->id) . '?draw=1&start=0&length=50', true);
        $see('salariesClientMonth/' . $this->beta->id . '/2026-11-01');
        DB::table('salaries')->where('id', $id)->update(['payment_status' => 'hold']);
        $see(route('salaries.bankholdMonth', [$this->gcb->id, '2026-11-01']));
        DB::table('salaries')->where('id', $id)->update(['payment_type' => 'Cash']);
        $see(route('salaries.cashholdMonth', [$this->tema->id, '2026-11-01']));
        DB::table('salaries')->where('id', $id)->update(['payment_status' => 'pending']);
        $see(route('salaries.cashMonthData', [$this->tema->id, '2026-11-01']) . '?draw=1&start=0&length=50', true);

        // Files keep plain text, and someone who cannot see receipts gets the number without a link.
        $this->assertStringNotContainsString('<a', \App\Support\SalaryBalance::text(Salary::find($id)));
        // Nor can he open it by typing its address: receipts.view is needed.
        $hr = User::create(['name' => 'HR manager', 'email' => Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => $this->tema->id,
            'role_id' => Role::idOf(Role::MANAGER), 'department_id' => Department::idOf(Department::HR)]);
        $first = Receipt::min('id');
        $this->get(route('receipt.show', $first))->assertOk();
        $this->actingAs($hr);
        $this->assertFalse($hr->canDo('receipts.view'));
        $this->get(route('receipt.show', $first))->assertForbidden();
        $note = \App\Support\SalaryBalance::note(Salary::find($id));
        $this->assertStringContainsString(receipt_no(Receipt::min('id')), $note);
        $this->assertStringNotContainsString('<a', $note);
    }

    public function test_the_client_cannot_have_paid_more_than_is_owed_and_an_empty_amount_is_refused(): void
    {
        $id = $this->salary();
        $this->receipt($this->acme, ["s$id" => '2700.50'])->assertSessionHasErrors('pay_salary');
        $this->receipt($this->acme, ["s$id" => ''])->assertSessionHasErrors('pay_salary');
        $this->assertSame(0, Receipt::count());
        $this->assertEquals(2700, Salary::find($id)->toPay());
    }

    public function test_two_clients_each_pay_their_part(): void
    {
        $id = $this->salary();
        $this->receipt($this->acme, ["s$id" => '1500'])->assertSessionHasNoErrors();
        $first = Receipt::latest('id')->first();
        $row = collect($this->getJson(route('receipt.salaries.guards', ['client_id' => $this->beta->id, 'month' => '2026-11']))->json('guards'))->firstWhere('key', "s$id");
        $this->assertEquals([1200, 1200, true], [$row['amount'], $row['max'], $row['pickable']]);
        $this->receipt($this->beta, ["s$id" => '1300'])->assertSessionHasErrors('pay_salary');
        $this->receipt($this->beta, ["s$id" => '1200'])->assertSessionHasNoErrors();
        $second = Receipt::latest('id')->first();
        $this->assertSame(['approved', $second->id], [Salary::find($id)->payment_status, (int) Salary::find($id)->paid_by_receipt_id]);
        $this->assertSame(0, DB::table('payment_runs')->count());

        // Voiding the first: only its 1,500 is owed again.
        $this->delete(url('receipt/' . $first->id), ['void_reason' => 'Entered against the wrong client'])->assertSessionHasNoErrors();
        $s = Salary::find($id);
        $this->assertSame(['pending', null], [$s->payment_status, $s->paid_by_receipt_id]);
        $this->assertEquals(1500, $s->toPay());
    }

    public function test_paid_before_salaries_are_generated_the_balance_goes_through_the_pay_list(): void
    {
        $this->receipt($this->acme, ['e' . $this->guard => '1500'])->assertSessionHasNoErrors();
        $this->receipt($this->beta, ['e' . $this->guard => '700'])->assertSessionHasNoErrors();   // the other client may pay its part too
        $id = $this->salary();   // generated in bulk: linked when the page opens
        $this->get(route('salary-payments.index', ['month' => '2026-11']))->assertOk()->assertSee('balance 500.00 to pay through payroll');
        $s = Salary::find($id);
        $this->assertSame('pending', $s->payment_status);
        $this->assertEquals(500, $s->toPay());
        $this->post(route('salary-payments.differences'), ['month' => '2026-11-01', 'salary' => [$id]])->assertSessionHas('error');
        $this->assertSame(1, $this->approve($this->fund(500), $id)['approved']);
    }

    public function test_unapproving_takes_back_the_company_part_and_the_receipt_is_protected(): void
    {
        $id = $this->salary();
        $other = $this->salary(900, 'pending', $this->guard('Yaw Boateng', [$this->acme]));
        $this->receipt($this->acme, ["s$id" => '1500', "s$other" => '900'])->assertSessionHasNoErrors();
        $receipt = Receipt::latest('id')->first();
        $this->approve($this->fund(1200), $id);
        $inv = DB::table('receipt_allocations')->where('receipt_id', $receipt->id)->value('invoice_id');
        $edit = fn (array $paid) => $this->put(route('receipt.update', $receipt->id), ['from' => 'Acme', 'receipt_month' => '2026-12-05', 'mode' => ['cash'],
            'cash_amount' => 5000 - array_sum($paid), 'invoices' => [$inv => ['selected' => '1']],
            'pay_salary' => ['on' => '1', 'month' => '2026-11', 'pick' => array_map(fn () => '1', $paid), 'amount' => $paid]]);

        // The balance is paid: his line cannot change, but the rest of the receipt can.
        $edit(["s$id" => '1000', "s$other" => '900'])->assertSessionHasErrors('pay_salary');
        $this->delete(url('receipt/' . $receipt->id), ['void_reason' => 'Entered against the wrong client']);
        $this->assertSame('approved', Salary::find($id)->payment_status);
        $this->assertNotNull(Receipt::find($receipt->id));
        $edit(["s$id" => '1500'])->assertSessionHasNoErrors();
        $this->assertSame(['approved', 'pending'], [Salary::find($id)->payment_status, Salary::find($other)->payment_status]);

        $this->assertSame(1, SalaryUnapproval::run([$id], 'Wrong account number')['done']);
        $s = Salary::find($id);
        $this->assertSame('pending', $s->payment_status);
        $this->assertEquals([1500, 1200], [$s->clientPaid(), $s->toPay()]);
        $this->assertEquals(20000, (float) $this->gcb->fresh()->total);
        $edit(["s$id" => '1000'])->assertSessionHasNoErrors();
        $this->assertEquals(1700, Salary::find($id)->toPay());
    }

    public function test_a_guard_on_the_pay_list_comes_off_it_when_the_client_part_is_recorded(): void
    {
        $id = $this->salary();
        $run = $this->fund(5000);
        PayList::save([$id]);
        PayList::confirm($run, [$id]);
        $this->receipt($this->acme, ["s$id" => '1500'])->assertSessionHasNoErrors();
        $this->assertSame(0, PayList::approve($run, [$id])['approved']);
        $this->assertSame(1200.0, $this->approve($run, $id)['amount']);
    }

    public function test_already_approved_in_full_is_unapproved_then_split(): void
    {
        $id = $this->salary();
        $run = $this->fund(2700);
        $this->approve($run, $id);
        $this->receipt($this->acme, ["s$id" => '1500'])->assertSessionHasErrors('pay_salary');
        SalaryUnapproval::run([$id], 'Client paid part of it');
        $this->receipt($this->acme, ["s$id" => '1500'])->assertSessionHasNoErrors();
        $this->assertSame(1200.0, $this->approve($run, $id)['amount']);
        $this->assertEquals(18800, (float) $this->gcb->fresh()->total);
    }

    public function test_replacing_a_guard_in_a_closed_payment_pays_and_takes_back_only_the_balance(): void
    {
        $id = $this->salary();
        $wrong = $this->salary(1300, 'pending', $this->guard('Ama Serwaa', [$this->beta]));
        $this->receipt($this->acme, ["s$id" => '1500'])->assertSessionHasNoErrors();
        $run = $this->fund(1300);
        $this->approve($run, $wrong);
        SalaryFunding::close($run, null);
        $replace = fn (int $out, int $in) => $this->post(route('salary-payments.replace.store', $run->id), ['out_salary' => $out, 'in_salary' => $in, 'note' => 'Portal paid Kofi, not Ama']);
        $replace($wrong, $id)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('approved', Salary::find($id)->payment_status);
        $this->assertEquals(18800, (float) $this->gcb->fresh()->total);
        $replace($id, $wrong)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertEquals(1200, Salary::find($id)->toPay());
        $this->assertEquals(18700, (float) $this->gcb->fresh()->total);
    }

    public function test_it_cannot_be_deleted_and_a_net_lowered_to_what_the_client_paid_is_settled(): void
    {
        $id = $this->salary();
        $this->receipt($this->acme, ["s$id" => '1500'])->assertSessionHasNoErrors();
        $this->post(route('salaries.deletMultiple'), ['salary' => [$id], 'action_type' => 'delete'])->assertSessionHas('error');
        $s = Salary::find($id);
        $this->assertNotNull($s);
        $s->net_salary = 1500;
        $s->save();
        $this->assertSame('approved', Salary::find($id)->payment_status);
    }
}

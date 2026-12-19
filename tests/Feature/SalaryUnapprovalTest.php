<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Department;
use App\Models\Field;
use App\Models\Role;
use App\Models\User;
use App\Support\PayList;
use App\Support\PaymentRuns;
use App\Support\SalaryFunding;
use App\Support\SalaryReplacement;
use App\Support\SalaryUnapproval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** A Finance Manager, and nobody else, unapproves a guard's approved salary, with a note. */
class SalaryUnapprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $fm;
    private Field $tema;
    private Bank $gcb;
    private object $run;
    private int $a;
    private int $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        $this->tema = Field::forceCreate(['name' => 'Tema']);
        $this->fm = $this->user(Role::FINANCE_MANAGER, Department::ACCOUNTS);
        $this->gcb = Bank::forceCreate(['name' => 'GCB', 'branch' => 'x', 'acc_number' => '1', 'kind' => 'bank', 'total' => 20000,
            'opening_balance' => 20000, 'opening_date' => '2026-11-01', 'is_active' => true]);
        $this->a = $this->salary('Kofi Mensah', 1500);
        $this->b = $this->salary('Yaw Boateng', 1200);

        // Both approved and paid (2,700) in one payment funded with 3,000.
        $this->fund(3000);
        $this->run = DB::table('payment_runs')->first();
        $this->payBoth();
        $this->assertSame(17300.0, $this->balance());
    }

    private function user(string $role, string $department): User
    {
        return User::create(['name' => $role, 'email' => Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => $this->tema->id,
            'role_id' => Role::idOf($role), 'department_id' => Department::idOf($department)]);
    }

    private function salary(string $name, float $net): int
    {
        $emp = DB::table('employees')->insertGetId(['name' => $name, 'field_id' => $this->tema->id, 'user_id' => $this->fm->id,
            'status' => 'Active', 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('salaries')->insertGetId(['salary_month' => '2026-12-01', 'employee_id' => $emp, 'field_id' => $this->tema->id,
            'bank_id' => $this->gcb->id, 'payment_type' => 'Bank', 'payment_status' => 'pending', 'net_salary' => $net, 'gross_salary' => $net,
            'basic_salary' => $net, 'shift' => 'Day', 'user_id' => $this->fm->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function fund(float $amount): void
    {
        $this->actingAs($this->fm)->post(route('salary-funding.store'), ['month' => '2026-12', 'channel' => 'bank',
            'payment_date' => now()->toDateString(), 'lines' => [['bank_id' => $this->gcb->id, 'amount' => $amount]]]);
    }

    private function payBoth(): void
    {
        PayList::save([$this->a, $this->b]);
        PayList::confirm($this->run, [$this->a, $this->b]);
        PayList::approve($this->run, [$this->a, $this->b]);
    }

    private function balance(): float
    {
        return round((float) $this->gcb->fresh()->total, 2);
    }

    private function payStatus(int $id): string
    {
        return DB::table('salaries')->where('id', $id)->value('payment_status');
    }

    private function unapprove(array $ids, ?string $note)
    {
        return $this->post('/salariesDeleteMultiple', ['action_type' => 'unapprove', 'salary' => $ids, 'unapprove_note' => $note]);
    }

    public function test_finance_manager_unapproves_one_guard_with_a_note(): void
    {
        $this->unapprove([$this->a], 'Wrong account number')->assertSessionHas('success');

        // Only Kofi: pending again, his money back on the account and free in the payment.
        $this->assertSame('pending', $this->payStatus($this->a));
        $this->assertSame('approved', $this->payStatus($this->b));
        $this->assertSame(18800.0, $this->balance());
        $this->assertEqualsWithDelta(1200, (float) DB::table('payment_run_funds')->value('used'), 0.001);
        $this->assertSame(0, DB::table('salary_payments')->where('salary_id', $this->a)->count());

        $u = DB::table('salary_unapprovals')->sole();
        $this->assertSame([$this->a, (int) $this->run->id, $this->fm->id, $this->fm->id, 'Wrong account number'],
            [(int) $u->salary_id, (int) $u->payment_run_id, (int) $u->unapproved_by, (int) $u->approved_by, $u->note]);
        $this->assertEqualsWithDelta(1500, (float) $u->amount, 0.001);
        $this->assertNotNull($u->approved_on);
        $this->assertTrue(DB::table('bank_transactions')->where('narration', 'like', '%Kofi Mensah%Wrong account number%')->exists());
    }

    public function test_a_note_is_required(): void
    {
        foreach ([null, '', '   ', 'no'] as $note) {
            $this->unapprove([$this->a], $note)->assertSessionHas('error', fn ($m) => str_contains($m, 'note'));
        }
        $this->unapprove([$this->a], str_repeat('x', 256))->assertSessionHas('error', fn ($m) => str_contains($m, 'too long'));

        $this->assertSame('approved', $this->payStatus($this->a));
        $this->assertSame(17300.0, $this->balance());
        $this->assertSame(0, DB::table('salary_unapprovals')->count());
    }

    public function test_nobody_but_a_finance_manager_unapproves(): void
    {
        // A Director approves pay lists; the invoice officer edits payroll, and is even given "Pay out" here.
        $invoice = $this->user(Role::INVOICE_OFFICER, Department::ACCOUNTS);
        \App\Models\UserPermission::create(['user_id' => $invoice->id, 'effect' => 'allow', 'scope' => 'all',
            'permission_id' => \App\Models\Permission::where('key', 'payroll.pay')->value('id')]);
        \App\Support\Access\Access::flush();
        $this->assertTrue($invoice->canDo('payroll.pay'));

        $director = $this->user(Role::DIRECTOR, Department::ACCOUNTS);
        $this->assertFalse(SalaryUnapproval::allowed($director));
        $this->actingAs($director);
        $this->unapprove([$this->a], 'Wrong account number');
        $this->assertSame('approved', $this->payStatus($this->a));

        $this->actingAs($invoice);
        $this->unapprove([$this->a], 'Wrong account number')->assertSessionHas('error', 'Only a Finance Manager can unapprove salaries.');
        $this->get(route('salaries.bankMonth', [$this->gcb->id, '2026-12-01']))->assertOk()->assertDontSee('unapproveNote');
        $this->assertSame('approved', $this->payStatus($this->a));
    }

    public function test_unapproved_after_the_payment_is_closed_and_paid_in_the_next_one(): void
    {
        $this->post(route('salary-payments.close', $this->run->id), ['bank_reported' => 2700])->assertSessionHasNoErrors();
        $this->unapprove([$this->a], 'Bank returned the money')
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'stays closed') && str_contains($m, '1,500.00'));

        // His money is back and free; the payment stays closed, balanced, with nothing left in it.
        $this->assertSame('pending', $this->payStatus($this->a));
        $this->assertSame(18800.0, $this->balance());
        $this->assertSame(18800.0, SalaryFunding::free($this->gcb->fresh()));
        $run = DB::table('payment_runs')->find($this->run->id);
        $this->assertSame('closed', $run->status);
        $this->assertSame([1200.0, 0.0], [SalaryFunding::paid($run), SalaryFunding::left($run)]);
        $this->assertEqualsWithDelta(1800, (float) $run->returned, 0.001);   // 300 at close + 1,500 now
        $this->assertTrue((bool) DB::table('salary_unapprovals')->sole()->after_close);
        // The bank statement still agrees: it was right when the payment closed.
        $this->assertEqualsWithDelta(0, SalaryFunding::card($run)['bank_diff'], 0.001);
        $r = PaymentRuns::report('2026-12-01');
        $this->assertEqualsWithDelta(1500, $r['totals']['outstanding'], 0.001);
        $this->assertEqualsWithDelta(1500, $r['breakdown']['not_paid'], 0.001);
        $this->assertEqualsWithDelta(0, $r['breakdown']['other'], 0.001);
        $this->get(route('salary-payments.index', ['month' => '2026-12']))->assertOk()
            ->assertSee('Bank returned the money')->assertSee('incl. 1,500.00 unapproved after closing');

        // Paid again, from a new payment.
        $this->fund(1500);
        $new = DB::table('payment_runs')->where('status', 'open')->sole();
        $this->assertSame([], PayList::save([$this->a])['problems']);
        PayList::confirm($new, [$this->a]);
        $this->assertSame(1, PayList::approve($new, [$this->a])['approved']);
        $this->assertSame(17300.0, $this->balance());
        $this->assertEqualsWithDelta(0, PaymentRuns::report('2026-12-01')['totals']['outstanding'], 0.001);
        $this->assertSame([1200.0, 1500.0], [SalaryFunding::paid($run), SalaryFunding::paid($new)]);
    }

    public function test_closed_payment_approved_beyond_its_funds(): void
    {
        // Paid 2,700 out of 2,000 reserved.
        DB::table('payment_run_funds')->update(['amount' => 2000]);
        $this->post(route('salary-payments.close', $this->run->id));
        $this->unapprove([$this->a, $this->b], 'Both paid by mistake')->assertSessionHas('success');
        $this->assertSame(20000.0, $this->balance());
        $f = DB::table('payment_run_funds')->sole();
        $this->assertEqualsWithDelta(0, (float) $f->used, 0.001);
        $this->assertEqualsWithDelta(2000, (float) $f->returned, 0.001);
        $this->assertSame(0.0, SalaryFunding::left($this->run));
    }

    public function test_closed_payment_whose_money_left_at_funding(): void
    {
        // The old way (reserve = false): the whole 3,000 left GCB at funding.
        $this->unapprove([$this->a, $this->b], 'Start from clean');
        DB::table('payment_run_funds')->delete();
        $expense = \App\Models\Expense::query()->first();
        $payment = DB::table('account_payments')->value('id');
        $expense->update(['amount' => 2700]);
        DB::table('payment_run_funds')->insert(['payment_run_id' => $this->run->id, 'kind' => 'fund', 'reserve' => false, 'bank_id' => $this->gcb->id,
            'method' => 'transfer', 'amount' => 3000, 'returned' => 300, 'account_payment_id' => $payment, 'expense_id' => $expense->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->gcb->forceFill(['total' => 17300])->save();
        PaymentRuns::recordSalary(\App\Models\Salary::find($this->a));
        DB::table('salaries')->where('id', $this->a)->update(['payment_status' => 'approved']);
        DB::table('payment_runs')->update(['status' => 'closed']);

        $this->unapprove([$this->a], 'Bank returned the money')->assertSessionHas('success');
        $this->assertSame(18800.0, $this->balance());
        $this->assertEqualsWithDelta(1800, (float) DB::table('payment_run_funds')->value('returned'), 0.001);
        $this->assertEqualsWithDelta(1200, (float) $expense->fresh()->amount, 0.001);
    }

    public function test_the_pay_list_does_not_offer_it(): void
    {
        $this->get(route('pay-list.show', $this->run->id))->assertOk()->assertDontSee('napprove');
        $this->post(route('pay-list.act', $this->run->id), ['act' => 'unapprove', 'ids' => [$this->a]])->assertSessionHasErrors('act');
        $this->assertSame('approved', $this->payStatus($this->a));
    }

    public function test_the_money_goes_back_only_once(): void
    {
        $this->unapprove([$this->a, $this->a], 'Wrong account number');
        $this->unapprove([$this->a], 'Pressed it twice')->assertSessionHas('error', fn ($m) => str_contains($m, 'skipped'));
        $this->assertSame(18800.0, $this->balance());
        $this->assertSame(1, DB::table('salary_unapprovals')->count());
    }

    public function test_a_guard_whose_account_is_closed_stays_approved(): void
    {
        $this->gcb->forceFill(['is_active' => false])->save();
        $this->unapprove([$this->a], 'Wrong account number')->assertSessionHas('error', fn ($m) => str_contains($m, 'GCB is closed'));
        $this->assertSame('approved', $this->payStatus($this->a));
        $this->assertSame(1, DB::table('salary_payments')->where('salary_id', $this->a)->count());
        $this->assertSame(0, DB::table('salary_unapprovals')->count());
    }

    public function test_the_guard_can_be_approved_again_and_the_history_stays(): void
    {
        $this->unapprove([$this->a], 'Wrong account number');
        $this->assertSame(1, PayList::save([$this->a])['saved']);
        PayList::confirm($this->run, [$this->a]);
        $this->assertSame(1, PayList::approve($this->run, [$this->a])['approved']);
        $this->assertSame(17300.0, $this->balance());

        $this->unapprove([$this->a], 'Absent days not deducted');
        $this->assertSame(['Wrong account number', 'Absent days not deducted'], DB::table('salary_unapprovals')->orderBy('id')->pluck('note')->all());
        $this->assertSame('Absent days not deducted', SalaryUnapproval::latest([$this->a])[$this->a]->note);
    }

    public function test_the_screens_offer_it_and_show_the_note(): void
    {
        $bank = route('salaries.bankMonth', [$this->gcb->id, '2026-12-01']);
        $this->get($bank)->assertOk()->assertSee('unapproveNote');
        $this->from($bank)->post('/salariesDeleteMultiple', ['action_type' => 'unapprove', 'salary' => [$this->a], 'unapprove_note' => 'Wrong <b>account</b>'])
            ->assertRedirect($bank)->assertSessionHas('success');
        $this->get(route('salary-payments.index', ['month' => '2026-12']))->assertOk()->assertSee('Wrong <b>account</b>');

        $rows = $this->getJson(route('salaries.bankMonthData', [$this->gcb->id, '2026-12-01']))->assertOk()->json('data');
        $cell = collect($rows)->first(fn ($r) => str_contains($r[6], 'KOFI'))[4];
        $this->assertStringContainsString('Wrong &lt;b&gt;account&lt;/b&gt;', $cell);

        // The Client page: the button, then the note on the guard who is pending again.
        $client = DB::table('clients')->insertGetId(['name' => 'Harbour', 'field_id' => $this->tema->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('salaries')->update(['client_id' => $client]);
        $this->get('/salariesClientMonth/' . $client . '/2026-12-01')->assertOk()->assertSee('unapproveNote')->assertSee('Wrong <b>account</b>');
    }

    private function closeAndAdd(string $name, float $net): int
    {
        $this->post(route('salary-payments.close', $this->run->id), ['bank_reported' => 2700])->assertSessionHasNoErrors();

        return $this->salary($name, $net);
    }

    private function replace(int $out, int $in, ?string $note = 'Portal paid Ama, not Kofi')
    {
        return $this->post(route('salary-payments.replace.store', $this->run->id), ['out_salary' => $out, 'in_salary' => $in, 'note' => $note]);
    }

    public function test_replace_a_guard_in_a_closed_payment(): void
    {
        $ama = $this->closeAndAdd('Ama Serwaa', 1300);
        $this->get(route('salary-payments.index', ['month' => '2026-12']))->assertSee(route('salary-payments.replace', $this->run->id));
        $this->get(route('salary-payments.replace', $this->run->id))->assertOk()->assertSee('Kofi Mensah')->assertSee('Ama Serwaa');

        $this->replace($this->a, $ama)->assertSessionHas('success', fn ($m) => str_contains($m, '200.00 less'));
        $this->assertSame(['pending', 'approved', 'approved'], [$this->payStatus($this->a), $this->payStatus($ama), $this->payStatus($this->b)]);
        $this->assertSame(17500.0, $this->balance());                  // 1,500 back, 1,300 out
        $this->assertSame(17500.0, SalaryFunding::free($this->gcb->fresh()));
        $run = DB::table('payment_runs')->find($this->run->id);
        $this->assertSame('closed', $run->status);
        $this->assertSame([2500.0, 0.0], [SalaryFunding::paid($run), SalaryFunding::left($run)]);
        $this->assertEqualsWithDelta(500, (float) $run->returned, 0.001);
        $this->assertSame($ama, (int) DB::table('salary_payments')->where('payment_run_id', $run->id)->where('source', 'replace')->value('salary_id'));
        $u = DB::table('salary_unapprovals')->sole();
        $this->assertSame([$ama, 1300.0], [(int) $u->replaced_by, (float) $u->replaced_amount]);
        // The statement the bank gave at close stays checked against what is paid now.
        $this->assertEqualsWithDelta(200, SalaryFunding::card($run)['bank_diff'], 0.001);
        $r = PaymentRuns::report('2026-12-01');
        $this->assertEqualsWithDelta(1500, $r['totals']['outstanding'], 0.001);
        $this->assertEqualsWithDelta(0, $r['breakdown']['other'], 0.001);
        $this->get(route('salary-payments.index', ['month' => '2026-12']))->assertSee('replaced by Ama Serwaa');
        $this->get(route('salary-payments.replace', $this->run->id))->assertSee('Replaced in this payment')->assertSee('Portal paid Ama, not Kofi');
    }

    public function test_replacement_accepts_a_maximum_length_note_in_the_bank_narration(): void
    {
        $ama = $this->closeAndAdd('Ama Serwaa', 1300);
        $note = str_repeat('x', SalaryUnapproval::MAX_NOTE);

        $this->replace($this->a, $ama, $note)->assertSessionHas('success');

        $this->assertSame($note, DB::table('salary_unapprovals')->value('note'));
    }

    public function test_replace_with_someone_paid_more_uses_what_was_released(): void
    {
        $ama = $this->closeAndAdd('Ama Serwaa', 1700);
        $this->replace($this->a, $ama)->assertSessionHas('success', fn ($m) => str_contains($m, '200.00 more'));
        $this->assertSame(17100.0, $this->balance());
        $run = DB::table('payment_runs')->find($this->run->id);
        $this->assertSame([2900.0, 0.0], [SalaryFunding::paid($run), SalaryFunding::left($run)]);
        $this->assertEqualsWithDelta(100, (float) $run->returned, 0.001);
    }

    public function test_replace_is_refused_when_it_does_not_fit(): void
    {
        $this->assertSame(PaymentRuns::label($this->run) . ' is still open: take the guard off its pay list (Remove from list) and tick the right one instead.',
            SalaryReplacement::runProblem($this->run));
        $momo = $this->closeAndAdd('Esi MoMo', 900);
        DB::table('salaries')->where('id', $momo)->update(['payment_type' => 'Cash', 'bank_id' => null]);
        $nov = $this->salary('Kwame Nov', 1000);
        DB::table('salaries')->where('id', $nov)->update(['salary_month' => '2026-11-01']);
        $ama = $this->salary('Ama Serwaa', 1300);

        $this->replace($this->a, $momo)->assertSessionHasErrors('in_salary');
        $this->replace($this->a, $nov)->assertSessionHasErrors('in_salary');
        $this->replace($this->a, $this->b)->assertSessionHasErrors('in_salary');      // already paid
        $this->replace($ama, $this->a)->assertSessionHasErrors('out_salary');         // not approved
        $this->replace($this->a, $ama, 'no')->assertSessionHasErrors('note');
        $director = $this->user(Role::DIRECTOR, Department::ACCOUNTS);
        $this->actingAs($director)->replace($this->a, $ama)->assertForbidden();
        $this->get(route('salary-payments.replace', $this->run->id))->assertForbidden();
        $this->assertSame(['approved', 'pending'], [$this->payStatus($this->a), $this->payStatus($ama)]);
        $this->assertSame(0, DB::table('salary_unapprovals')->count());
    }
}

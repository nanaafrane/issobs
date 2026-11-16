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

/** Pay list: save on the salary pages, confirm and approve on the list (Finance Manager / Director). */
class PayListTest extends TestCase
{
    use RefreshDatabase;

    private User $fm;
    private User $officer;
    private User $director;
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
        $this->officer = User::factory()->create(['department_id' => $dept->id, 'role_id' => Role::create(['name' => 'Officer', 'department_id' => $dept->id])->id, 'name' => 'Acc Officer']);
        $this->director = User::factory()->create(['department_id' => Department::create(['name' => 'Administration'])->id, 'role_id' => Role::create(['name' => 'Director', 'department_id' => $dept->id])->id, 'name' => 'The Director']);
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

    private function ids(array $names): array
    {
        return array_map(fn ($n) => $this->s[$n]->id, $names);
    }

    private function save(User $who, array $names, array $extra = [])
    {
        return $this->actingAs($who)->post('/salariesDeleteMultiple', $extra + ['action_type' => 'save', 'salary' => $this->ids($names)]);
    }

    private function act(User $who, string $act, array $names, array $extra = [])
    {
        $run = SalaryFunding::openRun('2026-11-01', 'bank');

        return $this->actingAs($who)->post(route('pay-list.act', $run->id), $extra + ['act' => $act, 'ids' => $this->ids($names)]);
    }

    public function test_accounts_saves_and_a_finance_manager_or_director_confirms_and_approves(): void
    {
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'method' => 'cheque', 'reference' => '1', 'amount' => 3000]]);

        // Approving straight from the Bank page is gone.
        $this->actingAs($this->fm)->post('/salariesDeleteMultiple', ['action_type' => 'approve', 'salary' => $this->ids(['ama'])])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Salaries are approved on the pay list'));

        // An Accounts officer saves; the page then tags them and leaves them out of the live total.
        $this->save($this->officer, ['ama', 'kofi'])->assertSessionHas('success', fn ($m) => str_contains($m, '2 salaries (GH₵ 2,700.00) saved to the pay list of November · Payment 1 · Bank'));
        $this->assertSame('pending', $this->s['ama']->fresh()->payment_status);
        $this->actingAs($this->officer)->get('/salariesBankMonth/' . $this->gcb->id . '/2026-11-01')->assertOk()
            ->assertSee('data-list="saved"', false)->assertSee('On pay list');
        $this->save($this->officer, ['ama'])->assertSessionHas('error', fn ($m) => str_contains($m, 'already on the list'));

        // The officer cannot confirm; the Finance Manager confirms, the Director approves.
        $this->act($this->officer, 'confirm', ['ama', 'kofi'])->assertForbidden();
        $this->act($this->fm, 'confirm', ['ama', 'kofi'])->assertSessionHas('success', fn ($m) => str_starts_with($m, '2 confirmed'));
        $run = SalaryFunding::openRun('2026-11-01', 'bank');
        $this->actingAs($this->director)->get(route('pay-list.show', $run->id))->assertOk()
            ->assertSee('Pay list · November · Payment 1 · Bank')->assertSee('Confirmed 2')->assertSee('id="plGo"', false);
        $this->act($this->director, 'approve', ['ama', 'kofi'])->assertSessionHas('success', fn ($m) => str_contains($m, '2 approved and paid in November · Payment 1 · Bank') && str_contains($m, '(GH₵ 2,700.00)'));
        $this->assertSame(['approved', 'approved'], [$this->s['ama']->fresh()->payment_status, $this->s['kofi']->fresh()->payment_status]);
        $this->assertSame([2700.0, 300.0], [SalaryFunding::paid($run), SalaryFunding::left($run)]);
        $this->assertSame(2, DB::table('salary_payments')->where('payment_run_id', $run->id)->count());
        $this->assertSame($this->director->id, (int) DB::table('salary_pay_list')->where('salary_id', $this->s['ama']->id)->value('approved_by'));
    }

    public function test_saving_beyond_the_funds_needs_a_finance_manager_or_director_with_a_reason(): void
    {
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'method' => 'cheque', 'reference' => '1', 'amount' => 2000]]);
        $this->save($this->officer, ['ama', 'kofi'], ['override_reason' => 'Officer tries'])->assertSessionHas('error', fn ($m) => str_contains($m, 'GH₵ 700.00 more than the GH₵ 2,000.00 still free'));
        $this->assertSame(0, DB::table('salary_pay_list')->count());
        $this->save($this->fm, ['ama', 'kofi'], ['override_reason' => 'Second cheque on its way'])->assertSessionHas('success');
        $this->assertSame(2, DB::table('salary_pay_list')->where('status', 'saved')->count());
        $this->assertSame('Second cheque on its way', DB::table('payment_run_overrides')->value('reason'));
    }

    public function test_remove_and_add_back(): void
    {
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'method' => 'cheque', 'reference' => '1', 'amount' => 3000]]);
        $this->save($this->officer, ['ama', 'kofi']);
        $this->act($this->fm, 'remove', ['kofi'])->assertSessionHas('success', fn ($m) => str_starts_with($m, '1 taken off the pay list'));
        $run = SalaryFunding::openRun('2026-11-01', 'bank');
        $this->actingAs($this->fm)->get(route('pay-list.show', $run->id))->assertSee('Removed today (1)')->assertSee('KOFI');
        $this->actingAs($this->fm)->get('/salariesBankMonth/' . $this->gcb->id . '/2026-11-01')
            ->assertSee('value="' . $this->s['kofi']->id . '" data-net="1200" data-channel="bank" data-status="pending" data-list=""', false);
        $this->act($this->fm, 'add_back', ['kofi'])->assertSessionHas('success', '1 added back to the pay list.');
        $this->assertSame('saved', DB::table('salary_pay_list')->where('salary_id', $this->s['kofi']->id)->value('status'));
    }

    public function test_a_salary_changed_after_confirming_goes_back_to_saved(): void
    {
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'method' => 'cheque', 'reference' => '1', 'amount' => 3000]]);
        $this->save($this->fm, ['ama', 'kofi']);
        $this->act($this->fm, 'confirm', ['ama', 'kofi']);
        $this->s['kofi']->forceFill(['net_salary' => 1250])->save();   // edited after confirming

        $this->act($this->fm, 'approve', ['ama', 'kofi'])->assertSessionHas('success', fn ($m) => str_contains($m, '1 approved')
            && str_contains($m, 'Changed since confirmed, so back to Saved: KOFI (1,200.00 → 1,250.00)'));
        $this->assertSame(['approved', 'pending'], [$this->s['ama']->fresh()->payment_status, $this->s['kofi']->fresh()->payment_status]);
        $this->assertSame('saved', DB::table('salary_pay_list')->where('salary_id', $this->s['kofi']->id)->value('status'));
    }

    public function test_holding_a_salary_takes_it_off_the_list(): void
    {
        $this->fund('bank', [['bank_id' => $this->gcb->id, 'method' => 'cheque', 'reference' => '1', 'amount' => 3000]]);
        $this->save($this->fm, ['ama']);
        $this->actingAs($this->fm)->post('/salariesDeleteMultiple', ['action_type' => 'hold', 'salary' => $this->ids(['ama']), 'hold_reason' => [$this->s['ama']->id => 'Query']]);
        $this->assertSame(['hold', 'removed'], [$this->s['ama']->fresh()->payment_status, DB::table('salary_pay_list')->where('salary_id', $this->s['ama']->id)->value('status')]);
    }

    public function test_fund_salaries_is_a_tab_of_make_a_payment(): void
    {
        $this->actingAs($this->fm)->get(route('money.payments.create'))->assertOk()
            ->assertSee('href="' . route('salary-funding.create') . '"', false)->assertSee('Fund salaries');
        $this->actingAs($this->fm)->get(route('money.payments.create', ['for' => 'salaries', 'month' => '2026-11']))
            ->assertRedirect(route('salary-funding.create', ['month' => '2026-11']));
        $this->actingAs($this->fm)->get(route('salary-funding.create'))->assertOk()
            ->assertSee('Pay approved expenses')->assertSee('<span class="btn btn-primary">Fund salaries</span>', false);
        $nav = file_get_contents(resource_path('views/partials/bank_side_nav.blade.php'));
        $this->assertStringNotContainsString("route('salary-funding.create')", $nav);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Client;
use App\Models\Department;
use App\Models\employee;
use App\Models\Role;
use App\Models\Salary;
use App\Models\User;
use App\Support\Access\Access;
use App\Support\PayList;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Bank / Cash month salary tables and the pay list, served a page at a time (ServerTable):
 * paging, search, chips and sorting on the server; "ticks" lists every matching row so the
 * page keeps ticks across pages and searches. The pay list groups saved / confirmed by bank and MoMo.
 */
class SalaryServerTablesTest extends TestCase
{
    use RefreshDatabase;

    private User $fin;
    private Bank $gcb;
    private Bank $eco;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-20 10:00:00');
        DB::table('fields')->insert([['id' => 1, 'name' => 'Accra'], ['id' => 2, 'name' => 'Kumasi']]);
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        $this->fin = User::create(['name' => 'Finance', 'email' => 'fin@example.test', 'password' => Hash::make('x'), 'field_id' => 1,
            'department_id' => Department::idOf(Department::ACCOUNTS), 'role_id' => Role::idOf(Role::FINANCE_MANAGER)]);
        Access::flush();
        $this->gcb = Bank::forceCreate(['name' => 'GCB Bank', 'branch' => 'x', 'acc_number' => '1', 'total' => 0, 'user_id' => $this->fin->id]);
        $this->eco = Bank::forceCreate(['name' => 'Ecobank', 'branch' => 'x', 'acc_number' => '2', 'total' => 0, 'user_id' => $this->fin->id]);
        $client = Client::forceCreate(['name' => 'Site', 'business_name' => 'Site', 'phone_number' => '0', 'address' => 'x',
            'field_id' => 1, 'user_id' => $this->fin->id, 'status' => 'Active', 'ho_status' => 'approved']);

        foreach (range(1, 30) as $i) {
            $e = new employee();
            $e->forceFill(['name' => sprintf('Guard %02d', $i) . ($i <= 3 ? ' Mensah' : ''), 'client_id' => $client->id, 'status' => 'Active', 'field_id' => 1, 'user_id' => $this->fin->id])->save();
            $bank = $i <= 20;
            $s = new Salary();
            $s->forceFill(['salary_month' => '2026-12-01', 'employee_id' => $e->id, 'field_id' => $i > 25 ? 2 : 1, 'client_id' => $client->id, 'location' => 'x',
                'payment_type' => $bank ? 'Bank' : 'Cash', 'bank_id' => $bank ? ($i <= 12 ? $this->gcb->id : $this->eco->id) : null, 'account_number' => $bank ? 'A' . $i : null,
                'payment_status' => 'pending', 'basic_salary' => 1000 + $i, 'gross_salary' => 1000 + $i, 'total_deductions' => 0, 'net_salary' => 1000 + $i,
                'pay_priority' => $i === 5 ? 2 : 0, 'user_id' => $this->fin->id])->saveQuietly();
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function params(array $over = []): array
    {
        $cols = [];
        foreach (range(0, 22) as $i) {
            $cols[$i] = ['searchable' => in_array($i, [0, 1, 22], true) ? 'false' : 'true', 'search' => ['value' => '', 'regex' => 'false']];
        }

        return array_replace_recursive(['draw' => 1, 'start' => 0, 'length' => 5, 'search' => ['value' => ''], 'columns' => $cols,
            'order' => [['column' => 2, 'dir' => 'desc']]], $over);
    }

    public function test_bank_month_pages_searches_and_lists_every_match_for_ticks(): void
    {
        $url = route('salaries.bankMonthData', [$this->gcb->id, '2026-12-01']);
        $this->actingAs($this->fin)->get(route('salaries.bankMonth', [$this->gcb->id, '2026-12-01']))->assertOk()->assertSee('salaryMonthForm', false);

        $j = $this->getJson($url . '?' . http_build_query($this->params()))->assertOk()->json();
        $this->assertSame(12, $j['recordsTotal']);
        $this->assertCount(5, $j['data']);                 // one page
        $this->assertCount(12, $j['ticks']);               // but every row, for "tick all" / Fill to funds
        $this->assertStringContainsString('GUARD 05', $j['data'][0][6]);   // PAY desc: "pay first" on top
        $this->assertSame(['id', 'net', 'channel', 'status', 'list'], array_keys($j['ticks'][0]));

        // Page 2, and a name search across all pages.
        $j = $this->getJson($url . '?' . http_build_query($this->params(['start' => 10])))->json();
        $this->assertCount(2, $j['data']);
        $j = $this->getJson($url . '?' . http_build_query($this->params(['search' => ['value' => 'mensah']])))->json();
        $this->assertSame(3, $j['recordsFiltered']);
        $this->assertCount(3, $j['ticks']);

        // The PAY chip (column regex) and sorting by net.
        $j = $this->getJson($url . '?' . http_build_query($this->params(['columns' => [2 => ['search' => ['value' => '^pay-urgent$', 'regex' => 'true']]]])))->json();
        $this->assertSame(1, $j['recordsFiltered']);
        $j = $this->getJson($url . '?' . http_build_query($this->params(['order' => [['column' => 17, 'dir' => 'asc']]])))->json();
        $this->assertSame('1,001.00', $j['data'][0][17]);

        // Excel: every match, not one page.
        $csv = $this->get($url . '?' . http_build_query($this->params(['export' => 'csv'])))->assertOk()->streamedContent();
        $this->assertSame(13, count(array_filter(explode("\n", $csv))));   // heading + 12
    }

    /** Ticks come in one field ("12,15,19"): PHP drops form fields after the 1,000th. */
    public function test_ticks_sent_in_one_field_are_all_saved_and_confirmed(): void
    {
        $ids = Salary::where('payment_type', 'Bank')->pluck('id')->all();
        $this->actingAs($this->fin)->post('/salariesDeleteMultiple', ['action_type' => 'save', 'salary' => [implode(',', $ids)], 'override_reason' => 'Test: no funds yet'])
            ->assertSessionHas('success');
        $this->assertSame(20, DB::table('salary_pay_list')->where('status', 'saved')->count());

        $run = DB::table('salary_pay_list')->value('payment_run_id');
        $this->post(route('pay-list.act', $run), ['act' => 'confirm', 'ids' => [implode(',', $ids)]])->assertSessionHasNoErrors();
        $this->assertSame(20, DB::table('salary_pay_list')->where('status', 'confirmed')->count());
        $this->post(route('pay-list.act', $run), ['act' => 'confirm', 'ids' => ['']])->assertSessionHasErrors('ids');
        $this->assertSame([12, 15, 19], \App\Support\ServerTable::ids(['12,15', 'x', '15', '19', '-3']));
    }

    /** What the page sends (partials/dt_compact, full: true): only the columns in use. */
    public function test_bank_month_answers_the_compact_request_the_page_sends(): void
    {
        $url = route('salaries.bankMonthData', [$this->gcb->id, '2026-12-01']);
        $this->actingAs($this->fin)->get(route('salaries.bankMonth', [$this->gcb->id, '2026-12-01']))->assertOk()
            ->assertSee('DtCompact.ajax({ url: salaryDataUrl, full: true })', false);
        $ask = fn (array $q) => $this->getJson($url . '?' . http_build_query(['draw' => 1, 'start' => 0, 'length' => 5] + $q))->assertOk()->json('recordsFiltered');

        $this->assertSame(12, $ask([]));
        $this->assertSame(1, $ask(['columns' => [2 => ['search' => ['value' => '^pay-urgent$', 'regex' => 'true']]]]));
        $this->assertSame(1, $ask(['columns' => [6 => ['columnControl' => ['search' => ['value' => 'guard 04', 'logic' => 'equal', 'type' => 'text']]]]]));
        // The search box still looks in every column when one column has a filter of its own.
        $this->assertSame(3, $ask(['search' => ['value' => 'mensah'], 'columns' => [2 => ['search' => ['value' => '^pay-normal$', 'regex' => 'true']]]]));
    }

    public function test_cash_month_table_and_ticked_rows_from_every_page_are_saved(): void
    {
        $url = route('salaries.cashMonthData', [1, '2026-12-01']);
        $cols = $this->params()['columns'];
        unset($cols[20], $cols[21], $cols[22]);
        $j = $this->actingAs($this->fin)->getJson($url . '?' . http_build_query($this->params(['columns' => $cols, 'length' => 2])))->assertOk()->json();
        $this->assertSame(5, $j['recordsTotal']);   // 21..25 in Accra (26..30 are Kumasi)
        $this->assertCount(20, $j['data'][0]);

        // What the page posts: the kept ticks (ids from page 1 and page 3).
        $ids = collect($j['ticks'])->pluck('id')->only([0, 4])->values()->all();
        $this->post('/salariesDeleteMultiple', ['action_type' => 'save', 'salary' => $ids, 'override_reason' => 'Test: no funds yet'])->assertRedirect();
        $this->assertSame(2, DB::table('salary_pay_list')->whereIn('salary_id', $ids)->where('status', 'saved')->count());
    }

    public function test_pay_list_groups_by_bank_and_momo_and_serves_pages(): void
    {
        $this->actingAs($this->fin);
        PayList::save(Salary::pluck('id')->all(), 'Test: no funds yet');
        $run = DB::table('payment_runs')->where('channel', 'bank')->first() ?? DB::table('payment_runs')->first();
        $bankRun = DB::table('salary_pay_list')->join('salaries', 'salaries.id', '=', 'salary_pay_list.salary_id')
            ->where('salaries.payment_type', 'Bank')->value('payment_run_id');
        $momoRun = DB::table('salary_pay_list')->join('salaries', 'salaries.id', '=', 'salary_pay_list.salary_id')
            ->where('salaries.payment_type', 'Cash')->value('payment_run_id');
        PayList::confirm(DB::table('payment_runs')->find($bankRun), Salary::where('bank_id', $this->eco->id)->pluck('id')->all());

        $this->get(route('pay-list.show', $bankRun))->assertOk()
            ->assertSee('Bank · by bank')->assertSee('GCB Bank')->assertSee('Ecobank')->assertSee('data-group="bank-' . $this->eco->id . '"', false);
        $this->get(route('pay-list.show', $momoRun))->assertOk()->assertSee('MoMo · by field office')->assertSee('Kumasi');

        $base = ['draw' => 1, 'start' => 0, 'length' => 5, 'search' => ['value' => ''], 'order' => [],
            'columns' => array_map(fn ($i) => ['searchable' => $i === 0 ? 'false' : 'true', 'search' => ['value' => '']], range(0, 8))];
        $j = $this->getJson(route('pay-list.data', $bankRun) . '?' . http_build_query($base))->assertOk()->json();
        $this->assertSame(20, $j['recordsTotal']);
        $this->assertCount(5, $j['data']);
        $this->assertCount(20, $j['ticks']);
        $j = $this->getJson(route('pay-list.data', $bankRun) . '?' . http_build_query($base + ['group' => 'bank-' . $this->eco->id]))->json();
        $this->assertSame(8, $j['recordsFiltered']);
        $this->assertSame(['confirmed'], collect($j['ticks'])->pluck('status')->unique()->values()->all());
        $j = $this->getJson(route('pay-list.data', $bankRun) . '?' . http_build_query($base + ['status' => 'saved']))->json();
        $this->assertSame(12, $j['recordsFiltered']);

        // Confirm ticks from every page at once.
        $this->post(route('pay-list.act', $bankRun), ['act' => 'confirm', 'ids' => collect($j['ticks'])->pluck('id')->all()])->assertRedirect();
        $this->assertSame(20, DB::table('salary_pay_list')->where('payment_run_id', $bankRun)->where('status', 'confirmed')->count());
    }
}

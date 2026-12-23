<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Expense;
use App\Models\ExpenseType;
use App\Models\Role;
use App\Models\User;
use App\Support\Access\Access;
use App\Support\ExpenseTypeBook;
use App\Support\Offices;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Expenses: the overview (a card per type, a card per office with head office among them) and
 * the server-side entries table with its cards, filters, office limits and Excel file.
 */
class ExpenseScreensTest extends TestCase
{
    use RefreshDatabase;

    private User $fin;
    private User $branch;
    private ExpenseType $fuel;
    private ExpenseType $water;
    private ExpenseType $waterHo;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-31 10:00:00');   // the 31st: "2026-11" must still be November
        DB::table('fields')->insert([['id' => 1, 'name' => 'Accra', 'parent_field_id' => null], ['id' => 2, 'name' => 'Tema', 'parent_field_id' => null],
            ['id' => 3, 'name' => 'Kumasi', 'parent_field_id' => null], ['id' => 4, 'name' => 'Shai Hills', 'parent_field_id' => 2]]);
        Offices::flush();
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        $user = fn ($name, $field, $dept, $role) => User::create(['name' => $name, 'email' => "$name@example.test", 'password' => Hash::make('x'),
            'field_id' => $field, 'department_id' => Department::idOf($dept), 'role_id' => Role::idOf($role)]);
        $this->fin = $user('Finance', 1, Department::ACCOUNTS, Role::FINANCE_MANAGER);
        $this->branch = $user('Ama', 2, Department::ADMINISTRATION, Role::MANAGER);
        Access::flush();

        $this->fuel = ExpenseType::create(['name' => 'Fuel', 'scope' => 'field']);
        $this->water = ExpenseType::create(['name' => 'Water', 'scope' => 'field']);
        $this->waterHo = ExpenseType::create(['name' => 'Water', 'scope' => 'corporate']);   // merged below, as the migration does

        $this->expense(1, $this->waterHo, 100, 'Dispenser bottles');
        $this->expense(2, $this->water, 50, 'Sachet water', ['status_2' => 'approved']);
        $this->expense(2, $this->fuel, 300, 'Patrol car', ['status_2' => 'approved', 'status_3' => 'approved']);
        $this->expense(4, $this->fuel, 200, 'Motorbike', ['status_2' => 'approved', 'status_3' => 'approved', 'payment_id' => 9]);
        $this->expense(3, $this->fuel, 999, 'Wrong entry', ['status_2' => 'rejected']);
        $this->expense(3, $this->fuel, 70, 'November fuel', ['expense_date' => '2026-11-15']);
        ExpenseTypeBook::mergeSameNames();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Offices::flush();
        parent::tearDown();
    }

    private function expense(int $field, ExpenseType $type, float $amount, string $text, array $more = []): Expense
    {
        $e = new Expense();
        $e->forceFill($more + ['field_id' => $field, 'expense_type_id' => $type->id, 'amount' => $amount, 'description' => $text,
            'expense_date' => '2026-12-31', 'user_1' => $this->fin->id, 'status_1' => 'approved', 'date_1' => now()])->save();

        return $e;
    }

    private function rows(User $as, array $query = [])
    {
        return $this->actingAs($as)->getJson(route('expense.data', $query + ['draw' => 3]))->assertOk();
    }

    private function texts($response): array
    {
        return collect($response->json('data'))->map(fn ($r) => trim(strip_tags($r['description'])))->sort()->values()->all();
    }

    public function test_overview_has_every_office_and_one_card_per_type_name(): void
    {
        $page = $this->actingAs($this->fin)->get('/expense')->assertOk()
            ->assertDontSee('Head Office (Accra)')
            ->assertSeeInOrder(['data-office="1"', 'data-office="2"', 'data-office="4"', 'data-office="3"'], false);
        $data = $page->viewData('data');

        $this->assertSame([['Fuel', 500.0, 2], ['Water', 150.0, 2]], array_map(fn ($t) => [$t['name'], $t['total'], $t['cnt']], $data['types']));
        $this->assertSame(650.0, $data['all']['total']);   // the rejected 999 is not spend
        $this->assertSame(['cnt' => 1, 'total' => 999.0], $data['status']['rejected']);
        $this->assertSame(350.0, $data['offices'][2]['total']);
        $this->assertSame(200.0, $data['offices'][4]['total']);   // Shai Hills has its own card
        $this->assertArrayNotHasKey(3, $data['offices']);
        $page->assertSee(e(route('expense.list', ['field' => 1, 'from' => '2026-12-01', 'to' => '2026-12-31'])), false);
    }

    public function test_a_month_opened_on_the_31st_is_that_month(): void
    {
        $page = $this->actingAs($this->fin)->get('/expense?from_month=2026-11&to_month=2026-11')->assertOk();

        $this->assertSame('2026-11-01', $page->viewData('from')->toDateString());
        $this->assertSame('2026-11-30', $page->viewData('to')->toDateString());
        $this->assertSame(70.0, $page->viewData('data')['all']['total']);
    }

    public function test_the_table_pages_searches_and_filters(): void
    {
        $r = $this->rows($this->fin, ['start' => 0, 'length' => 4]);
        $this->assertSame([3, 6, 6, 4], [$r->json('draw'), $r->json('recordsTotal'), $r->json('recordsFiltered'), count($r->json('data'))]);
        $this->assertCount(2, $this->rows($this->fin, ['start' => 4, 'length' => 4])->json('data'));

        $this->assertSame(['Patrol car'], $this->texts($this->rows($this->fin, ['search' => ['value' => 'tema fuel']])));
        $this->assertSame(['Motorbike'], $this->texts($this->rows($this->fin, ['search' => ['value' => '200.00']])));
        $this->assertSame([], $this->texts($this->rows($this->fin, ['search' => ['value' => '%']])));
        $this->assertSame(['Patrol car', 'Sachet water'], $this->texts($this->rows($this->fin, ['field' => 2])));
        $this->assertSame(['Dispenser bottles', 'Sachet water'], $this->texts($this->rows($this->fin, ['type' => $this->water->id])));   // merged
        $this->assertSame(['Motorbike', 'November fuel', 'Patrol car', 'Wrong entry'], $this->texts($this->rows($this->fin, ['type' => 'c' . $this->fuel->category_id])));
        $this->assertSame(['November fuel'], $this->texts($this->rows($this->fin, ['from' => '2026-11-01', 'to' => '2026-11-30'])));
        $this->assertSame(['Wrong entry'], $this->texts($this->rows($this->fin, ['columns' => [5 => ['search' => ['value' => '>500']]]])));
        if (DB::connection()->getDriverName() === 'mysql') {   // DATE_FORMAT: not in SQLite
            $this->assertSame(['November fuel'], $this->texts($this->rows($this->fin, ['columns' => [1 => ['search' => ['value' => '15 Nov 2026']]]])));
        }
        $this->assertSame('999.00', $this->rows($this->fin, ['order' => [['column' => 5, 'dir' => 'desc']]])->json('data.0.amount'));
    }

    public function test_status_cards_follow_the_other_filters_but_not_themselves(): void
    {
        foreach (['waiting' => ['Dispenser bottles', 'November fuel', 'Sachet water'], 'unpaid' => ['Patrol car'],
            'paid' => ['Motorbike'], 'rejected' => ['Wrong entry']] as $status => $expected) {
            $r = $this->rows($this->fin, ['status' => $status]);
            $this->assertSame($expected, $this->texts($r));
            $this->assertSame(['waiting' => 3, 'unpaid' => 1, 'paid' => 1, 'rejected' => 1], array_map(fn ($s) => $s['cnt'], $r->json('summary.status')));
        }
        foreach (Expense::all() as $e) {   // PHP and SQL agree
            $this->assertSame($e->statusKey(), Expense::whereKey($e->id)->selectRaw(Expense::STATUS_SQL . ' as k')->value('k'));
        }
        $s = $this->rows($this->fin, ['field' => 2, 'status' => 'unpaid'])->json('summary');
        $this->assertSame(1, $s['status']['waiting']['cnt']);
        $this->assertSame(100.0, (float) $s['status']['waiting']['total'] * 2);
        $this->assertSame([2], array_keys($s['offices']));   // the only office with an unpaid entry
    }

    public function test_a_branch_manager_sees_only_their_offices(): void
    {
        $this->assertSame(['Motorbike', 'Patrol car', 'Sachet water'], $this->texts($this->rows($this->branch)));
        $this->assertSame([], $this->texts($this->rows($this->branch, ['field' => 3])));
        $this->assertSame([2, 4], $this->actingAs($this->branch)->get('/expense')->assertOk()->viewData('offices')->pluck('id')->all());
        $this->actingAs($this->branch)->get('/expense/list')->assertOk()->assertDontSee('data-name="Kumasi"', false);
        \Maatwebsite\Excel\Facades\Excel::fake();
        $this->actingAs($this->branch)->get('/expense/export')->assertOk();
        \Maatwebsite\Excel\Facades\Excel::assertDownloaded('Expenses-20261231-100000.xlsx', fn ($x) => $x->query()->count() === 3);
    }

    public function test_old_links_open_the_table_with_their_filters(): void
    {
        $f = $this->actingAs($this->fin)->get('/expense/list?field_id=2&expense_type_id=' . $this->waterHo->id . '&from_month=2026-11&to_month=2026-11')
            ->assertOk()->viewData('filters');

        $this->assertSame(['field' => '2', 'type' => (string) $this->water->id, 'status' => '', 'from' => '2026-11-01', 'to' => '2026-11-30'], $f);
        $this->get('/expense/list?field[]=2&status=zzz&from=nonsense')->assertOk();
    }

    public function test_excel_has_every_matching_entry(): void
    {
        \Maatwebsite\Excel\Facades\Excel::fake();
        $this->actingAs($this->fin)->get('/expense/export?type=' . $this->fuel->id . '&from=2026-12-01&to=2026-12-31')->assertOk();
        \Maatwebsite\Excel\Facades\Excel::assertDownloaded('Expenses-20261231-100000.xlsx', fn ($x) => $x->query()->count() === 3);
    }

    public function test_text_is_escaped_and_head_office_approval_date_is_kept(): void
    {
        $e = $this->expense(1, $this->fuel, 5, '<script>x</script>', ['status_2' => 'approved']);
        $row = collect($this->rows($this->fin, ['search' => ['value' => 'script']])->json('data'))->first();
        $this->assertStringContainsString('&lt;script&gt;', $row['description']);
        $this->assertStringContainsString(route('expense.approve', $e), $row['action']);

        $this->actingAs($this->fin)->post(route('expense.approve', $e))->assertRedirect();
        $this->assertSame('approved', $e->fresh()->status_3);
        $this->assertNotNull($e->fresh()->date_3);
    }
}

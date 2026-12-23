<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Expense;
use App\Models\ExpenseType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserPermission;
use App\Support\Access\Access;
use App\Support\Approvals\ApprovalInbox;
use App\Support\Dashboards\AccountsDashboard;
use App\Support\Dashboards\DashboardContext;
use App\Support\ExpenseTypeBook;
use App\Support\Offices;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** The rules behind an expense: who may record, change and approve it, its source, its type, and what counts as cost. */
class ExpenseModelTest extends TestCase
{
    use RefreshDatabase;

    private User $fin;
    private User $tema;
    private User $kumasi;
    private ExpenseType $fuel;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-20 10:00:00');
        DB::table('fields')->insert([['id' => 1, 'name' => 'Accra', 'parent_field_id' => null], ['id' => 2, 'name' => 'Tema', 'parent_field_id' => null],
            ['id' => 3, 'name' => 'Kumasi', 'parent_field_id' => null], ['id' => 4, 'name' => 'Shai Hills', 'parent_field_id' => 2]]);
        Offices::flush();
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        Role::firstOrCreate(['name' => 'Field Manager']);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        $this->fin = $this->user('Finance', 1, Department::ACCOUNTS, Role::idOf(Role::FINANCE_MANAGER));
        $fieldManager = Role::where('name', 'Field Manager')->value('id');
        $this->tema = $this->user('Tema manager', 2, Department::ADMINISTRATION, $fieldManager);
        $this->kumasi = $this->user('Kumasi manager', 3, Department::ADMINISTRATION, $fieldManager);
        Access::flush();
        ApprovalInbox::flush();
        $this->fuel = ExpenseType::named('Fuel');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Offices::flush();
        parent::tearDown();
    }

    private function user(string $name, int $field, string $dept, int $role): User
    {
        return User::create(['name' => $name, 'email' => md5($name) . '@x.test', 'password' => Hash::make('x'), 'field_id' => $field,
            'department_id' => Department::idOf($dept), 'role_id' => $role]);
    }

    private function allow(User $user, string ...$keys): void
    {
        foreach ($keys as $key) {
            UserPermission::create(['user_id' => $user->id, 'permission_id' => Permission::where('key', $key)->value('id'), 'effect' => UserPermission::ALLOW, 'scope' => 'all']);
        }
        Access::flush();
        ApprovalInbox::flush();
    }

    private function expense(User $by, int $field, array $more = []): Expense
    {
        return Expense::create($more + ['description' => 'Diesel', 'amount' => 100, 'field_id' => $field, 'expense_type_id' => $this->fuel->id,
            'expense_date' => '2026-12-10', 'user_1' => $by->id, 'status_1' => 'approved', 'date_1' => now()]);
    }

    private function form(array $over = []): array
    {
        return $over + ['description' => 'Diesel', 'amount' => 80, 'expense_date' => '2026-12-10', 'field_id' => 2, 'expense_type_id' => $this->fuel->id, 'payee' => 'Shell', 'reference' => 'INV-7'];
    }

    private function waiting(User $user): array
    {
        return collect(ApprovalInbox::for($user)->summary(fresh: true)['items'])->where('type', 'expense')->where('count', '>', 0)->pluck('count', 'stage')->all();
    }

    public function test_expenses_are_recorded_only_for_the_offices_the_permission_covers(): void
    {
        $this->actingAs($this->tema)->post('/expense', $this->form(['field_id' => 3]))->assertSessionHasErrors('field_id');
        $this->assertSame(0, Expense::count());
        $this->post('/expense', $this->form(['field_id' => 4]))->assertSessionHasNoErrors();   // Shai Hills is under Tema
        $e = Expense::first();
        $this->assertSame(['Shell', 'INV-7', 4], [$e->payee, $e->reference, $e->field_id]);
        $this->get('/expense/create')->assertOk()->assertSee('Shai Hills')->assertDontSee('>Kumasi', false);

        $theirs = $this->expense($this->kumasi, 3);
        $this->get(route('expense.show', $theirs))->assertForbidden();
        $this->get(route('expense.edit', $theirs))->assertForbidden();
    }

    public function test_a_wrong_type_is_an_error_message_and_large_amounts_fit(): void
    {
        $this->actingAs($this->fin)->post('/expense', $this->form(['expense_type_id' => 9999]))->assertSessionHasErrors('expense_type_id');
        $this->post('/expense', $this->form(['amount' => 1250000.75]))->assertSessionHasNoErrors();
        $this->assertSame('1250000.75', number_format((float) Expense::first()->amount, 2, '.', ''));
        $this->get(route('expense.show', Expense::first()))->assertOk()->assertSee('1,250,000.75')->assertSee('Shell');
    }

    public function test_the_receipt_can_be_required_from_an_amount(): void
    {
        config(['expenses.receipt_required_from' => 500.0]);
        $this->actingAs($this->fin)->post('/expense', $this->form(['amount' => 500]))->assertSessionHasErrors('image');
        $this->post('/expense', $this->form(['amount' => 499]))->assertSessionHasNoErrors();
    }

    public function test_the_permission_decides_when_nobody_else_can(): void
    {
        $e = $this->expense($this->fin, 1);   // Accra: only Finance approves there
        $this->assertSame(['Branch review (no branch approver)' => 1], $this->waiting($this->fin));
        $this->actingAs($this->fin)->post(route('expense.approve', $e));
        $this->post(route('expense.approve', $e));
        $this->assertTrue($e->fresh()->isFullyApproved());
    }

    public function test_whoever_recorded_it_leaves_it_to_another_approver_when_there_is_one(): void
    {
        $second = $this->user('Second approver', 1, Department::ACCOUNTS, Role::idOf(Role::OFFICER));
        $this->allow($second, 'expenses.view', 'expenses.approve_ho');   // on the Access screen, whatever the role

        $e = $this->expense($this->fin, 1);
        $this->assertSame([], $this->waiting($this->fin));
        $this->actingAs($this->fin)->post(route('expense.approve', $e))->assertForbidden();
        $this->get(route('expense.show', $e))->assertOk()->assertSee('another approver decides it: Second approver');

        $this->actingAs($second)->post(route('expense.approve', $e))->assertRedirect();
        $this->assertSame(3, $e->fresh()->currentStage());
        // Both have now had a hand in it, so the permission decides again: never stuck.
        $this->assertSame(['Finance / H.O approval' => 1], $this->waiting($second));
        $this->post(route('expense.approve', $e))->assertRedirect();
        $this->assertTrue($e->fresh()->isFullyApproved());
    }

    public function test_a_branch_managers_own_entry_goes_to_finance(): void
    {
        $own = $this->expense($this->tema, 2);
        $other = $this->expense($this->fin, 2);
        $this->assertSame(['Branch review' => 1], $this->waiting($this->tema));
        $this->assertSame(['Branch review (no branch approver)' => 1], $this->waiting($this->fin), 'the one Tema recorded itself');

        $this->actingAs($this->tema)->post(route('expense.approve', $own))->assertForbidden();
        $this->post(route('expense.approve', $other))->assertRedirect();
        $this->actingAs($this->fin)->post(route('expense.approve', $own))->assertRedirect();
        $this->assertSame('approved', $own->fresh()->status_2);
    }

    public function test_changing_an_entry_counts_as_having_a_hand_in_it(): void
    {
        $this->allow($this->user('Second approver', 1, Department::ACCOUNTS, Role::idOf(Role::OFFICER)), 'expenses.approve_ho');
        $e = $this->expense($this->tema, 2, ['status_2' => 'approved', 'user_2' => $this->tema->id]);
        $this->actingAs($this->fin)->put(route('expense.update', $e), $this->form(['amount' => 5000]))->assertSessionHasNoErrors();
        $this->assertSame([$this->fin->id, null], [$e->fresh()->edited_by, $e->fresh()->status_2]);
        $this->post(route('expense.approve', $e))->assertForbidden();
    }

    public function test_a_rejection_says_why(): void
    {
        $e = $this->expense($this->fin, 2);
        $this->actingAs($this->tema)->post(route('expense.reject', $e))->assertSessionHas('error');
        $this->assertNull($e->fresh()->status_2);
        $this->post(route('expense.reject', $e), ['rejection_reason' => 'No receipt attached'])->assertSessionHas('success');
        $this->get(route('expense.show', $e))->assertSee('No receipt attached');
        $this->get('/approvals')->assertOk();
    }

    public function test_an_entry_made_by_the_system_is_changed_at_its_source(): void
    {
        $e = $this->expense($this->fin, 2, ['source_type' => 'maintenance', 'source_id' => 5, 'status_2' => 'approved', 'status_3' => 'approved']);
        $this->actingAs($this->fin)->get(route('expense.edit', $e))->assertForbidden();
        $this->delete(route('expense.destroy', $e))->assertForbidden();
        $this->get(route('expense.show', $e))->assertOk()->assertSee(route('fleet.maintenance.edit', 5));
    }

    public function test_dashboards_count_cost_only_in_the_month_it_happened(): void
    {
        $approved = ['status_2' => 'approved', 'status_3' => 'approved'];
        $this->expense($this->fin, 1, $approved);
        $this->expense($this->fin, 1, $approved + ['expense_date' => '2026-11-10', 'amount' => 40]);   // typed in December
        $this->expense($this->fin, 1, $approved + ['expense_type_id' => ExpenseType::named('Salaries')->id, 'amount' => 9000]);
        $this->expense($this->fin, 1, $approved + ['expense_type_id' => null, 'amount' => 7]);

        $ctx = DashboardContext::fromRequest(\Illuminate\Http\Request::create('/', 'GET', ['period' => 'monthly', 'month' => '2026-12']), $this->fin, DashboardContext::ACCOUNTS);
        $d = AccountsDashboard::build($ctx);
        $this->assertSame(107.0, $d['kpi']['expenses']);
        $this->assertSame(40.0, $d['kpi']['expenses_prev']);
        $this->assertSame(107.0, collect($d['offices'])->firstWhere('id', 1)['expenses']);
        $this->assertSame(['Fuel', 'Uncategorised'], array_column($d['expense_types'], 'label'));

        $o = $this->actingAs($this->fin)->get('/expense')->assertOk()->assertSee('of the total is cost')->viewData('data');
        $this->assertSame([9107.0, 107.0], [$o['all']['total'], $o['cost']['total']]);
    }

    public function test_types_are_managed_by_whoever_edits_every_offices_expenses(): void
    {
        $this->actingAs($this->tema)->get('/expense-types')->assertForbidden();
        $this->post('/expense-types', ['name' => 'X'])->assertForbidden();

        $category = $this->fuel->category_id;
        $this->actingAs($this->fin)->get('/expense-types')->assertOk()->assertSee('Vehicles');
        $this->post('/expense-types', ['name' => ' fuel ', 'category_id' => $category, 'treatment' => 'cost'])->assertSessionHasErrors('name');
        $this->post('/expense-types', ['name' => 'Diesel', 'category_id' => $category, 'treatment' => 'cost'])->assertSessionHasNoErrors();
        $diesel = ExpenseType::named('Diesel');
        $this->put(route('expense-types.update', $this->fuel), ['name' => 'Petrol', 'category_id' => $category, 'treatment' => 'cost', 'is_active' => 1])->assertSessionHas('error');
        $this->assertSame('Fuel', $this->fuel->fresh()->name);

        $e = $this->expense($this->fin, 1, ['expense_type_id' => $diesel->id]);
        $this->post(route('expense-types.merge', $diesel), ['into' => $diesel->id])->assertSessionHasErrors('into');
        $this->post(route('expense-types.merge', $diesel), ['into' => $this->fuel->id])->assertSessionHas('success');
        $this->assertSame($this->fuel->id, $e->fresh()->expense_type_id);
        $this->assertSame($this->fuel->id, ExpenseType::named('Diesel')->id);   // system bookings follow the merge
        $this->get('/expense/create')->assertOk()->assertDontSee('>Diesel<', false);
        $this->get('/expense/list?type=' . $diesel->id)->assertOk()->assertViewHas('filters', fn ($f) => $f['type'] === (string) $this->fuel->id);
    }

    public function test_the_migration_brings_old_data_over(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Changes tables: would end the test transaction on MySQL.');
        }
        $m = require database_path('migrations/2026_12_23_110000_expenses_source_types_and_safety.php');
        $m->down();
        $this->assertFalse(Schema::hasColumn('expenses', 'source_type'));
        $type = fn ($n, $s) => DB::table('expense_types')->insertGetId(['name' => $n, 'scope' => $s]);
        [$ho, $field, $paye] = [$type('Water', 'corporate'), $type('water ', 'field'), $type('PAYE - Tax', 'corporate')];
        DB::table('field_expense_type')->insert([['field_id' => 1, 'expense_type_id' => $ho], ['field_id' => 2, 'expense_type_id' => $ho], ['field_id' => 2, 'expense_type_id' => $field]]);
        $e = DB::table('expenses')->insertGetId(['expense_type_id' => $ho, 'amount' => 5, 'field_id' => 1, 'created_at' => '2026-10-05 09:00:00', 'deleted_at' => now()]);
        DB::table('overtime_payouts')->insert(['id' => 8, 'expense_id' => $e, 'field_id' => 1, 'period_from' => '2026-10-01', 'period_to' => '2026-10-05', 'method' => 'cash', 'user_id' => $this->fin->id]);

        $m->up();
        $m->up();   // safe twice
        $row = DB::table('expenses')->find($e);
        $this->assertSame([$field, 'overtime', 8, '2026-10-05'], [(int) $row->expense_type_id, $row->source_type, (int) $row->source_id, substr($row->expense_date, 0, 10)]);
        $this->assertSame([1, 2], DB::table('field_expense_type')->where('expense_type_id', $field)->orderBy('field_id')->pluck('field_id')->map(fn ($i) => (int) $i)->all());
        $this->assertSame('statutory', DB::table('expense_types')->where('id', $paye)->value('treatment'));
        $this->assertSame($field, (int) DB::table('expense_types')->where('id', $ho)->value('merged_into_id'));
        $this->assertSame(count(ExpenseTypeBook::CATEGORIES), DB::table('expense_categories')->count());
    }
}

<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Field;
use App\Models\Role;
use App\Models\User;
use App\Support\Access\Access;
use App\Support\Offices;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * A field office added after go-live (and a sub-office of it) shows up on every page that
 * works per office, and its own users see their data. Nothing may know offices by id or name.
 */
class NewOfficeTest extends TestCase
{
    use RefreshDatabase;

    private array $dept = [];

    private array $role = [];

    private array $office = [];

    private User $fm;

    protected function setUp(): void
    {
        parent::setUp();
        config(['access.mode' => 'off']);

        foreach (['System', 'Accounts', 'Administration', 'HR', 'Operations'] as $name) {
            $this->dept[$name] = Department::create(['name' => $name]);
        }
        foreach (['Administrator', 'Finance Manager', 'Director', 'Invoice', 'Manager', 'Officer', 'Admin Assistant'] as $name) {
            $this->role[$name] = Role::create(['name' => $name]);
        }
        // The seven offices of today (Shai Hills under Tema, as the migration sets it).
        foreach ([1 => 'Accra', 2 => 'Botwe', 3 => 'Tema', 4 => 'Takoradi', 5 => 'Koforidua', 6 => 'Kumasi', 7 => 'Shai Hills'] as $id => $name) {
            Field::forceCreate(['id' => $id, 'name' => $name, 'parent_field_id' => $id === 7 ? 3 : null]);
        }
        $this->seed(AccessSeeder::class);
        Access::flush();
        Offices::flush();

        $this->fm = $this->user('Accounts', 'Finance Manager', 1);
    }

    private function user(string $dept, string $role, ?int $fieldId): User
    {
        static $n = 0;
        $n++;

        return User::create([
            'name' => "Person $n", 'email' => "office$n@example.test", 'password' => Hash::make('x'),
            'department_id' => $this->dept[$dept]->id, 'role_id' => $this->role[$role]->id, 'field_id' => $fieldId,
        ]);
    }

    /** Create Volta (new main office) and Volta North (its sub-office) through the office form. */
    private function createNewOffices(): void
    {
        $this->actingAs($this->fm)->post('/field', ['name' => 'Volta'])->assertRedirect(route('field.index'));
        $volta = Field::where('name', 'Volta')->firstOrFail();
        $this->actingAs($this->fm)->post('/field', ['name' => 'Volta North', 'parent_field_id' => $volta->id])->assertRedirect();
        $this->office = ['Volta' => $volta, 'VoltaNorth' => Field::where('name', 'Volta North')->firstOrFail()];
        Offices::flush();
    }

    /** Insert, keeping only the columns the table has. */
    private function row(string $table, array $data): int
    {
        $cols = \Illuminate\Support\Facades\Schema::getColumnListing($table);
        $data += ['created_at' => now(), 'updated_at' => now()];

        return DB::table($table)->insertGetId(array_intersect_key($data, array_flip($cols)));
    }

    /** One client, invoice, receipts, collection, transaction, salary, employee per office given. */
    private function businessIn(Field $field, string $tag): void
    {
        $month = now()->startOfMonth()->toDateString();
        $client = $this->row('clients', [
            'name' => "$tag client", 'business_name' => "$tag Ltd", 'field_id' => $field->id,
            'status' => 'active', 'ho_status' => 'approved', 'created_at' => now(),
        ]);
        $invoice = $this->row('invoices', [
            'client_id' => $client, 'invoice_month' => $month, 'total' => 1000, 'balance' => 400,
            'status' => 'uncompleted', 'user_id' => $this->fm->id, 'due_date' => now()->addDays(30), 'created_at' => now(),
        ]);
        foreach (['approved' => 600, 'pending' => 50] as $status => $amount) {
            $this->row('receipts', [
                'client_id' => $client, 'invoice_id' => $invoice, 'total' => $amount, 'dAmount' => 0,
                'cash_amount' => $amount, 'cheque_amount' => $amount, 'momo_amount' => $amount, 'transfer_amount' => $amount,
                'amount_received' => $amount, 'wht_amount' => 10, 'ho_status' => $status, 'status' => 'completed',
                'receipt_month' => $month, 'user_id' => $this->fm->id, 'created_at' => now(),
            ]);
        }
        $this->row('proforma_clients', ['name' => "$tag proforma", 'business_name' => "$tag proforma Ltd", 'field_id' => $field->id]);
        $this->row('collections', ['field_id' => $field->id, 'client_id' => $client, 'total_amount' => 600, 'created_at' => now()]);
        $this->row('transactions', ['client_id' => $client, 'invoice_id' => $invoice, 'receipt_amount' => 600, 'invoice_amount' => 1000, 'balance' => 400, 'status' => 'uncompleted', 'created_at' => now()]);
        $this->row('salaries', ['field_id' => $field->id, 'client_id' => $client, 'salary_month' => $month, 'payment_status' => 'pending', 'cost_to_company' => 700, 'net_salary' => 650, 'created_at' => now()]);
        $this->row('employees', ['field_id' => $field->id, 'user_id' => $this->fm->id, 'name' => "$tag guard", 'status' => 'Pending', 'ho_status' => 'pending', 'created_at' => now()]);
        $this->row('employees', ['field_id' => $field->id, 'user_id' => $this->fm->id, 'name' => "$tag active guard", 'status' => 'Active', 'ho_status' => 'approved', 'created_at' => now()]);
    }

    /* ------------------------------------------------------------------
     | Creating, editing and deleting offices
     * ------------------------------------------------------------------ */

    public function test_offices_can_be_created_edited_and_safely_deleted(): void
    {
        $this->actingAs($this->fm)->get('/field/create')->assertRedirect(route('field.index'));
        $this->assertSame(7, Field::count(), 'opening the form no longer creates an empty office');

        $this->createNewOffices();
        $this->assertNull($this->office['Volta']->parent_field_id);
        $this->assertEquals($this->office['Volta']->id, $this->office['VoltaNorth']->parent_field_id);
        $this->assertSame($this->fm->id, (int) $this->office['Volta']->user_id);

        $this->actingAs($this->fm)->post('/field', ['name' => 'Accra'])->assertSessionHasErrors('name');
        $this->actingAs($this->fm)->post('/field', ['name' => 'Under a sub', 'parent_field_id' => $this->office['VoltaNorth']->id])
            ->assertSessionHasErrors('parent_field_id');
        $this->actingAs($this->fm)->put("/field/{$this->office['Volta']->id}", ['name' => 'Volta', 'parent_field_id' => 1])
            ->assertSessionHasErrors('parent_field_id'); // it has a sub-office of its own

        $this->actingAs($this->fm)->get('/field')->assertOk()->assertSee('Volta North')->assertSee('sub-office of Volta');

        // In use: refused.
        $this->businessIn($this->office['VoltaNorth'], 'VN');
        $this->actingAs($this->fm)->delete("/field/{$this->office['VoltaNorth']->id}")->assertSessionHas('error');
        $this->assertNotNull(Field::find($this->office['VoltaNorth']->id));
        $this->actingAs($this->fm)->delete("/field/{$this->office['Volta']->id}")->assertSessionHas('error'); // has a sub-office

        // Empty: allowed.
        $this->actingAs($this->fm)->post('/field', ['name' => 'Typo office']);
        $typo = Field::where('name', 'Typo office')->first();
        $this->actingAs($this->fm)->delete("/field/{$typo->id}")->assertSessionHas('success');
        $this->assertNull(Field::find($typo->id));
    }

    public function test_editing_an_office_keeps_its_bank(): void
    {
        $bank = DB::table('banks')->insertGetId(['name' => 'GCB', 'branch' => 'HQ', 'acc_number' => '1', 'created_at' => now()]);
        $this->actingAs($this->fm)->post('/field', ['name' => 'Volta', 'bank_id' => $bank]);
        $volta = Field::where('name', 'Volta')->first();
        $this->assertEquals($bank, $volta->bank_id);

        $this->actingAs($this->fm)->get("/field/{$volta->id}/edit")->assertOk()->assertSee('value="' . $bank . '" selected', false);
        $this->actingAs($this->fm)->put("/field/{$volta->id}", ['name' => 'Volta Region', 'bank_id' => $bank]);
        $this->assertSame('Volta Region', $volta->fresh()->name);
        $this->assertEquals($bank, $volta->fresh()->bank_id);
    }

    /* ------------------------------------------------------------------
     | Head office sees the new office everywhere
     * ------------------------------------------------------------------ */

    public function test_head_office_pages_include_the_new_offices(): void
    {
        $this->createNewOffices();
        $this->businessIn($this->office['Volta'], 'VOLTA');
        $this->businessIn($this->office['VoltaNorth'], 'VNORTH');
        $this->businessIn(Field::find(1), 'ACCRA');
        $month = now()->format('Y-m');

        $pages = [
            '/receiptCashPayment', '/receiptChequePayment', '/receiptMoMoPayment', '/receiptTransferPayment',
            '/receiptWHTPayment', "/searchReceiptsWHTPayment?month=$month", "/receiptSearch?month=$month",
            '/invoiceOutstanding', "/searchOutstandingInvoices?month=$month", '/partPaymentOutstanding',
            "/searchPartPaymentOutstanding?month=$month", "/invoiceSearch?month=$month",
            '/client', '/clientPending', '/clientTerminated', '/collections', '/transaction',
            '/salaries', "/salariesCreate?month=$month", "/invToPayroll?month=$month",
            '/employees', '/employeesPending', '/proformaClient', "/salariesMonth?month=$month", '/receipt', "/receiptListSearch?month=$month", '/receiptPending',
        ];
        foreach ($pages as $url) {
            $res = $this->actingAs($this->fm)->get($url);
            $this->assertSame(200, $res->status(), "$url: " . ($res->exception?->getMessage() ?? ''));
            $this->assertStringContainsString('VOLTA', $res->getContent(), "$url does not show the new office");
        }

        // The per-office figures are the new office's own.
        $this->actingAs($this->fm)->get('/receiptCashPayment')->assertSeeInOrder(['VOLTA', '650.00'], false);
        $this->actingAs($this->fm)->get('/transaction')->assertSee('Volta North')->assertSee('VNORTH client');
        $this->actingAs($this->fm)->get('/employees')->assertSee('data-field="' . $this->office['Volta']->id . '"', false);
    }

    /* ------------------------------------------------------------------
     | A user based in the new office sees their own data (and their sub-office's)
     * ------------------------------------------------------------------ */

    public function test_new_office_users_see_their_offices_data_only(): void
    {
        $this->createNewOffices();
        $this->businessIn($this->office['Volta'], 'VOLTA');
        $this->businessIn($this->office['VoltaNorth'], 'VNORTH');
        $this->businessIn(Field::find(1), 'ACCRA');
        foreach (['Volta' => 'VOLTA', 'VoltaNorth' => 'VNORTH'] as $k => $tag) {
            $this->row('clients', ['name' => "$tag form client", 'field_id' => $this->office[$k]->id, 'status' => 'Active', 'ho_status' => 'approved']);
        }
        $this->row('clients', ['name' => 'ACCRA form client', 'field_id' => 1, 'status' => 'Active', 'ho_status' => 'approved']);

        $manager = $this->user('Administration', 'Manager', $this->office['Volta']->id);
        $this->assertSame([$this->office['Volta']->id, $this->office['VoltaNorth']->id], Offices::idsFor($manager));

        $this->actingAs($manager)->get('/client')->assertOk()
            ->assertSee('VOLTA client')->assertSee('VNORTH client')->assertDontSee('ACCRA client');
        $this->actingAs($manager)->get('/receipt/create')->assertOk()
            ->assertSee('VOLTA')->assertDontSee('ACCRA client');
        $this->actingAs($manager)->get('/receiptPending')->assertOk()->assertSee('VOLTA');
        $this->actingAs($manager)->get('/receiptCashPayment')->assertOk()
            ->assertSee('VOLTA client')->assertDontSee('ACCRA client')
            ->assertSee('1,300.00', false); // Volta + Volta North cash (650 each), shown as one card
        $this->actingAs($manager)->get('/transaction')->assertOk()
            ->assertSee('VOLTA client')->assertSee('VNORTH client')->assertDontSee('ACCRA client');
        $this->actingAs($manager)->get('/invoiceOutstanding')->assertOk()->assertSee('VOLTA');
        $this->actingAs($manager)->get('/employees/create')->assertOk()->assertSee('VOLTA form client')->assertSee('VNORTH form client')->assertDontSee('ACCRA form client');

        // The sub-office's own user sees only the sub-office.
        $northUser = $this->user('Administration', 'Admin Assistant', $this->office['VoltaNorth']->id); // clients: view, own office
        $this->actingAs($northUser)->get('/client')->assertOk()->assertSee('VNORTH client')->assertDontSee('VOLTA client');
    }

    public function test_tema_still_includes_shai_hills_and_its_staff_see_their_clients(): void
    {
        $this->businessIn(Field::find(3), 'TEMA');
        $this->businessIn(Field::find(7), 'SHAI');
        // The employee form lists clients with status 'Active' (capital; MySQL ignores case, SQLite does not).
        foreach ([3 => 'TEMA', 7 => 'SHAI'] as $fid => $tag) {
            $this->row('clients', ['name' => "$tag form client", 'field_id' => $fid, 'status' => 'Active', 'ho_status' => 'approved']);
        }
        $temaUser = $this->user('Administration', 'Manager', 3);

        $this->assertSame([3, 7], Offices::idsFor($temaUser));
        $this->actingAs($temaUser)->get('/client')->assertOk()->assertSee('TEMA client')->assertSee('SHAI client');
        // Was: clients number 3 and 7 instead of the clients of offices 3 and 7.
        $this->actingAs($temaUser)->get('/employees/create')->assertOk()->assertSee('TEMA form client')->assertSee('SHAI form client');

        // Shai Hills users used to get a blank client list (no branch for their office name).
        $shaiUser = $this->user('Administration', 'Admin Assistant', 7); // clients: view, own office
        $this->actingAs($shaiUser)->get('/client')->assertOk()->assertSee('SHAI client')->assertDontSee('TEMA client');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Field;
use App\Models\Role;
use App\Models\User;
use App\Services\Receipts\ClientLedger;
use App\Support\Access\Access;
use App\Support\Company;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Each company has its own install, name and document prefixes (Company setup › Settings).
 * Nothing may print another company's prefix or name.
 */
class CompanySettingsTest extends TestCase
{
    use RefreshDatabase;

    private array $dept = [];

    private array $role = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['access.mode' => 'off']);

        foreach (['System', 'Accounts', 'Administration', 'HR', 'Operations'] as $name) {
            $this->dept[$name] = Department::create(['name' => $name]);
        }
        foreach (['Administrator', 'Finance Manager', 'Director', 'Invoice', 'Manager', 'Officer'] as $name) {
            $this->role[$name] = Role::create(['name' => $name]);
        }
        Field::forceCreate(['id' => 1, 'name' => 'Accra']);
        $this->seed(AccessSeeder::class);
        Access::flush();
    }

    private function user(string $dept, string $role): User
    {
        static $n = 0;
        $n++;

        return User::create([
            'name' => "Person $n", 'email' => "company$n@example.test", 'password' => Hash::make('x'),
            'department_id' => $this->dept[$dept]->id, 'role_id' => $this->role[$role]->id, 'field_id' => 1,
        ]);
    }

    private function form(array $overrides = []): array
    {
        return $overrides + [
            'legal_name' => 'ACME GUARDS LIMITED', 'short_name' => 'ACME GUARDS', 'address' => "P.O. BOX 1, ACCRA\nRING ROAD",
            'phone' => '+233 30 000 0000', 'email' => 'info@acme.test', 'tin' => 'C0001234567',
            'employee_prefix' => 'ACM', 'invoice_prefix' => 'ACMi', 'receipt_prefix' => 'ACMR',
        ];
    }

    private function row(string $table, array $data): int
    {
        $cols = Schema::getColumnListing($table);
        $data += ['created_at' => now(), 'updated_at' => now()];

        return DB::table($table)->insertGetId(array_intersect_key($data, array_flip($cols)));
    }

    public function test_numbers_use_the_saved_prefixes_everywhere(): void
    {
        // Nothing saved yet: the configured fallback.
        $this->assertSame('FWSS 45', employee_no(45));
        $this->assertSame('FWSSi12', invoice_no(12));

        $fm = $this->user('Accounts', 'Finance Manager');
        $this->actingAs($fm)->put(route('company.settings.update'), $this->form())->assertRedirect(route('company.settings'));

        $this->assertSame('ACM 45', employee_no(45));
        $this->assertSame('ACMi12', invoice_no(12));
        $this->assertSame('ACMR7', receipt_no(7));
        $this->assertSame('ACME GUARDS LIMITED', company('legal_name'));
        $this->assertSame(['P.O. BOX 1, ACCRA', 'RING ROAD'], Company::addressLines());

        // The client statement is written with the company's own prefix.
        $client = $this->row('clients', ['name' => 'Bank', 'field_id' => 1, 'status' => 'Active']);
        $invoice = $this->row('invoices', ['client_id' => $client, 'total' => 100, 'sub_amount' => 100, 'status' => 'unpaid', 'invoice_month' => '2026-11-01']);
        app(ClientLedger::class)->sync($client);
        $this->assertSame("Invoice ACMi$invoice — November 2026", DB::table('client_ledger_entries')->where('invoice_id', $invoice)->value('description'));
    }

    public function test_logo_upload_and_removal(): void
    {
        $fm = $this->user('Accounts', 'Finance Manager');
        $this->actingAs($fm)->put(route('company.settings.update'), $this->form(['logo' => \Illuminate\Http\UploadedFile::fake()->image('logo.png', 200, 80)]))
            ->assertSessionHasNoErrors();

        $logo = company('logo');
        $this->assertStringStartsWith('uploads/company/logo-', $logo);
        $this->assertFileExists(public_path($logo));
        $this->assertSame(asset($logo), Company::logoUrl());

        $this->actingAs($fm)->put(route('company.settings.update'), $this->form(['remove_logo' => '1']))->assertSessionHasNoErrors();
        $this->assertSame(asset('img/icons/brands/issobs.png'), Company::logoUrl());
        @unlink(public_path($logo));

        $this->actingAs($fm)->put(route('company.settings.update'), $this->form(['logo' => \Illuminate\Http\UploadedFile::fake()->create('logo.pdf', 10)]))
            ->assertSessionHasErrors('logo');
    }

    public function test_typed_numbers_are_read_with_the_companys_prefix(): void
    {
        Company::save(['employee_prefix' => 'ACM', 'invoice_prefix' => 'ACMi', 'receipt_prefix' => 'ACMR']);

        foreach (['ACM 45', 'acm45', ' 45 ', '#45'] as $typed) {
            $this->assertSame(45, employee_id_from($typed), $typed);
        }
        $this->assertNull(employee_id_from('FWSS 45'), "another company's number is not ours");
        $this->assertNull(employee_id_from('Kofi 45'));
        $this->assertTrue(Company::looksLikeAnyId('ACMR45'));
        $this->assertTrue(Company::looksLikeAnyId('acmi 12'));
        $this->assertFalse(Company::looksLikeAnyId('FWSSR45'));
    }

    public function test_a_prefix_is_locked_once_a_document_carries_it(): void
    {
        $fm = $this->user('Accounts', 'Finance Manager');
        $this->actingAs($fm)->put(route('company.settings.update'), $this->form())->assertSessionHasNoErrors();
        $this->row('employees', ['name' => 'Ama', 'field_id' => 1, 'user_id' => $fm->id]);

        $this->actingAs($fm)->put(route('company.settings.update'), $this->form(['employee_prefix' => 'NEW']))
            ->assertSessionHasErrors('employee_prefix');
        $this->assertSame('ACM', Company::employeePrefix());

        // Other prefixes, with no documents yet, can still change.
        $this->actingAs($fm)->put(route('company.settings.update'), $this->form(['invoice_prefix' => 'INV-']))->assertSessionHasNoErrors();
        $this->assertSame('INV-12', invoice_no(12));
    }

    public function test_prefixes_must_be_distinct_and_well_formed(): void
    {
        $fm = $this->user('Accounts', 'Finance Manager');

        $this->actingAs($fm)->put(route('company.settings.update'), $this->form(['receipt_prefix' => 'acmi']))
            ->assertSessionHasErrors('receipt_prefix');
        $this->actingAs($fm)->put(route('company.settings.update'), $this->form(['invoice_prefix' => '1INV']))
            ->assertSessionHasErrors('invoice_prefix');
        $this->actingAs($fm)->put(route('company.settings.update'), $this->form(['employee_prefix' => '<b>']))
            ->assertSessionHasErrors('employee_prefix');
        $this->assertFalse(Company::prefixesSaved());
    }

    public function test_only_users_with_the_permission_can_change_settings(): void
    {
        $director = $this->user('Administration', 'Director');
        $this->actingAs($director)->get(route('company.settings'))->assertOk()->assertSee('Only the Finance Manager can change them');
        $this->actingAs($director)->put(route('company.settings.update'), $this->form())->assertForbidden();

        $this->actingAs($this->user('Accounts', 'Finance Manager'))->get(route('company.settings'))
            ->assertOk()->assertSee('Save settings');
    }

    public function test_a_new_install_creates_no_documents_until_prefixes_are_saved(): void
    {
        config(['company.require_setup' => true]);
        $fm = $this->user('Accounts', 'Invoice'); // makes invoices, receipts and employees

        foreach (['invoice.create', 'receipt.multi.create', 'employees.create', 'employees.import'] as $route) {
            $this->actingAs($fm)->get(route($route))->assertRedirect(route('company.settings'));
        }
        $settings = $this->user('Accounts', 'Finance Manager'); // saves the company settings
        $this->actingAs($settings)->get(route('company.settings'))->assertOk()->assertSee('First, choose the document prefixes');

        $this->actingAs($settings)->put(route('company.settings.update'), $this->form())->assertSessionHasNoErrors();
        $this->actingAs($fm)->get(route('employees.import'))->assertOk();
    }

    public function test_the_first_company_keeps_what_it_has_always_printed(): void
    {
        // An install that already has data when the settings table arrives.
        DB::table('company_settings')->delete();
        $this->row('clients', ['name' => 'Bank', 'field_id' => 1, 'status' => 'Active']);
        $migration = require database_path('migrations/2026_12_02_090000_create_company_settings_table.php');
        $migration->up();
        Company::flush();

        $this->assertSame('FWSS 45', employee_no(45));
        $this->assertSame('FWSSi12', invoice_no(12));
        $this->assertSame('FWSSR7', receipt_no(7));
        $this->assertSame('FIRST WATCH SECURITY SERVICE LIMITED', company('legal_name'));
        $this->assertTrue(Company::prefixesSaved());
    }

    public function test_a_new_install_starts_with_no_company_details(): void
    {
        $this->assertSame(0, DB::table('company_settings')->count());
        $this->assertSame('', company('legal_name'));
        $this->assertFalse(Company::prefixesSaved());
    }
}

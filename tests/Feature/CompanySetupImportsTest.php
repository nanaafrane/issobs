<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Client;
use App\Models\DataImport;
use App\Models\Department;
use App\Models\Field;
use App\Models\Role;
use App\Models\Service;
use App\Models\User;
use App\Support\Access\Access;
use App\Support\Company;
use App\Support\Imports\Importers;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Company setup › Import data: offices, bank and cash accounts, services and clients from
 * the templates the page hands out, through upload -> preview -> confirm.
 */
class CompanySetupImportsTest extends TestCase
{
    use RefreshDatabase;

    private User $fm;

    protected function setUp(): void
    {
        parent::setUp();
        config(['access.mode' => 'off']);
        Storage::fake('local');

        foreach (['System', 'Accounts', 'Administration'] as $name) {
            Department::create(['name' => $name]);
        }
        foreach (['Administrator', 'Finance Manager', 'Director', 'Invoice'] as $name) {
            Role::create(['name' => $name]);
        }
        $this->seed(AccessSeeder::class);
        Access::flush();
        $this->fm = $this->user('Accounts', 'Finance Manager');
        Company::save(['legal_name' => 'ACME GUARDS', 'employee_prefix' => 'ACM', 'invoice_prefix' => 'ACMi', 'receipt_prefix' => 'ACMR', 'prefixes_saved' => '1', 'cutover_date' => '2026-12-31']);
    }

    private function user(string $dept, string $role): User
    {
        static $n = 0;
        $n++;

        return User::create([
            'name' => "Person $n", 'email' => "setup$n@example.test", 'password' => Hash::make('x'),
            'department_id' => Department::where('name', $dept)->value('id'), 'role_id' => Role::where('name', $role)->value('id'),
        ]);
    }

    /** The template for $type, filled in with $rows (header => value) from row 3. */
    private function file(string $type, array $rows): UploadedFile
    {
        $this->actingAs($this->fm);
        $download = $this->get(route('setup.import.template', $type));
        $download->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'tpl') . '.xlsx';
        copy($download->baseResponse->getFile()->getPathname(), $path);

        $book = IOFactory::load($path);
        $sheet = $book->getSheet(1);
        $columns = [];
        foreach ($sheet->getRowIterator(2, 2)->current()->getCellIterator() as $cell) {
            $columns[rtrim((string) $cell->getValue(), ' *')] = $cell->getColumn();
        }
        foreach ($rows as $i => $row) {
            foreach ($row as $header => $value) {
                $this->assertArrayHasKey($header, $columns, "No \"$header\" column in the $type template");
                $sheet->setCellValueExplicit($columns[$header] . (3 + $i), $value, DataType::TYPE_STRING);
            }
        }
        IOFactory::createWriter($book, 'Xlsx')->save($path);

        return new UploadedFile($path, "$type.xlsx", null, null, true);
    }

    /** Upload and preview; returns the upload and the preview page. */
    private function preview(string $type, array $rows, array $form = []): array
    {
        $response = $this->actingAs($this->fm)->post(route('setup.import.preview', $type), ['file' => $this->file($type, $rows)] + $form);
        $import = DataImport::where('type', $type)->latest('id')->firstOrFail();
        $response->assertRedirect(route('setup.import.show', [$type, $import]));

        return [$import, $this->actingAs($this->fm)->get(route('setup.import.show', [$type, $import]))->assertOk()];
    }

    private function confirm(string $type, DataImport $import): DataImport
    {
        $this->actingAs($this->fm)->post(route('setup.import.confirm', [$type, $import]))
            ->assertRedirect(route('setup.import.type', $type))->assertSessionHas('success');

        return $import->fresh();
    }

    public function test_the_list_shows_every_import_in_order(): void
    {
        $this->assertSame(['field_offices', 'banks', 'services', 'clients', 'opening_invoices', 'client_credit', 'creditors', 'undeposited_cash', 'vehicles'], array_keys(Importers::setup()));

        $this->actingAs($this->fm)->get(route('setup.import'))->assertOk()
            ->assertSeeInOrder(['Company settings', 'Field offices', 'Banks and cash accounts', 'Services', 'Clients', 'Open invoices', 'Client credit',
                'Creditors', 'Cash waiting to be banked', 'Vehicles', 'Employees', 'Reconcile and go live']);

        $director = $this->user('Administration', 'Director');
        $this->actingAs($director)->get(route('setup.import'))->assertOk()->assertSee('Only the Finance Manager can import');
        $this->actingAs($director)->get(route('setup.import.template', 'clients'))->assertForbidden();
        $this->actingAs($this->fm)->get(route('setup.import.type', 'employees'))->assertNotFound();
    }

    public function test_templates_list_what_exists_in_issobs(): void
    {
        Field::forceCreate(['name' => 'Tema']);
        $download = $this->actingAs($this->fm)->get(route('setup.import.template', 'clients'))->assertOk()
            ->assertDownload('ISSOBS_Clients_Template.xlsx');
        $book = IOFactory::load($download->baseResponse->getFile()->getPathname());

        $this->assertSame(['Instructions', 'Clients', 'Lists'], $book->getSheetNames());
        $this->assertSame('Business name *', $book->getSheet(1)->getCell('B2')->getValue());
        $offices = $book->getNamedRange('Offices');
        $this->assertNotNull($offices);
        $this->assertSame('Tema', $offices->getWorksheet()->getCell('A2')->getValue());
        $this->assertNotNull($book->getNamedRange('Categories'));
    }

    public function test_offices_with_sub_offices(): void
    {
        Field::forceCreate(['name' => 'Kumasi']);

        [$import, $page] = $this->preview('field_offices', [
            ['Office name' => 'Accra Head Office', 'Office phone' => '0302000000'],
            ['Office name' => 'Tema', 'Part of office' => 'accra head office'],   // parent on an earlier row, any case
            ['Office name' => 'Ashaiman', 'Part of office' => 'Tema'],            // Tema is a sub-office
            ['Office name' => 'KUMASI'],                                          // already exists
            ['Office name' => 'Obuasi', 'Part of office' => 'Kumassi'],           // typo
        ]);
        $page->assertSee('sub-offices are one level deep')->assertSee('already exists in ISSOBS')
            ->assertSee('Did you mean &quot;Kumasi&quot;', false);
        $this->assertSame(1, Field::count(), 'nothing saved at preview');

        $done = $this->confirm('field_offices', $import);
        $this->assertSame(2, $done->created_count);
        $accra = Field::where('name', 'Accra Head Office')->sole();
        $this->assertSame('0302000000', $accra->number);
        $this->assertSame($accra->id, (int) Field::where('name', 'Tema')->value('parent_field_id'));
    }

    public function test_bank_and_cash_accounts_with_control_total(): void
    {
        $accra = Field::forceCreate(['name' => 'Accra']);
        $tema = Field::forceCreate(['name' => 'Tema']);

        [$import, $page] = $this->preview('banks', [
            ['Account type' => 'Bank account', 'Account name' => 'GCB Ring Road', 'Bank branch' => 'Ring Road', 'Account or wallet number' => '01441000123', 'Offices that bank here' => 'Accra, Tema', 'Balance at cut-over (GH₵)' => '125,000.00'],
            ['Account type' => 'Cash on hand', 'Account name' => 'Tema petty cash', 'Who holds the cash' => 'Kofi', 'Office' => 'Tema', 'Balance at cut-over (GH₵)' => '2,500.50', 'Balance date' => '30/11/2026'],
            ['Account type' => 'MoMo wallet', 'Account name' => 'Ops MoMo', 'Office' => 'Accra', 'Balance at cut-over (GH₵)' => '-10'],   // no wallet number, negative
        ], ['expected_total' => '127500.50']);

        $page->assertSee('Wallet number is required')->assertSee('Only a bank account can have a negative balance')
            ->assertSee('Matches your records')->assertSee('Import 2 accounts · GH₵ 127,500.50');
        $this->assertSame(127500.50, $import->fresh()->actual_total);

        $this->confirm('banks', $import);
        $gcb = Bank::where('name', 'GCB Ring Road')->sole();
        $this->assertSame('01441000123', $gcb->acc_number, 'leading zero kept');
        $this->assertSame(125000.0, (float) $gcb->total);
        $this->assertSame('2026-11-30', substr((string) Bank::where('name', 'Tema petty cash')->value('opening_date'), 0, 10));
        $this->assertSame($tema->id, (int) Bank::where('name', 'Tema petty cash')->value('field_id'));
        $this->assertSame([$gcb->id, $gcb->id], Field::whereIn('id', [$accra->id, $tema->id])->pluck('bank_id')->map(fn ($v) => (int) $v)->all());
    }

    public function test_a_control_total_that_does_not_match_says_by_how_much(): void
    {
        [, $page] = $this->preview('banks', [
            ['Account type' => 'Bank account', 'Account name' => 'GCB', 'Bank branch' => 'Ring Road', 'Account or wallet number' => '123', 'Balance at cut-over (GH₵)' => '1000'],
        ], ['expected_total' => '1500']);

        $page->assertSee('GH₵ 500.00 short of your records');
    }

    public function test_services(): void
    {
        Service::forceCreate(['name' => 'Patrol']);
        [$import, $page] = $this->preview('services', [
            ['Service name' => 'Static guarding', 'Counts as guards' => 'Yes'],
            ['Service name' => 'Alarm response'],
            ['Service name' => 'patrol'],
            ['Service name' => 'Dogs', 'Counts as guards' => 'Maybe'],
        ]);
        $page->assertSee('already exists in ISSOBS')->assertSee('must be Yes or No');

        $this->confirm('services', $import);
        $this->assertTrue((bool) Service::where('name', 'Static guarding')->value('counts_as_guards'));
        $this->assertFalse((bool) Service::where('name', 'Alarm response')->value('counts_as_guards'));
    }

    public function test_clients(): void
    {
        $tema = Field::forceCreate(['name' => 'Tema']);
        Client::forceCreate(['business_name' => 'Melcom', 'branch' => 'Tema', 'field_id' => $tema->id, 'status' => 'active', 'code' => 'MEL-1']);
        $base = ['Field office' => 'Tema', 'Phone' => '0244123456', 'Rate (GH₵)' => '12,500', 'Day guards' => '2', 'Night guards' => '1', 'Contract start date' => '01/03/2024'];

        [$import, $page] = $this->preview('clients', [
            ['Client code' => 'ECO-014', 'Business name' => 'Ecobank', 'Branch / site' => 'Spintex', 'Phone' => '+233 24 412 3456', 'Payroll category' => 'Category B', 'State institution' => 'No'] + $base,
            ['Client code' => 'GWC-31', 'Business name' => 'Ghana Water', 'State institution' => 'Yes', 'Use credit automatically' => 'No'] + $base,
            ['Client code' => 'mel-1', 'Business name' => 'Melcom Mall'] + $base,                  // code taken (any case)
            ['Business name' => 'MELCOM', 'Branch / site' => 'tema'] + $base,                       // same site as an existing client
            ['Business name' => 'Shoprite', 'Field office' => 'Temma', 'Phone' => '12345', 'Rate (GH₵)' => '500'] + $base,
        ]);
        $page->assertSee('already exists in ISSOBS')->assertSee('is already a client in ISSOBS')
            ->assertSee('Did you mean &quot;Tema&quot;', false)->assertSee('is not a 10-digit number')->assertSee('Rate must be at least 1,000');
        $this->assertSame(1, Client::count());

        $done = $this->confirm('clients', $import);
        $this->assertSame(2, $done->created_count);
        $this->assertSame(3, $done->skipped_count);

        $eco = Client::where('code', 'ECO-014')->sole();
        $this->assertSame('0244123456', $eco->phone_number, '+233 converted');
        $this->assertSame('active', $eco->status);
        $this->assertSame('approved', $eco->ho_status);
        $this->assertSame('3', (string) $eco->guards);
        $this->assertSame('Category B', $eco->category_name);
        $this->assertSame('2026-12-01', substr((string) $eco->category_month, 0, 10), 'category set for the cut-over month');
        $plan = DB::table('client_shift_plans')->where('client_id', $eco->id)->sole();
        $this->assertSame([2, 1, '2024-03-01'], [(int) $plan->day_guards, (int) $plan->night_guards, substr($plan->effective_month, 0, 10)]);

        $gwc = Client::where('code', 'GWC-31')->sole();
        $this->assertSame(1, (int) $gwc->state_institution);
        $this->assertFalse($gwc->auto_apply_credit);

        // The rows that were skipped come back with the reasons.
        $this->actingAs($this->fm)->get(route('setup.import.errors', ['clients', $done]))->assertOk()->assertDownload('Import_errors_clients.xlsx');
        $this->actingAs($this->fm)->get(route('setup.import'))->assertSee('2 imported in 1 upload');
    }

    public function test_a_wrong_or_empty_file_is_sent_back(): void
    {
        $this->actingAs($this->fm)->post(route('setup.import.preview', 'services'), ['file' => $this->file('clients', [])])
            ->assertRedirect();
        $import = DataImport::latest('id')->first();
        $this->actingAs($this->fm)->get(route('setup.import.show', ['services', $import]))
            ->assertRedirect(route('setup.import.type', 'services'))->assertSessionHasErrors('file');

        $this->actingAs($this->fm)->post(route('setup.import.preview', 'services'), ['file' => $this->file('services', [])]);
        $this->actingAs($this->fm)->get(route('setup.import.show', ['services', DataImport::latest('id')->first()]))
            ->assertSessionHasErrors(['file' => 'The file has no rows filled in. Fill in the template from row 3.']);
    }

    public function test_an_upload_belongs_to_its_type_and_its_owner(): void
    {
        [$import] = $this->preview('services', [['Service name' => 'Guarding']]);
        $this->actingAs($this->fm)->get(route('setup.import.show', ['clients', $import]))->assertNotFound();

        $other = $this->user('Accounts', 'Finance Manager');
        $this->actingAs($other)->post(route('setup.import.confirm', ['services', $import]))->assertNotFound();
        $this->assertSame(0, Service::count());

        $this->confirm('services', $import);
        $this->actingAs($this->fm)->post(route('setup.import.confirm', ['services', $import]))->assertStatus(409);
        $this->assertSame(1, Service::count());
    }
}

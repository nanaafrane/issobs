<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Field;
use App\Models\Role;
use App\Models\User;
use App\Support\Access\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Receipts follow the office scope set on the Access screen (an Accounts Officer given
 * "All offices" sees every office in the list and the report); the report downloads as one
 * workbook; the field-office drill-down shows when invoices were paid and lists receipts by
 * payment mode.
 */
class ReceiptReportOfficesAndExcelTest extends TestCase
{
    use RefreshDatabase;

    private Field $accra;

    private Field $tema;

    private Field $shai;

    private const WINDOW = ['period' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-30'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        $this->accra = Field::forceCreate(['name' => 'Accra']);
        $this->tema = Field::forceCreate(['name' => 'Tema']);
        $this->shai = Field::forceCreate(['name' => 'Shai Hills', 'parent_field_id' => $this->tema->id]);
        $this->mysqlFunctionsForSqlite();
    }

    /** The report's SQL uses a few MySQL / MariaDB functions; give the test database the same. */
    private function mysqlFunctionsForSqlite(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return;
        }
        $pdo = DB::connection()->getPdo();
        $pdo->sqliteCreateFunction('LEAST', fn (...$v) => min($v));
        $pdo->sqliteCreateFunction('GREATEST', fn (...$v) => max($v));
        $pdo->sqliteCreateFunction('DATE_FORMAT', fn ($d, $f) => $d === null ? null : date(strtr($f, ['%Y' => 'Y', '%m' => 'm', '%d' => 'd']), strtotime($d)), 2);
        $pdo->sqliteCreateFunction('PERIOD_DIFF', fn ($a, $b) => (intdiv((int) $a, 100) * 12 + (int) $a % 100) - (intdiv((int) $b, 100) * 12 + (int) $b % 100), 2);
    }

    private function user(string $role, string $dept, Field $field): User
    {
        return User::create(['name' => $role, 'email' => Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => $field->id,
            'role_id' => Role::idOf($role), 'department_id' => Department::idOf($dept)]);
    }

    /** An approved receipt paying (part of) an invoice; amounts per mode. */
    private function receipt(Client $client, ?int $invoiceId, string $date, array $modes, float $settled = 0): int
    {
        $id = DB::table('receipts')->insertGetId([
            'client_id' => $client->id, 'invoice_id' => $invoiceId, 'ho_status' => 'approved', 'bran_status' => 'approved',
            'receipt_month' => $date, 'status' => 'completed',
            'cash_amount' => $modes['cash'] ?? 0, 'momo_amount' => $modes['momo'] ?? 0, 'cheque_amount' => $modes['cheque'] ?? 0,
            'transfer_amount' => $modes['transfer'] ?? 0, 'cheque_bank' => $modes['cheque_bank'] ?? null, 'cheque_reference' => $modes['cheque_ref'] ?? null,
            'total' => array_sum(array_filter($modes, 'is_numeric')), 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($invoiceId) {
            DB::table('receipt_allocations')->insert(['receipt_id' => $id, 'invoice_id' => $invoiceId, 'client_id' => $client->id,
                'amount_applied' => $settled, 'settled' => $settled, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    private function invoice(Client $client, string $month, float $total): int
    {
        return DB::table('invoices')->insertGetId(['client_id' => $client->id, 'invoice_month' => $month, 'total' => $total,
            'status' => 'unpaid', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Accra: one client paying November by cash + cheque. Tema: one cash receipt. Shai Hills: one MoMo. */
    private function data(): array
    {
        $acme = Client::factory()->create(['field_id' => $this->accra->id, 'business_name' => 'Acme Ltd']);
        $temaClient = Client::factory()->create(['field_id' => $this->tema->id, 'business_name' => 'Harbour Co']);
        $shaiClient = Client::factory()->create(['field_id' => $this->shai->id, 'business_name' => 'Hills Farm']);

        $nov = $this->invoice($acme, '2026-11-01', 1000);
        $oct = $this->invoice($acme, '2026-10-01', 500);
        $this->receipt($acme, $oct, '2026-10-20', ['cash' => 500], 500);          // paid before the window
        $first = $this->receipt($acme, $nov, '2026-11-03', ['cash' => 400, 'cheque' => 600, 'cheque_bank' => 'GCB', 'cheque_ref' => 'CHQ-77'], 1000);
        $this->receipt($temaClient, $this->invoice($temaClient, '2026-11-01', 300), '2026-11-03', ['cash' => 300], 300);
        $this->receipt($shaiClient, null, '2026-11-15', ['momo' => 250]);

        return compact('acme', 'nov', 'first');
    }

    public function test_accounts_officer_with_all_offices_sees_every_office(): void
    {
        $this->data();
        $officer = $this->user(Role::OFFICER, Department::ACCOUNTS, $this->accra); // AccessSeeder: receipts.view for all offices

        $this->assertNull($officer->officeIdsFor('receipts'));
        $report = $this->actingAs($officer)->get('/receipt-report?' . http_build_query(self::WINDOW))->assertOk();
        $report->assertSee('Harbour Co')->assertSee('Download Excel');
        $this->actingAs($officer)->get('/receipt/field/' . $this->tema->id . '/details?' . http_build_query(self::WINDOW))->assertOk();
    }

    public function test_own_office_and_office_group_scopes(): void
    {
        $this->data();
        $assistant = $this->user(Role::ADMIN_ASSISTANT, Department::ADMINISTRATION, $this->tema); // receipts: own office
        $this->assertSame([$this->tema->id], $assistant->officeIdsFor('receipts'), 'own office: not its sub-offices');

        $manager = $this->user(Role::MANAGER, Department::ADMINISTRATION, $this->tema);           // receipts: office group
        $this->assertEqualsCanonicalizing([$this->tema->id, $this->shai->id], $manager->officeIdsFor('receipts'));
        $this->actingAs($manager)->get('/receipt/field/' . $this->accra->id . '/details?' . http_build_query(self::WINDOW))->assertForbidden();

        $nobody = User::create(['name' => 'New', 'email' => 'new@x.test', 'password' => 'x', 'field_id' => $this->tema->id]);
        Access::flush();
        $this->assertEqualsCanonicalizing([$this->tema->id, $this->shai->id], $nobody->officeIdsFor('receipts'), 'no grants yet: as before the switch-over');
    }

    public function test_the_whole_report_downloads_as_one_workbook(): void
    {
        $this->data();
        $fm = $this->user(Role::FINANCE_MANAGER, Department::ACCOUNTS, $this->accra);

        $response = $this->actingAs($fm)->get('/receipt-report?' . http_build_query(self::WINDOW + ['export' => 'xlsx']))->assertOk();
        $this->assertStringContainsString('Receipts_report_2026-11-01_to_2026-11-30.xlsx', $response->headers->get('content-disposition'));

        $book = $this->load($response);
        $this->assertSame(['Summary', 'By field office', 'By invoice month', 'Receipts', 'Top clients', 'Top collectors'], $book->getSheetNames());

        $receipts = $book->getSheetByName('Receipts')->toArray(null, true, false);
        $head = array_search('Receipt date', array_column($receipts, 0), true);
        $rows = array_slice($receipts, $head + 1, 3);
        $this->assertSame(['Acme Ltd', 'Harbour Co', 'Hills Farm'], array_column($rows, 3), 'every office, oldest first; October receipt left out');
        $this->assertSame([1000.0, 300.0, 250.0], array_map('floatval', array_column($rows, 15)), 'received');
        $this->assertSame('GCB', $rows[0][9]);
        $this->assertStringContainsString('Total (3 receipts)', (string) $receipts[$head + 4][0]);

        $offices = array_column($book->getSheetByName('By field office')->toArray(null, true, false), 0);
        foreach (['Accra', 'Tema', 'Shai Hills'] as $name) {
            $this->assertContains($name, $offices);
        }
    }

    public function test_field_office_drill_down_shows_paid_on_dates_and_receipts_by_mode(): void
    {
        ['acme' => $acme] = $this->data();
        $fm = $this->user(Role::FINANCE_MANAGER, Department::ACCOUNTS, $this->accra);
        $q = http_build_query(self::WINDOW);

        // Clients tab: Acme's November invoice was paid on 3 Nov.
        $clients = $this->actingAs($fm)->getJson('/receipt/field/' . $this->accra->id . '/details?' . $q)->assertOk()->json('clients');
        $this->assertSame(['2026-11-03'], collect($clients)->firstWhere('id', $acme->id)['paid_on']);

        // Receipts tab: one receipt, split cash + cheque, counted under both modes.
        $data = $this->actingAs($fm)->getJson('/receipt/field/' . $this->accra->id . '/receipt-details?' . $q)->assertOk()->json();
        $this->assertCount(1, $data['receipts']);
        $this->assertSame(['cash', 'cheque'], $data['receipts'][0]['modes']);
        $this->assertStringContainsString('(Nov 2026)', $data['receipts'][0]['invoices']);
        $this->assertSame(['label' => 'Cash', 'cnt' => 1, 'total' => 400], $data['modes']['cash']);
        $this->assertSame(['label' => 'Cheque', 'cnt' => 1, 'total' => 600], $data['modes']['cheque']);
        $this->assertSame(0, $data['modes']['momo']['cnt']);
        $this->assertSame(['2026-11-03'], $data['days']);

        // Excel for one mode and day.
        $xlsx = $this->actingAs($fm)->get('/receipt/field/' . $this->accra->id . '/receipt-details?' . $q . '&export=xlsx&mode=cheque&day=2026-11-03')->assertOk();
        $this->assertStringContainsString('Receipts_accra_2026-11-03_cheque.xlsx', $xlsx->headers->get('content-disposition'));
        $sheet = $this->load($xlsx)->getActiveSheet()->toArray(null, true, false);
        $this->assertStringContainsString('Cheque receipts on 03 Nov 2026', (string) $sheet[0][0]);

        $none = $this->actingAs($fm)->get('/receipt/field/' . $this->accra->id . '/receipt-details?' . $q . '&export=xlsx&mode=momo')->assertOk();
        $rows = $this->load($none)->getActiveSheet()->toArray(null, true, false);
        $this->assertStringContainsString('Total (0 receipts)', (string) end($rows)[0]);
    }

    public function test_office_drill_down_excel_has_paid_on(): void
    {
        $this->data();
        $fm = $this->user(Role::FINANCE_MANAGER, Department::ACCOUNTS, $this->accra);
        $xlsx = $this->actingAs($fm)->get('/receipt/field/' . $this->accra->id . '/details?' . http_build_query(self::WINDOW) . '&export=xlsx')->assertOk();
        $rows = $this->load($xlsx)->getActiveSheet()->toArray(null, true, false);
        $this->assertSame('Paid on (receipt dates)', $rows[12][12]);
        $this->assertSame('03 Nov 2026', $rows[13][12]);
    }

    private function load($response): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        return IOFactory::load($response->baseResponse->getFile()->getPathname());
    }
}

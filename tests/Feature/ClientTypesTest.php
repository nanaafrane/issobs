<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Client;
use App\Models\Department;
use App\Models\Field;
use App\Models\Role;
use App\Models\User;
use App\Support\ClientType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Standard clients vs state institutions: one rule (state_institution = '1'), an
 * All / Standard / State switch on every client list and report, split totals, a "State"
 * badge, and a Client type column in the Excel downloads.
 */
class ClientTypesTest extends TestCase
{
    use RefreshDatabase;

    private User $fm;
    private Field $accra;
    private Client $harbour;   // standard, saved by the form (null)
    private Client $cedi;      // standard, imported ('0')
    private Client $ports;     // state institution

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-20 10:00:00');
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        $this->accra = Field::forceCreate(['name' => 'Accra']);
        $this->fm = User::create(['name' => 'FM', 'email' => 'fm@x.test', 'password' => 'x', 'field_id' => $this->accra->id,
            'role_id' => Role::idOf(Role::FINANCE_MANAGER), 'department_id' => Department::idOf(Department::ACCOUNTS)]);
        $mk = fn ($name, $state) => tap(Client::factory()->create(['field_id' => $this->accra->id, 'business_name' => $name, 'status' => 'active', 'ho_status' => 'approved']),
            fn ($c) => DB::table('clients')->where('id', $c->id)->update(['state_institution' => $state]))->fresh();
        $this->harbour = $mk('Harbour Co', null);
        $this->cedi = $mk('Cedi Mart', '0');
        $this->ports = $mk('Ghana Ports Authority', '1');
        $this->mysqlFunctionsForSqlite();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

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

    /** November: Harbour billed 1000 paid 600, Cedi billed 500 unpaid, Ports billed 3000 paid 3000. */
    private function money(): void
    {
        foreach ([[$this->harbour, 1000, 600], [$this->cedi, 500, 0], [$this->ports, 3000, 3000]] as [$c, $billed, $paid]) {
            $inv = DB::table('invoices')->insertGetId(['client_id' => $c->id, 'invoice_month' => '2026-11-01', 'total' => $billed,
                'balance' => $billed - $paid, 'status' => $paid >= $billed ? 'completed' : ($paid > 0 ? 'uncompleted' : 'unpaid'), 'user_id' => $this->fm->id,
                'due_date' => '2026-12-31', 'created_at' => now(), 'updated_at' => now()]);
            if ($paid) {
                $r = DB::table('receipts')->insertGetId(['client_id' => $c->id, 'invoice_id' => $inv, 'ho_status' => 'approved', 'bran_status' => 'approved',
                    'receipt_month' => '2026-11-10', 'status' => 'completed', 'cash_amount' => $paid, 'user_id' => $this->fm->id, 'total' => $paid, 'wht_amount' => $c === $this->ports ? 150 : 0,
                    'created_at' => now(), 'updated_at' => now()]);
                DB::table('receipt_allocations')->insert(['receipt_id' => $r, 'invoice_id' => $inv, 'client_id' => $c->id, 'amount_applied' => $paid, 'settled' => $paid, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    private const NOV = ['period' => 'monthly', 'date' => '2026-11-15'];

    public function test_the_rule_and_the_data_clean_up(): void
    {
        $this->assertSame([ClientType::STANDARD, ClientType::STANDARD, ClientType::STATE], [ClientType::of($this->harbour), ClientType::of($this->cedi), ClientType::of($this->ports)]);
        DB::table('clients')->where('id', $this->harbour->id)->update(['state_institution' => 'Yes']);
        (require database_path('migrations/2026_12_11_090000_normalise_clients_state_institution.php'))->up();
        $this->assertSame(['1', '0', '1'], [$this->harbour->fresh()->state_institution, $this->cedi->fresh()->state_institution, $this->ports->fresh()->state_institution]);
    }

    public function test_client_form_saves_and_can_untick_state_institution(): void
    {
        $this->actingAs($this->fm)->put('/client/' . $this->ports->id, ['business_name' => 'Ghana Ports Authority', 'name' => 'GPHA', 'phone_number' => '0240000000',
            'field_id' => $this->accra->id, 'rate' => 5000, 'start_date' => '2026-01-01'])->assertSessionHasNoErrors();
        $this->assertSame('0', $this->ports->fresh()->state_institution, 'unticking the box makes it standard again');
    }

    public function test_client_lists(): void
    {
        $page = $this->actingAs($this->fm)->get('/client')->assertOk();
        $this->assertSame(2, $page->viewData('standardClients')->count(), 'the imported "0" client is in the Standard tab');
        $this->assertSame(1, $page->viewData('stateClients')->count());

        DB::table('clients')->update(['status' => 'terminated']);
        $this->actingAs($this->fm)->get('/clientTerminated?type=state')->assertOk()
            ->assertSee('Ghana Ports Authority')->assertDontSee('Cedi Mart')->assertSee('State institutions');
    }

    public function test_invoice_report_switch_and_split(): void
    {
        $this->money();
        $all = $this->actingAs($this->fm)->get('/invoice-report?' . http_build_query(self::NOV))->assertOk();
        $this->assertSame(4500.0, (float) $all->viewData('total'));
        $this->assertSame(['all' => 3, 'standard' => 2, 'state' => 1], $all->viewData('typeCounts'));
        $this->assertSame(1500.0, $all->viewData('typeSplit')['standard']['total']);
        $this->assertSame(900.0, $all->viewData('owedSplit')['standard']['owed']);
        $all->assertSee('Standard GH₵ 1,500.00 (33%)', false);

        $state = $this->actingAs($this->fm)->get('/invoice-report?' . http_build_query(self::NOV + ['type' => 'state']))->assertOk();
        $this->assertSame(3000.0, (float) $state->viewData('total'));
        $this->assertSame(0.0, $state->viewData('outstanding')['owed']);
        $state->assertSee('type=state', false);   // links and drill-downs keep the switch
    }

    public function test_outstanding_invoices_filter_and_excel(): void
    {
        $this->money();
        $this->actingAs($this->fm)->get('/invoices/outstanding?' . http_build_query(self::NOV + ['type' => 'standard']))->assertOk()
            ->assertSee('Cedi Mart')->assertSee('Harbour Co')->assertDontSee('Ghana Ports Authority');

        $xlsx = $this->actingAs($this->fm)->get('/invoices/outstanding?' . http_build_query(self::NOV + ['export' => 'xlsx']))->assertOk();
        $rows = $this->load($xlsx)->getActiveSheet()->toArray(null, true, false);
        $this->assertSame('Client type', $rows[3][3]);
        $labels = array_column($rows, 0);
        $this->assertContains('Standard', $labels);
        $this->assertContains('State institutions', $labels);
    }

    public function test_invoice_and_receipt_lists_filter_and_export(): void
    {
        $this->money();
        $data = $this->actingAs($this->fm)->getJson('/invoice/data?client_type=state&draw=1')->assertOk()->json('data');
        $this->assertCount(1, $data);
        $this->assertStringContainsString('State</span>', $data[0]['client_name']);
        $this->actingAs($this->fm)->get('/invoice?type=state')->assertOk()->assertSee('const CLIENT_TYPE = "state"', false);

        $xlsx = $this->actingAs($this->fm)->get('/invoice/export?client_type=standard');
        $rows = $this->load($xlsx)->getActiveSheet()->toArray(null, true, false);
        $this->assertSame('Client type', $rows[0][3]);
        $this->assertSame(['Standard'], array_values(array_unique(array_column(array_slice($rows, 1), 3))));

        $receipts = $this->actingAs($this->fm)->getJson('/receipt/data?client_type=standard&draw=1')->assertOk()->json('data');
        $this->assertCount(1, $receipts);
        $this->assertStringNotContainsString('State</span>', $receipts[0]['client_name']);
    }

    public function test_receipt_report_switch_split_and_excel(): void
    {
        $this->money();
        $all = $this->actingAs($this->fm)->get('/receipt-report?' . http_build_query(self::NOV))->assertOk();
        $this->assertSame(3600.0, round((float) $all->viewData('totals')->received, 2));
        $this->assertSame(['all' => 2, 'standard' => 1, 'state' => 1], $all->viewData('typeCounts'));
        $this->assertSame(600.0, $all->viewData('typeSplit')['standard']['received']);

        $state = $this->actingAs($this->fm)->get('/receipt-report?' . http_build_query(self::NOV + ['type' => 'state']))->assertOk();
        $this->assertSame(3000.0, round((float) $state->viewData('totals')->received, 2));

        $book = $this->load($this->actingAs($this->fm)->get('/receipt-report?' . http_build_query(self::NOV + ['export' => 'xlsx'])));
        $offices = $book->getSheetByName('All field offices')->toArray(null, true, false);
        $this->assertSame(['   from standard clients', 1, 600.0], [$offices[7][0], (int) $offices[7][1], (float) $offices[7][2]]);
        $this->assertSame(['   owed by standard clients', 2, 900.0], [$offices[12][0], (int) $offices[12][1], (float) $offices[12][2]]);
        $h = array_flip($offices[16]);
        $this->assertArrayHasKey('Client type', $h);
        $ports = collect(array_slice($offices, 17, 3))->firstWhere(0, 'Ghana Ports Authority');
        $this->assertSame('State', $ports[$h['Client type']]);

        $all = $book->getSheetByName('All receipts')->toArray(null, true, false);
        $labels = array_map(fn ($r) => (string) $r[0], $all);
        $this->assertNotEmpty(preg_grep('/^Standard \(1\)$/', $labels));
        $this->assertNotEmpty(preg_grep('/^State institutions \(1\)$/', $labels));
    }

    public function test_receipt_pages_pending_payment_modes_voided_and_cheques(): void
    {
        $this->money();
        $this->actingAs($this->fm)->get('/receiptCashPayment?type=state')->assertOk()->assertSee('Ghana Ports Authority')->assertDontSee('Harbour Co');
        $this->actingAs($this->fm)->get('/receiptWHTPayment?type=standard')->assertOk()->assertDontSee('Ghana Ports Authority');
        DB::table('receipts')->update(['ho_status' => 'pending']);
        $this->actingAs($this->fm)->get('/receiptPending?type=standard')->assertOk()->assertSee('Harbour Co')->assertDontSee('Ghana Ports Authority');
        $this->actingAs($this->fm)->get('/receipt-voided')->assertOk()->assertSee('All clients');

        $bank = Bank::forceCreate(['name' => 'GCB', 'branch' => 'x', 'acc_number' => '1', 'kind' => 'bank', 'total' => 0]);
        DB::table('receipts')->update(['ho_status' => 'approved', 'cheque_amount' => 100, 'cheque_status' => 'in_hand', 'cheque_to_bank_id' => $bank->id, 'cheque_deposit_on' => '2026-11-20']);
        $page = $this->actingAs($this->fm)->get('/cheques?type=state')->assertOk();
        $this->assertSame(1, $page->viewData('inHand')->count());
        $page->assertSee('Ghana Ports Authority')->assertSee('>State</span>', false);
    }

    public function test_aged_receivables_and_legacy_invoice_pages(): void
    {
        $this->money();
        $all = $this->actingAs($this->fm)->get('/receivables/aged')->assertOk();
        $this->assertSame(900.0, $all->viewData('report')['split']['standard']['owed']);
        $this->actingAs($this->fm)->get('/receivables/aged?type=state')->assertOk()->assertDontSee('Harbour Co');
        $this->actingAs($this->fm)->get('/receivables/aged?type=standard')->assertOk()->assertSee('Harbour Co')->assertSee('Cedi Mart');

        $this->actingAs($this->fm)->get('/invoiceOutstanding?type=state')->assertOk()->assertDontSee('Cedi Mart');
        $this->actingAs($this->fm)->get('/partPaymentOutstanding')->assertOk()->assertSee('Harbour Co');
    }

    private function load($response): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        return IOFactory::load($response->baseResponse->getFile()->getPathname());
    }
}

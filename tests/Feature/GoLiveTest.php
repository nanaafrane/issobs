<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Client;
use App\Models\Collection;
use App\Models\Creditor;
use App\Models\DataImport;
use App\Models\Department;
use App\Models\Field;
use App\Models\Invoice;
use App\Models\Role;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Banking\DepositBook;
use App\Support\Access\Access;
use App\Support\Company;
use App\Support\GoLive;
use Carbon\Carbon;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Creditors, cash waiting to be banked and vehicles; then the onboarding hub, reconciling
 * with the old system, the two sign-offs, going live and the lock that follows.
 */
class GoLiveTest extends TestCase
{
    use RefreshDatabase;

    private User $fm;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();
        config(['access.mode' => 'off']);
        Storage::fake('local');
        Carbon::setTestNow('2027-01-10 09:00:00');

        foreach (['System', 'Accounts', 'Administration'] as $name) {
            Department::create(['name' => $name]);
        }
        foreach (['Administrator', 'Finance Manager', 'Director', 'Invoice'] as $name) {
            Role::create(['name' => $name]);
        }
        $this->seed(AccessSeeder::class);
        Access::flush();
        Company::save(['legal_name' => 'ACME GUARDS', 'employee_prefix' => 'ACM', 'invoice_prefix' => 'ACMi', 'receipt_prefix' => 'ACMR', 'prefixes_saved' => '1', 'cutover_date' => '2026-12-31']);
        Field::forceCreate(['id' => 1, 'name' => 'Tema']);

        $make = fn (string $dept, string $role, string $email) => User::create([
            'name' => $role, 'email' => $email, 'password' => Hash::make('x'), 'field_id' => 1,
            'department_id' => Department::where('name', $dept)->value('id'), 'role_id' => Role::where('name', $role)->value('id'),
        ]);
        $this->fm = $make('Accounts', 'Finance Manager', 'fm@example.test');
        $this->director = $make('Administration', 'Director', 'dir@example.test');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function file(string $type, array $rows): UploadedFile
    {
        $download = $this->actingAs($this->fm)->get(route('setup.import.template', $type))->assertOk();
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

    private function import(string $type, array $rows, array $form = []): array
    {
        $this->actingAs($this->fm)->post(route('setup.import.preview', $type), ['file' => $this->file($type, $rows)] + $form)->assertRedirect();
        $import = DataImport::where('type', $type)->latest('id')->firstOrFail();

        return [$import, $this->actingAs($this->fm)->get(route('setup.import.show', [$type, $import]))->assertOk()];
    }

    private function confirm(string $type, DataImport $import): DataImport
    {
        $this->actingAs($this->fm)->post(route('setup.import.confirm', [$type, $import]))->assertRedirect(route('setup.import.type', $type));

        return $import->fresh();
    }

    public function test_creditors(): void
    {
        [$import, $page] = $this->import('creditors', [
            ['Creditor name' => 'GCB working-capital loan', 'Kind' => 'Lender (bank / institution)', 'Owed at cut-over (GH₵)' => '80,000'],
            ['Creditor name' => 'Mr K. Mensah', 'Kind' => 'director', 'Owed at cut-over (GH₵)' => '8,300', 'Balance date' => '30/12/2026'],
            ['Creditor name' => 'mr k mensah', 'Kind' => 'Director'],
            ['Creditor name' => 'Uncle', 'Kind' => 'Family', 'Owed at cut-over (GH₵)' => '-1'],
        ], ['expected_total' => '88300']);
        $page->assertSee('is also on row 4')->assertSee('is not one of')->assertSee('0 or more')->assertSee('Matches your records');

        $this->confirm('creditors', $import);
        $gcb = Creditor::where('name', 'GCB working-capital loan')->sole();
        $this->assertSame(['lender', 80000.0, 80000.0, '2026-12-31'], [$gcb->kind, (float) $gcb->opening_balance, (float) $gcb->balance, $gcb->opening_date->toDateString()]);
        $this->assertSame('2026-12-30', Creditor::where('name', 'Mr K. Mensah')->value('opening_date')->toDateString());
    }

    public function test_cash_waiting_to_be_banked_goes_through_bank_deposit(): void
    {
        $bank = Bank::create(['kind' => 'bank', 'name' => 'GCB', 'acc_number' => '1', 'branch' => 'Ring Road', 'opening_balance' => 0]);

        [$import, $page] = $this->import('undeposited_cash', [
            ['Office' => 'Tema', 'Cash (GH₵)' => '3,200', 'MoMo (GH₵)' => '450', 'Collected on' => '28/12/2026', 'What it is' => 'Receipts R-2201 to R-2230'],
            ['Office' => 'Temma', 'Cash (GH₵)' => '100'],
            ['Office' => 'Tema'],
        ], ['expected_total' => '3650']);
        $page->assertSee('Did you mean &quot;Tema&quot;', false)->assertSee('Enter the cash, the MoMo or both')->assertSee('Matches your records');
        $this->confirm('undeposited_cash', $import);

        $c = Collection::where('origin', 'opening')->sole();
        $this->assertNull($c->receipt_id);
        $this->assertSame('2026-12-28', $c->created_at->toDateString());
        $this->assertSame(0.0, (float) $bank->fresh()->total, 'not in any bank yet');

        $waiting = app(DepositBook::class)->waiting()->firstWhere('id', $c->id);
        $this->assertSame([3200.0, 450.0, 13], [$waiting->cash_due, $waiting->momo_due, $waiting->days_waiting]);
        $this->actingAs($this->fm)->get(route('deposit.create'))->assertOk()->assertSee('Brought from the old system: Receipts R-2201 to R-2230');

        $this->actingAs($this->fm);
        app(DepositBook::class)->deposit(['bank_id' => $bank->id, 'deposit_date' => '2027-01-10', 'slip_number' => 'S1', 'cash' => [$c->id], 'momo' => [$c->id], 'momo_charge' => 5]);
        $this->assertSame(3645.0, (float) $bank->fresh()->total, '3,200 + 450 - 5 charge');
        $this->assertSame('Deposited', $c->fresh()->status);
    }

    public function test_vehicles(): void
    {
        Vehicle::create(['reg_no' => 'GR 1234-22', 'kind' => 'car', 'fuel_type' => 'super', 'field_id' => 1, 'status' => 'active']);
        [$import, $page] = $this->import('vehicles', [
            ['Registration no.' => 'gr-5678-21', 'Name' => 'Patrol 1', 'Type' => 'Pick-up', 'Fuel' => 'Diesel', 'Office' => 'Tema', 'Driver name' => 'Yaw', 'Odometer at cut-over (km)' => '145230'],
            ['Registration no.' => 'GR1234 22', 'Type' => 'Car / saloon', 'Fuel' => 'Diesel', 'Office' => 'Tema'],
            ['Registration no.' => 'GT 1-23', 'Type' => 'Boat', 'Fuel' => 'Diesel', 'Office' => 'Tema', 'Driver employee no.' => 'ACM 999'],
        ]);
        $page->assertSee('is already in the fleet')->assertSee('Type &quot;Boat&quot; is not one of', false)->assertSee('is not an employee whose role is Driver');

        $this->confirm('vehicles', $import);
        $v = Vehicle::where('name', 'Patrol 1')->sole();
        $this->assertSame([Vehicle::normaliseReg('gr-5678-21'), 'pickup', 'diesel', 145230, 'Yaw', 'active'],
            [$v->reg_no, $v->kind, $v->fuel_type, (int) $v->opening_odometer, $v->driver_name, $v->status]);
    }

    public function test_reconcile_sign_off_and_go_live(): void
    {
        Bank::create(['kind' => 'bank', 'name' => 'GCB', 'acc_number' => '1', 'branch' => 'Ring Road', 'opening_balance' => 125000]);
        $client = Client::forceCreate(['business_name' => 'Ecobank', 'field_id' => 1, 'status' => 'active', 'phone_number' => '0244000000', 'rate' => 5000]);
        Invoice::forceCreate(['client_id' => $client->id, 'origin' => 'opening', 'legacy_number' => 'INV-1', 'total' => 4500, 'sub_amount' => 4500,
            'status' => 'unpaid', 'balance' => 0, 'invoice_month' => '2026-08-01', 'due_date' => '2026-08-31']);

        // The hub: every step, the next one, the control totals.
        $this->actingAs($this->fm)->get(route('setup.import'))->assertOk()
            ->assertSee('Bring ACME GUARDS into ISSOBS')->assertSee('Continue:')->assertSee('Old figure needed');

        $page = $this->actingAs($this->fm)->get(route('setup.golive'))->assertOk();
        $page->assertSee('Old figure needed')->assertSee('Tema')->assertSee('4,500.00');   // receivables by office
        $this->assertFalse(GoLive::allMatch());

        // Figures from the old system: one is off.
        $this->actingAs($this->fm)->put(route('setup.golive.figures'), ['control' => ['receivables' => '4,600.00', 'accounts' => 'GHS 125000']])->assertRedirect();
        $this->assertSame('off', GoLive::controls()['receivables']['status']);
        $this->assertSame(-100.0, GoLive::controls()['receivables']['difference']);
        $this->assertSame('match', GoLive::controls()['credit']['status'], 'nothing on either side');
        $this->actingAs($this->director)->post(route('setup.golive.sign'))->assertSessionHasErrors('signoff');
        $this->actingAs($this->director)->put(route('setup.golive.figures'), ['control' => ['receivables' => '4500']])->assertForbidden();

        $this->actingAs($this->fm)->put(route('setup.golive.figures'), ['control' => ['receivables' => '4500', 'accounts' => '125000']]);
        $this->assertTrue(GoLive::allMatch());

        // Both sign; a change afterwards voids the sign-offs.
        $this->actingAs($this->fm)->post(route('setup.golive.sign'))->assertSessionHas('success');
        $this->actingAs($this->director)->post(route('setup.golive.sign'))->assertSessionHas('success');
        $this->assertTrue(GoLive::ready());
        Bank::create(['kind' => 'cash', 'name' => 'Petty cash', 'acc_number' => '', 'branch' => '', 'custodian' => 'Ama', 'field_id' => 1, 'opening_balance' => 50]);
        $this->assertFalse(GoLive::ready());
        $this->assertStringContainsString('to match', implode(' ', GoLive::waitingFor()));
        $this->actingAs($this->fm)->put(route('setup.golive.figures'), ['control' => ['receivables' => '4500', 'accounts' => '125050']]);
        $this->assertFalse(GoLive::ready(), 'signed for other figures');
        $this->actingAs($this->fm)->get(route('setup.golive'))->assertSee('the figures have changed since');
        $this->actingAs($this->fm)->post(route('setup.golive.sign'));
        $this->actingAs($this->director)->post(route('setup.golive.sign'));

        // Only the Finance Manager takes it live.
        $this->actingAs($this->director)->post(route('setup.golive.go'))->assertForbidden();
        $this->actingAs($this->fm)->post(route('setup.golive.go'))->assertSessionHas('success');
        $this->assertTrue(GoLive::isLive());
        $this->actingAs($this->fm)->get(route('setup.golive'))->assertSee('Live since');

        // Locked: opening balances can no longer be imported, the cut-over date stays.
        foreach (['opening_invoices', 'client_credit', 'banks', 'creditors', 'undeposited_cash'] as $type) {
            $this->actingAs($this->fm)->get(route('setup.import.template', $type))->assertForbidden();
        }
        $this->actingAs($this->fm)->get(route('setup.import.type', 'banks'))->assertSee('opening balances are locked');
        $this->actingAs($this->fm)->get(route('setup.import.template', 'services'))->assertOk();
        $this->actingAs($this->fm)->get(route('setup.import'))->assertSee('Locked: the company is live');
        $this->actingAs($this->fm)->put(route('company.settings.update'), [
            'legal_name' => 'ACME GUARDS', 'employee_prefix' => 'ACM', 'invoice_prefix' => 'ACMi', 'receipt_prefix' => 'ACMR', 'cutover_date' => '2027-01-31',
        ])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-31', Company::get('cutover_date'));
        $this->actingAs($this->fm)->post(route('setup.golive.sign'))->assertSessionHasErrors('signoff');
    }
}

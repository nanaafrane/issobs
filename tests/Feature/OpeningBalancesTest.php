<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\DataImport;
use App\Models\Department;
use App\Models\Field;
use App\Models\Invoice;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\User;
use App\Services\Receipts\ClientStatement;
use App\Services\Receipts\ReceiptRecorder;
use App\Services\Receipts\ReceiptVoider;
use App\Services\Receipts\ReceivablesAging;
use App\Support\Access\Access;
use App\Support\Company;
use Carbon\Carbon;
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
 * A new company's open invoices and client credit at the cut-over date: imported, then
 * paid, applied, aged and shown on statements like everything else in ISSOBS.
 */
class OpeningBalancesTest extends TestCase
{
    use RefreshDatabase;

    private User $fm;

    private Client $eco;

    private Client $gwc;

    protected function setUp(): void
    {
        parent::setUp();
        config(['access.mode' => 'off']);
        Storage::fake('local');
        Carbon::setTestNow('2027-01-10 09:00:00');

        foreach (['System', 'Accounts', 'Administration'] as $name) {
            Department::create(['name' => $name]);
        }
        Role::forceCreate(['id' => 1, 'name' => 'Administrator']);
        foreach (['Finance Manager', 'Director', 'Invoice'] as $name) {
            Role::create(['name' => $name]);
        }
        $this->seed(AccessSeeder::class);
        Access::flush();
        Company::save(['legal_name' => 'ACME GUARDS', 'employee_prefix' => 'ACM', 'invoice_prefix' => 'ACMi', 'receipt_prefix' => 'ACMR', 'prefixes_saved' => '1', 'cutover_date' => '2026-12-31']);

        $field = Field::forceCreate(['id' => 1, 'name' => 'Tema']);
        $this->fm = User::create([
            'name' => 'Kofi', 'email' => 'fm@example.test', 'password' => Hash::make('x'), 'field_id' => $field->id,
            'department_id' => Department::where('name', 'Accounts')->value('id'), 'role_id' => Role::where('name', 'Finance Manager')->value('id'),
        ]);
        $client = fn (array $a) => Client::forceCreate($a + ['field_id' => 1, 'status' => 'active', 'ho_status' => 'approved', 'auto_apply_credit' => false, 'phone_number' => '0244000000', 'rate' => 5000]);
        $this->eco = $client(['code' => 'ECO-014', 'business_name' => 'Ecobank', 'branch' => 'Spintex']);
        $this->gwc = $client(['code' => 'GWC-31', 'business_name' => 'Ghana Water', 'branch' => null, 'state_institution' => 1]);
        $client(['business_name' => 'Melcom', 'branch' => 'Tema']);
        $client(['business_name' => 'Melcom', 'branch' => 'Accra']);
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
        $page = $this->actingAs($this->fm)->get(route('setup.import.show', [$type, $import]))->assertOk();

        return [$import, $page];
    }

    private function confirm(string $type, DataImport $import): DataImport
    {
        $this->actingAs($this->fm)->post(route('setup.import.confirm', [$type, $import]))->assertRedirect(route('setup.import.type', $type));

        return $import->fresh();
    }

    private function importOpenInvoices(): DataImport
    {
        [$import] = $this->import('opening_invoices', [
            ['Client code' => 'ECO-014', 'Old invoice number' => 'INV-0453', 'Invoice month' => 'Aug 2026', 'Original total (GH₵)' => '12,500.00',
                'Still owed (GH₵)' => '4,500.00', 'WHT already withheld (GH₵)' => '600', 'WHT still to be withheld (GH₵)' => '337.50', 'Guards billed' => '10'],
            ['Client' => 'Ghana Water', 'Old invoice number' => 'b/f', 'Invoice month' => '09/2026', 'Original total (GH₵)' => '2000', 'Still owed (GH₵)' => '2000',
                'WHT already withheld (GH₵)' => '0', '7% VAT still to be withheld (GH₵)' => '140', 'Note' => 'Balance at 31 Dec'],
        ], ['expected_total' => '6500']);

        return $this->confirm('opening_invoices', $import);
    }

    public function test_open_invoices_are_checked_before_anything_is_saved(): void
    {
        [$import, $page] = $this->import('opening_invoices', [
            ['Client code' => 'ECO-014', 'Old invoice number' => 'INV-0453', 'Invoice month' => 'Aug 2026', 'Original total (GH₵)' => '12,500', 'Still owed (GH₵)' => '4,500'],
            ['Client code' => 'ECO-014', 'Old invoice number' => 'inv-0453', 'Invoice month' => 'Sep 2026', 'Original total (GH₵)' => '100', 'Still owed (GH₵)' => '100'],
            ['Client code' => 'ECO-014', 'Old invoice number' => 'INV-0500', 'Invoice month' => 'Jan 2027', 'Original total (GH₵)' => '100', 'Still owed (GH₵)' => '100'],
            ['Client code' => 'ECO-014', 'Old invoice number' => 'INV-0501', 'Invoice month' => 'Oct 2026', 'Original total (GH₵)' => '1000', 'Still owed (GH₵)' => '900', 'WHT already withheld (GH₵)' => '200'],
            ['Client' => 'Ecobnk (Spintex)', 'Old invoice number' => 'INV-0502', 'Invoice month' => 'Oct 2026', 'Original total (GH₵)' => '100', 'Still owed (GH₵)' => '100'],
            ['Client' => 'Melcom', 'Old invoice number' => 'INV-0503', 'Invoice month' => 'Oct 2026', 'Original total (GH₵)' => '100', 'Still owed (GH₵)' => '100'],
            ['Client code' => 'ECO-014', 'Old invoice number' => 'INV-0504', 'Invoice month' => 'Augustus', 'Original total (GH₵)' => '100', 'Still owed (GH₵)' => '0'],
            ['Client code' => 'XX-1', 'Client' => 'Melcom (Tema)', 'Old invoice number' => 'INV-0505', 'Invoice month' => 'Oct 2026', 'Original total (GH₵)' => '100', 'Still owed (GH₵)' => '100'],
        ], ['expected_total' => '4500']);

        $page->assertSee('is also on row 3')
            ->assertSee('after the cut-over date')
            ->assertSee('is more than the original total')
            ->assertSee('Did you mean &quot;Ecobank (Spintex)&quot;', false)
            ->assertSee('Several clients are called')
            ->assertSee('is not a month')
            ->assertSee('Still owed must be more than 0')
            ->assertSee('No client has the code')
            ->assertSee('Matches your records');
        $this->assertSame(0, Invoice::count());
        $this->assertSame(1, $import->fresh()->valid_rows);
    }

    public function test_open_invoices_become_invoices_that_owe_what_was_still_owed(): void
    {
        $done = $this->importOpenInvoices();
        $this->assertSame(2, $done->created_count);
        $this->assertSame(6500.0, $done->actual_total);

        $inv = Invoice::where('legacy_number', 'INV-0453')->sole();
        $this->assertTrue($inv->isOpening());
        $this->assertSame('unpaid', $inv->status);
        $this->assertSame(4500.0, (float) $inv->total);
        $this->assertSame(4500.0, $inv->outstandingAmount());
        $this->assertSame(12500.0, (float) $inv->original_total);
        $this->assertSame(7400.0, (float) $inv->paid_before_golive, '12,500 - 4,500 owed - 600 WHT');
        $this->assertSame('2026-08-01', $inv->invoice_month->toDateString());
        $this->assertSame('2026-08-31', $inv->due_date->toDateString());
        $this->assertSame('ACMi' . $inv->id . ' (old INV-0453)', $inv->displayNumber());
        $this->assertEquals(10, DB::table('invoice_data')->where('invoice_id', $inv->id)->where('counts_as_guards', true)->sum('quantity'));
        $this->assertSame(['wht' => 337.5, 'vat7' => 0.0], $inv->expectedWithholding(0.075));

        $bf = Invoice::where('client_id', $this->gwc->id)->sole();
        $this->assertSame('B/F', $bf->legacy_number);
        $this->assertSame(0.0, (float) $bf->paid_before_golive);

        // The statement debits what is owed, labelled as coming from the old system, and adds up.
        $statement = app(ClientStatement::class)->build($this->eco);
        $line = collect($statement['lines'])->firstWhere('kind', 'invoice');
        $this->assertSame('Opening invoice ACMi' . $inv->id . ' (old INV-0453) — August 2026', $line['description']);
        $this->assertStringContainsString('invoiced GH₵12,500.00 · paid GH₵7,400.00 · WHT withheld GH₵600.00', $line['details']);
        $this->assertSame(4500.0, (float) $statement['closing']);
        $this->assertTrue($statement['check']['ok']);

        // Aged receivables: August's invoice, due 31 Aug, is over 90 days late on 10 Jan.
        $aging = app(ReceivablesAging::class)->build();
        $this->assertSame(4500.0, round($aging['rows']->firstWhere('client_id', $this->eco->id)['d90plus'], 2));
        $this->assertSame(6500.0, round($aging['totals']['owed'], 2));

        // Found by its old number; not editable or copyable; the page says where it came from.
        $this->actingAs($this->fm)->get(route('invoice.show', $inv))->assertOk()->assertSee('Brought from the old system')->assertSee('certificate still to collect');
        $this->actingAs($this->fm)->get(route('invoice.edit', $inv))->assertRedirect(route('invoice.show', ['invoice' => $inv->id]))->assertSessionHas('error');
    }

    public function test_paying_an_opening_invoice_uses_the_tax_still_to_withhold(): void
    {
        $this->importOpenInvoices();
        $inv = Invoice::where('legacy_number', 'INV-0453')->sole();

        $form = $this->actingAs($this->fm)->get(route('receipt.multi.create', ['client_id' => $this->eco->id]))->assertOk();
        $form->assertSee('old INV-0453')->assertSee('data-wht="337.5"', false);

        $this->actingAs($this->fm);
        $receipt = app(ReceiptRecorder::class)->create($this->eco, [
            'mode' => ['cash'], 'cash_amount' => 4162.50, 'from' => 'Ecobank', 'receipt_month' => '2027-01-10',
            'invoices' => [$inv->id => ['applied' => null, 'wht' => 337.50, 'vat7' => 0, 'deduction' => 0]],
        ]);

        $inv->refresh();
        $this->assertSame('completed', $inv->status);
        $this->assertSame(0.0, $inv->outstandingAmount());
        $this->assertSame(4162.50, (float) $receipt->cash_amount);
        $statement = app(ClientStatement::class)->build($this->eco);
        $this->assertSame(0.0, (float) $statement['closing']);
        $this->assertTrue($statement['check']['ok']);
    }

    public function test_client_credit_is_credit_not_cash(): void
    {
        $this->importOpenInvoices();

        [$import, $page] = $this->import('client_credit', [
            ['Client code' => 'GWC-31', 'Credit (GH₵)' => '800', 'Date received' => '20/12/2026', 'Reference' => 'Old receipt R-2291'],
            ['Client code' => 'GWC-31', 'Credit (GH₵)' => '50'],                   // same client twice
            ['Client' => 'Ecobank (Spintex)', 'Credit (GH₵)' => '-5'],
        ], ['expected_total' => '800']);
        $page->assertSee('put the total on one row')->assertSee('Credit must be more than 0')->assertSee('also owes GH₵2,000.00')->assertSee('Matches your records');

        $this->confirm('client_credit', $import);
        $credit = Receipt::where('origin', 'opening')->sole();
        $this->assertSame(800.0, (float) $credit->unapplied_amount);
        $this->assertSame(800.0, (float) $credit->opening_amount);
        $this->assertSame(0.0, (float) $credit->total, 'no money received in ISSOBS');
        $this->assertSame(0, DB::table('collections')->count(), 'nothing to deposit');
        $this->assertSame(0, DB::table('bank_transactions')->count(), 'nothing in any bank');

        $statement = app(ClientStatement::class)->build($this->gwc);
        $line = collect($statement['lines'])->firstWhere('kind', 'opening_credit');
        $this->assertSame(800.0, (float) $line['credit']);
        $this->assertSame(1200.0, (float) $statement['closing'], '2,000 owed - 800 credit');
        $this->assertTrue($statement['check']['ok']);

        // Not edited like a receipt; the page explains it.
        $this->actingAs($this->fm)->get(route('receipt.show', $credit))->assertOk()->assertSee('Client credit brought from the old system');
        $this->actingAs($this->fm)->get(route('receipt.multi.edit', $credit))->assertRedirect(route('receipt.show', ['receipt' => $credit->id]));

        // A second credit for the same client is refused.
        [, $again] = $this->import('client_credit', [['Client code' => 'GWC-31', 'Credit (GH₵)' => '10']]);
        $again->assertSee('was already brought over');
    }

    public function test_credit_can_be_used_on_open_invoices_straight_away_and_voided(): void
    {
        $this->importOpenInvoices();
        [$import, $page] = $this->import('client_credit', [['Client code' => 'GWC-31', 'Credit (GH₵)' => '800']], ['apply_now' => '1']);
        $page->assertSee('Use the credit on each client');
        $this->confirm('client_credit', $import);

        $credit = Receipt::where('origin', 'opening')->sole();
        $bf = Invoice::where('client_id', $this->gwc->id)->sole();
        $this->assertSame(0.0, (float) $credit->unapplied_amount);
        $this->assertSame('uncompleted', $bf->fresh()->status);
        $this->assertSame(1200.0, $bf->fresh()->outstandingAmount());
        $this->assertSame(1200.0, (float) app(ClientStatement::class)->build($this->gwc)['closing']);

        // Voiding the credit gives the invoice back its full balance.
        $this->actingAs($this->fm);
        app(ReceiptVoider::class)->void($credit, 'Wrong amount in the old system');
        $this->assertSame(2000.0, $bf->fresh()->outstandingAmount());
        $statement = app(ClientStatement::class)->build($this->gwc);
        $this->assertSame(2000.0, (float) $statement['closing']);
        $this->assertTrue($statement['check']['ok']);
    }

    public function test_wht_certificates_to_collect(): void
    {
        $this->importOpenInvoices();
        $inv = Invoice::where('legacy_number', 'INV-0453')->sole();

        $this->actingAs($this->fm)->get(route('setup.import'))->assertSee('WHT before go-live');
        $this->actingAs($this->fm)->get(route('opening.wht'))->assertOk()->assertSee('old INV-0453')->assertSee('600.00');

        $this->actingAs($this->fm)->put(route('opening.wht.update', $inv), ['wht_certificate_ref' => 'WHT/2026/0187'])->assertSessionHas('success');
        $this->assertSame('WHT/2026/0187', $inv->fresh()->wht_certificate_ref);
        $this->actingAs($this->fm)->get(route('opening.wht'))->assertSee('Every certificate has been collected');

        $director = User::create(['name' => 'D', 'email' => 'd@example.test', 'password' => 'x',
            'department_id' => Department::where('name', 'Administration')->value('id'), 'role_id' => Role::where('name', 'Director')->value('id')]);
        $this->actingAs($director)->put(route('opening.wht.update', $inv), ['wht_certificate_ref' => 'X'])->assertForbidden();
    }
}

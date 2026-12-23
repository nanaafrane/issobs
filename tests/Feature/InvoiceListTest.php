<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Support\Access\Access;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * The invoice list as Accounts reconciles with it: what was received, withheld and is owed on each
 * invoice, and each payment's date, mode, reference and where the money is.
 */
class InvoiceListTest extends TestCase
{
    use RefreshDatabase;

    private User $fm;
    private array $inv;      // name => invoice id
    private array $rec;      // name => receipt id
    private int $gcb;
    private int $eco;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('DATE_FORMAT', fn ($d, $f) => $d === null ? null
                : date(strtr($f, ['%W' => 'l', '%e' => 'j', '%d' => 'd', '%M' => 'F', '%b' => 'M', '%Y' => 'Y', '%m' => 'm', '%H' => 'H', '%i' => 'i']), strtotime($d)), 2);
        }
        DB::table('fields')->insert([['id' => 1, 'name' => 'Accra'], ['id' => 2, 'name' => 'Tema']]);
        $this->fm = $this->user(Role::FINANCE_MANAGER, Department::ACCOUNTS, 1);
        $bank = fn ($name) => DB::table('banks')->insertGetId(['name' => $name, 'branch' => 'x', 'acc_number' => Str::random(6), 'total' => 0, 'user_id' => $this->fm->id]);
        [$this->gcb, $this->eco] = [$bank('GCB Main'), $bank('Ecobank Main')];

        $mart = $this->client('Cedi Mart', 1);
        $port = $this->client('Harbour Co', 2);
        $this->inv = [
            'oct' => $this->invoice($mart, '2026-10-01', 1000, '2026-10-31'),
            'nov' => $this->invoice($mart, '2026-11-01', 1000, '2026-11-30'),
            'dec' => $this->invoice($mart, '2026-12-01', 1000, '2026-12-31'),
            'port' => $this->invoice($port, '2026-11-01', 500, '2026-11-30'),
            'owed' => $this->invoice($port, '2026-12-01', 800, '2026-12-31'),
        ];
        // One transfer of 2,500 for three invoices (100 of WHT on October), the last one part paid.
        $this->rec['transfer'] = $this->receipt($mart, '2026-12-03', ['transfer_amount' => 2500, 'transfer_reference' => 'TRF-77', 'transfer_bank' => 'Stanbic', 'transfer_to_bank_id' => $this->gcb]);
        $this->pay('transfer', 'oct', 900, wht: 100);
        $this->pay('transfer', 'nov', 1000);
        $this->pay('transfer', 'dec', 600);
        // Cash on a slip and a cheque still in hand, on one receipt.
        $this->rec['mixed'] = $this->receipt($port, '2026-12-05', ['cash_amount' => 200, 'cheque_amount' => 100, 'cheque_reference' => 'CHQ-9', 'cheque_to_bank_id' => $this->eco, 'cheque_status' => 'in_hand']);
        $slip = DB::table('bank_deposits')->insertGetId(['bank_id' => $this->eco, 'user_id' => $this->fm->id, 'cash_amount' => 200, 'total' => 200, 'slip_number' => 'S-12', 'deposit_date' => '2026-12-06', 'created_at' => now()]);
        DB::table('collections')->insert(['receipt_id' => $this->rec['mixed'], 'cash_amount' => 200, 'field_id' => 2, 'status' => 'Deposited', 'cash_deposit_id' => $slip]);
        $this->pay('mixed', 'port', 300);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role, string $dept, int $field): User
    {
        $u = User::create(['name' => $role, 'email' => Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => $field, 'role_id' => Role::idOf($role), 'department_id' => Department::idOf($dept)]);
        Access::flush();

        return $u;
    }

    private function client(string $name, int $field): int
    {
        return (int) Client::forceCreate(['name' => $name, 'business_name' => $name, 'phone_number' => '0', 'address' => 'x', 'field_id' => $field, 'user_id' => $this->fm->id, 'status' => 'Active', 'ho_status' => 'approved'])->id;
    }

    private function invoice(int $client, string $month, float $total, string $due): int
    {
        return DB::table('invoices')->insertGetId(['client_id' => $client, 'invoice_month' => $month, 'due_date' => $due, 'total' => $total, 'status' => 'unpaid', 'user_id' => $this->fm->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function receipt(int $client, ?string $date, array $with): int
    {
        return DB::table('receipts')->insertGetId($with + ['client_id' => $client, 'receipt_month' => $date, 'ho_status' => 'approved', 'user_id' => $this->fm->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function pay(string $receipt, string $invoice, float $applied, float $wht = 0): void
    {
        DB::table('receipt_allocations')->insert(['receipt_id' => $this->rec[$receipt], 'invoice_id' => $this->inv[$invoice], 'amount_applied' => $applied, 'wht_amount' => $wht, 'settled' => $applied + $wht, 'source' => 'receipt', 'created_at' => now()]);
    }

    private function data(array $query = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->fm)->getJson(route('invoice.data', $query + ['draw' => 1, 'length' => 50]))->assertOk();
    }

    /** Names of the invoices returned, sorted. */
    private function found(array $query, ?User $as = null): array
    {
        $byId = array_flip($this->inv);

        return collect($this->data($query, $as)->json('data'))->map(fn ($r) => $byId[(int) preg_replace('/\D+/', '', strip_tags(explode('</a>', $r['invoice_id'])[0]))])->sort()->values()->all();
    }

    private function row(string $invoice, array $query = []): array
    {
        $r = collect($this->data($query)->json('data'))->first(fn ($r) => str_contains($r['invoice_id'], url('invoice', $this->inv[$invoice]) . '"'));

        return array_map(fn ($v) => trim(preg_replace('/\s+/', ' ', strip_tags((string) $v))), $r);
    }

    public function test_each_invoice_shows_its_money_and_how_it_was_paid(): void
    {
        $oct = $this->row('oct');
        $this->assertSame(['1,000.00', '900.00', '100.00', '–', 'Paid in full'], [$oct['amount'], $oct['received'], $oct['withheld'], $oct['outstanding'], $oct['status']]);
        $this->assertSame('03 Dec 2026 ' . receipt_prefix() . $this->rec['transfer'], $oct['receipt_date']);
        $this->assertSame('Transfer 2,500.00 (3 invoices)', $oct['mode'], 'the amount on the bank statement, not this invoice\'s share');
        $this->assertSame(['TRF-77 · Stanbic', 'GCB Main'], [$oct['reference'], $oct['paid_into']]);

        $port = $this->row('port');
        $this->assertSame('Cash 200.00 Cheque 100.00', $port['mode']);
        $this->assertSame('Ecobank Main, slip S-12, 06 Dec 2026 Cheque in hand, for Ecobank Main', $port['paid_into']);
        $this->assertSame(['200.00', 'Part paid'], [$port['outstanding'], $port['status']]);
        $this->assertSame(['', 'Unpaid'], [$this->row('owed')['mode'], $this->row('owed')['status']]);
    }

    public function test_cards_add_up_and_a_shared_payment_is_counted_once(): void
    {
        $s = $this->data()->json('summary');
        $this->assertEquals(['cnt' => 5, 'billed' => 4300, 'received' => 2800, 'withheld' => 100, 'owed' => 1400], $s['status']['all']);
        $this->assertSame([2, 2, 1, 1, 0], array_map(fn ($k) => $s['status'][$k]['cnt'], ['paid', 'part', 'unpaid', 'overdue', 'pending']));
        $this->assertEquals(2800, $s['payments']['total']);
        $this->assertEquals(['cash' => 200, 'cheque' => 100, 'transfer' => 2500], array_column($s['payments']['modes'], 'total', 'mode'));

        $this->assertSame(['dec', 'port'], $this->found(['status' => 'part']));
        $this->assertSame(['port'], $this->found(['status' => 'overdue']));
        $this->assertSame(5, $this->data(['status' => 'part'])->json('summary.status.all.cnt'), 'the cards do not change with the card chosen');
    }

    public function test_filters_for_reconciling_a_bank_account(): void
    {
        $this->assertSame(['dec', 'nov', 'oct'], $this->found(['mode' => 'transfer']));
        $this->assertSame(['port'], $this->found(['paid_from' => '2026-12-04', 'paid_to' => '2026-12-31']));
        $this->assertSame(['dec', 'nov', 'oct'], $this->found(['bank' => $this->gcb]));
        $this->assertSame(['port'], $this->found(['bank' => $this->eco, 'mode' => 'cash']));
        $this->assertSame([], $this->found(['bank' => $this->gcb, 'mode' => 'cheque']), 'mode and account must be the same payment');
        $this->assertSame(['port'], $this->found(['bank' => 'none']), 'the cheque in hand');
        $this->assertEquals([['mode' => 'cheque', 'label' => 'Cheque', 'cnt' => 1, 'total' => 100]], $this->data(['bank' => 'none'])->json('summary.payments.modes'));
        $this->assertSame([], $this->found(['bank' => 'none', 'mode' => 'cash']));
        if (DB::connection()->getDriverName() === 'mysql') {   // SQLite compares a date and a date-time as text
            $this->assertSame(['nov', 'port'], $this->found(['from' => '2026-11', 'to' => '2026-11']));
        }
    }

    public function test_a_bank_statement_line_finds_its_invoices(): void
    {
        $this->assertSame(['dec', 'nov', 'oct'], $this->found(['search' => ['value' => 'TRF-77']]));
        $this->assertSame(['dec', 'nov', 'oct'], $this->found(['search' => ['value' => '2,500.00']]));
        $this->assertSame(['port'], $this->found(['columns' => [12 => ['search' => ['value' => 'chq-9']]]]));
        $this->assertSame(['port'], $this->found(['columns' => [12 => ['search' => ['value' => receipt_prefix() . $this->rec['mixed']]]]]));
        $this->assertSame(['port'], $this->found(['columns' => [10 => ['search' => ['value' => '2026-12-05']]]]));
        $this->assertSame(['dec'], $this->found(['columns' => [8 => ['search' => ['value' => '400']]], 'status' => 'part', 'client_type' => 'standard']));
    }

    public function test_a_payment_not_approved_and_old_credit_say_so(): void
    {
        DB::table('receipts')->where('id', $this->rec['transfer'])->update(['ho_status' => 'pending']);
        $this->rec['old'] = $this->receipt(Client::first()->id, null, ['origin' => 'opening']);
        $this->pay('old', 'owed', 50);

        $this->assertSame('Awaiting approval, for GCB Main', $this->row('nov')['paid_into']);
        $this->assertSame(['dec', 'nov', 'oct'], $this->found(['status' => 'pending']));
        $this->assertSame(['Old-system credit', '20 Dec 2026 ' . receipt_prefix() . $this->rec['old']], [$this->row('owed')['mode'], $this->row('owed')['receipt_date']]);
    }

    public function test_only_the_offices_the_permission_covers(): void
    {
        $assistant = $this->user(Role::ADMIN_ASSISTANT, Department::ADMINISTRATION, 2);
        $this->assertSame(['owed', 'port'], $this->found([], $assistant));
        $this->assertSame(2, $this->data([], $assistant)->json('recordsTotal'));
        $this->assertSame(2, $this->actingAs($assistant)->get('/invoice')->assertOk()->viewData('typeCounts')['all']);
    }

    public function test_every_column_sorts_and_the_page_opens_with_its_filters(): void
    {
        foreach (range(0, 17) as $c) {
            $this->data(['order' => [['column' => $c, 'dir' => 'asc']]])->assertJsonCount(5, 'data');
        }
        $this->assertStringContainsString((string) $this->inv['owed'], $this->data(['order' => [['column' => 8, 'dir' => 'desc']]])->json('data.0.invoice_id'));

        $f = $this->get('/invoice?status=overdue&mode=cheque&bank=none&paid_from=2026-12-01&from=2026-13&to[]=x')->assertOk()->assertSee('GCB Main')->viewData('filters');
        $this->assertSame(['from' => '', 'to' => '', 'paid_from' => '2026-12-01', 'paid_to' => '', 'status' => 'overdue', 'mode' => 'cheque', 'bank' => 'none'], $f);
    }

    public function test_excel_has_the_invoices_and_each_payment_once(): void
    {
        $file = $this->actingAs($this->fm)->get('/invoice/export')->assertOk()->baseResponse->getFile()->getPathname();
        $book = IOFactory::load($file);
        $invoices = collect($book->getSheetByName('Invoices')->toArray(null, true, false));
        $head = array_flip($invoices->shift());
        $port = $invoices->first(fn ($r) => $r[0] === invoice_prefix() . $this->inv['port']);
        $this->assertSame(['2026-12-05', 'Cash + Cheque', 'CHQ-9'], [$port[$head['Receipt Date']], $port[$head['Mode of Payment']], $port[$head['Reference']]]);
        $this->assertEquals([300, 200], [$port[$head['Received']], $port[$head['Outstanding']]]);

        $payments = collect($book->getSheetByName('Payments')->toArray(null, true, false))->slice(1)->values();
        $this->assertSame(['Transfer', 'Cash', 'Cheque'], $payments->pluck(4)->all());
        $this->assertEquals(2800, $payments->sum(5));
        $this->assertSame(collect(['oct', 'nov', 'dec'])->map(fn ($n) => invoice_prefix() . $this->inv[$n])->implode(', '), $payments[0][12]);
        $this->assertSame('2026-12-06', $payments[1][9]);
    }
}

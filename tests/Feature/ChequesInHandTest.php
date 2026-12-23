<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Client;
use App\Models\Department;
use App\Models\Field;
use App\Models\Receipt;
use App\Models\ReceiptVoid;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A cheque stays in hand (not in any bank) until it is marked deposited on the Cheques page;
 * then it goes into the bank dated the deposit day. Planned days can be changed; a deposit
 * can be undone; a bounced cheque voids its receipt and reopens the invoice. The MoMo
 * transaction ID is optional.
 */
class ChequesInHandTest extends TestCase
{
    use RefreshDatabase;

    private User $fm;
    private Client $client;
    private Bank $gcb;
    private Bank $eco;
    private Field $tema;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        $this->tema = Field::forceCreate(['name' => 'Tema']);
        $this->fm = $this->user(Role::FINANCE_MANAGER, Department::ACCOUNTS);
        $this->client = Client::factory()->create(['field_id' => $this->tema->id, 'business_name' => 'Harbour Co']);
        $this->gcb = Bank::forceCreate(['name' => 'GCB Main', 'branch' => 'Tema', 'acc_number' => '100', 'kind' => 'bank', 'total' => 0]);
        $this->eco = Bank::forceCreate(['name' => 'Ecobank Ring Rd', 'branch' => 'Accra', 'acc_number' => '200', 'kind' => 'bank', 'total' => 0]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role, string $dept): User
    {
        return User::create(['name' => $role, 'email' => Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => $this->tema->id,
            'role_id' => Role::idOf($role), 'department_id' => Department::idOf($dept)]);
    }

    private function invoice(float $total = 1000): int
    {
        return DB::table('invoices')->insertGetId(['client_id' => $this->client->id, 'invoice_month' => '2026-12-01', 'total' => $total,
            'status' => 'unpaid', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Save a receipt through the real form endpoint. */
    private function receipt(int $invoiceId, array $payment, array $extra = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->fm)->post('/receipt-multi', array_merge([
            'client_id' => $this->client->id, 'receipt_month' => '2026-12-10', 'from' => 'Accounts clerk',
            'invoices' => [$invoiceId => ['selected' => '1']],
        ], $payment, $extra));
    }

    private function cheque(int $invoiceId, float $amount = 1000, array $extra = [], ?User $as = null): Receipt
    {
        $this->receipt($invoiceId, ['mode' => ['cheque'], 'cheque_reference' => 'CHQ-' . $invoiceId, 'cheque_amount' => $amount,
            'cheque_bank' => 'Stanbic', 'cheque_to_bank_id' => $this->gcb->id] + $extra, [], $as)->assertSessionHasNoErrors()->assertRedirect();

        return Receipt::latest('id')->firstOrFail();
    }

    private function bankLines(Bank $bank)
    {
        return DB::table('bank_transactions')->where('bank_id', $bank->id)->orderBy('id')->get();
    }

    public function test_a_cheque_stays_in_hand_and_out_of_the_bank_until_deposited(): void
    {
        $r = $this->cheque($this->invoice(), 1000, ['cheque_date' => '2026-12-12']);

        $this->assertSame(Receipt::CHEQUE_IN_HAND, $r->cheque_status);
        $this->assertSame('2026-12-12', $r->cheque_deposit_on->toDateString(), 'defaults to the later of cheque date and receipt date');
        $this->assertCount(0, $this->bankLines($this->gcb), 'not in the bank yet');
        $this->assertSame(0.0, (float) $this->gcb->fresh()->total);
        $this->assertSame('Cheque in hand', DB::table('collections')->where('receipt_id', $r->id)->value('status'));
        $this->assertSame('completed', DB::table('invoices')->value('status'), 'the invoice is paid when the cheque is received');

        // Not offered on the Bank Deposit slip as an "old cheque".
        $this->actingAs($this->fm)->get('/deposit/create')->assertOk()->assertDontSee('old cheque')->assertSee('1 cheque in hand');

        $page = $this->actingAs($this->fm)->get('/cheques')->assertOk();
        $page->assertSee('Harbour Co')->assertSee('CHQ-')->assertSee('post-dated')->assertSee('Next 7 days');
    }

    public function test_deposit_date_is_checked_and_momo_id_is_optional(): void
    {
        $this->receipt($this->invoice(), ['mode' => ['cheque'], 'cheque_reference' => 'X1', 'cheque_amount' => 500, 'cheque_bank' => 'Stanbic',
            'cheque_to_bank_id' => $this->gcb->id, 'cheque_date' => '2026-12-20', 'cheque_deposit_on' => '2026-12-15'])
            ->assertSessionHasErrors('cheque_deposit_on');

        $wallet = Bank::forceCreate(['name' => 'MoMo Wallet', 'branch' => '-', 'acc_number' => '024', 'kind' => 'momo', 'total' => 0]);
        $this->receipt($this->invoice(300), ['mode' => ['momo'], 'momo_amount' => 300, 'momo_to_bank_id' => $wallet->id])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNull(Receipt::latest('id')->first()->momo_transactin_id);
    }

    public function test_a_momo_id_can_repeat_but_a_transfer_reference_is_still_questioned(): void
    {
        $wallet = Bank::forceCreate(['name' => 'MoMo Wallet', 'branch' => '-', 'acc_number' => '024', 'kind' => 'momo', 'total' => 0]);
        foreach ([300, 200] as $amount) {
            $this->receipt($this->invoice($amount), ['mode' => ['momo'], 'momo_amount' => $amount, 'momo_to_bank_id' => $wallet->id, 'momo_transactin_id' => 'MM-77'])
                ->assertSessionHasNoErrors()->assertRedirect();
        }
        $this->assertSame(2, Receipt::where('momo_transactin_id', 'MM-77')->count());
        $this->assertSame(500.0, (float) $wallet->fresh()->total);

        // The same client and amount within minutes is still asked about.
        $this->receipt($this->invoice(200), ['mode' => ['momo'], 'momo_amount' => 200, 'momo_to_bank_id' => $wallet->id, 'momo_transactin_id' => 'MM-77'])
            ->assertSessionHasErrors('duplicate');

        $transfer = fn (float $amount) => $this->receipt($this->invoice($amount), ['mode' => ['transfer'], 'transfer_amount' => $amount, 'transfer_reference' => 'TR-1',
            'transfer_bank' => 'Stanbic', 'transfer_to_bank_id' => $this->gcb->id]);
        $transfer(410)->assertSessionHasNoErrors();
        $transfer(420)->assertSessionHasErrors('duplicate');
    }

    public function test_marking_deposited_posts_to_the_bank_on_the_deposit_day(): void
    {
        $a = $this->cheque($this->invoice(), 1000);
        $b = $this->cheque($this->invoice(), 400);

        $this->actingAs($this->fm)->post('/cheques/deposit', ['receipts' => [$a->id, $b->id], 'deposit_day' => '2026-12-09'])
            ->assertSessionHasNoErrors()->assertRedirect('/cheques');

        $lines = $this->bankLines($this->gcb);
        $this->assertCount(2, $lines);
        $this->assertSame(['2026-12-09', '2026-12-09'], $lines->map(fn ($l) => substr($l->entry_date, 0, 10))->all(), 'dated the day it went to the bank');
        $this->assertSame(1400.0, (float) $this->gcb->fresh()->total);
        $this->assertSame(Receipt::CHEQUE_DEPOSITED, $a->fresh()->cheque_status);
        $this->assertSame($this->fm->id, (int) $a->fresh()->cheque_deposited_by);
        $this->assertSame('Banked', DB::table('collections')->where('receipt_id', $a->id)->value('status'));

        // Depositing again does nothing twice.
        $this->actingAs($this->fm)->post('/cheques/deposit', ['receipts' => [$a->id], 'deposit_day' => '2026-12-10'])->assertSessionHasErrors('receipts');
        $this->assertSame(1400.0, (float) $this->gcb->fresh()->total);
    }

    public function test_deposit_into_another_bank_and_the_rules_on_dates_and_approval(): void
    {
        $post = $this->cheque($this->invoice(), 700, ['cheque_date' => '2026-12-15']);
        $this->actingAs($this->fm)->post('/cheques/deposit', ['receipts' => [$post->id], 'deposit_day' => '2026-12-10'])
            ->assertSessionHasErrors('deposit_day');                         // before the date on the cheque
        $this->actingAs($this->fm)->post('/cheques/deposit', ['receipts' => [$post->id], 'deposit_day' => '2026-12-11'])
            ->assertSessionHasErrors('deposit_day');                         // in the future

        $r = $this->cheque($this->invoice(), 250);
        $this->actingAs($this->fm)->post('/cheques/deposit', ['receipts' => [$r->id], 'deposit_day' => '2026-12-10', 'bank_id' => $this->eco->id])
            ->assertSessionHasNoErrors();
        $this->assertSame(250.0, (float) $this->eco->fresh()->total);
        $this->assertSame(0.0, (float) $this->gcb->fresh()->total);
        $this->assertSame($this->eco->id, (int) $r->fresh()->cheque_to_bank_id);

        // Awaiting head-office approval: can't be banked yet.
        $pending = $this->cheque($this->invoice(), 90);
        $pending->forceFill(['ho_status' => 'pending'])->save();
        $this->actingAs($this->fm)->post('/cheques/deposit', ['receipts' => [$pending->id], 'deposit_day' => '2026-12-10'])
            ->assertSessionHasErrors('receipts');
    }

    public function test_reschedule_and_undo(): void
    {
        $r = $this->cheque($this->invoice(), 1000, ['cheque_date' => '2026-12-12']);
        $this->actingAs($this->fm)->post('/cheques/reschedule', ['receipts' => [$r->id], 'reschedule_day' => '2026-12-11'])
            ->assertSessionHasErrors('reschedule_day');                      // before the cheque date
        $this->actingAs($this->fm)->post('/cheques/reschedule', ['receipts' => [$r->id], 'reschedule_day' => '2026-12-18'])
            ->assertSessionHasNoErrors();
        $this->assertSame('2026-12-18', $r->fresh()->cheque_deposit_on->toDateString());

        Carbon::setTestNow('2026-12-18 09:00:00');
        $this->actingAs($this->fm)->post('/cheques/deposit', ['receipts' => [$r->id], 'deposit_day' => '2026-12-18'])->assertSessionHasNoErrors();
        $this->assertSame(1000.0, (float) $this->gcb->fresh()->total);

        $this->actingAs($this->fm)->post('/cheques/' . $r->id . '/undo-deposit')->assertSessionHasNoErrors();
        $this->assertSame(0.0, (float) $this->gcb->fresh()->total);
        $this->assertSame(Receipt::CHEQUE_IN_HAND, $r->fresh()->cheque_status);
        $this->assertStringContainsString('deposit undone', $this->bankLines($this->gcb)->last()->narration);
    }

    public function test_editing_before_approval_changes_the_planned_day_and_a_deposited_cheque_stays_deposited(): void
    {
        $inv = $this->invoice();
        $r = $this->cheque($inv, 1000);
        $this->actingAs($this->fm)->put('/receipt/' . $r->id, [
            'client_id' => $this->client->id, 'receipt_month' => '2026-12-10', 'from' => 'Accounts clerk',
            'invoices' => [$inv => ['selected' => '1']], 'mode' => ['cheque'], 'cheque_reference' => 'CHQ-' . $inv, 'cheque_amount' => 1000,
            'cheque_bank' => 'Stanbic', 'cheque_to_bank_id' => $this->gcb->id, 'cheque_deposit_on' => '2026-12-14',
        ])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-14', $r->fresh()->cheque_deposit_on->toDateString());

        $this->actingAs($this->fm)->post('/cheques/deposit', ['receipts' => [$r->id], 'deposit_day' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->actingAs($this->fm)->put('/receipt/' . $r->id, [
            'client_id' => $this->client->id, 'receipt_month' => '2026-12-10', 'from' => 'Finance',
            'invoices' => [$inv => ['selected' => '1']], 'mode' => ['cheque'], 'cheque_reference' => 'CHQ-' . $inv, 'cheque_amount' => 1000,
            'cheque_bank' => 'Stanbic', 'cheque_to_bank_id' => $this->gcb->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame(Receipt::CHEQUE_DEPOSITED, $r->fresh()->cheque_status);
        $this->assertSame(1000.0, (float) $this->gcb->fresh()->total, 'still in the bank once');
    }

    public function test_a_bounced_cheque_voids_the_receipt_reopens_the_invoice_and_leaves_the_bank(): void
    {
        $inv = $this->invoice();
        $r = $this->cheque($inv, 1000);
        $this->actingAs($this->fm)->post('/cheques/deposit', ['receipts' => [$r->id], 'deposit_day' => '2026-12-10']);
        $this->assertSame(1000.0, (float) $this->gcb->fresh()->total);

        $this->actingAs($this->fm)->post('/cheques/' . $r->id . '/bounce', ['bounce_reason' => 'Insufficient funds'])->assertSessionHasNoErrors();

        $this->assertNull(Receipt::find($r->id));
        $void = ReceiptVoid::where('receipt_id', $r->id)->firstOrFail();
        $this->assertSame(ReceiptVoid::BOUNCED, $void->kind);
        $this->assertStringContainsString('bounced: Insufficient funds', $void->reason);
        $this->assertSame(0.0, (float) $this->gcb->fresh()->total);
        $this->assertStringContainsString('cheque bounced', $this->bankLines($this->gcb)->last()->narration);
        $this->assertSame('unpaid', DB::table('invoices')->where('id', $inv)->value('status'));
        $this->actingAs($this->fm)->get('/receipt-voided')->assertOk()->assertSee('Cheque bounced');

        // A cheque still in hand can bounce too (nothing to take out of the bank).
        $r2 = $this->cheque($this->invoice(), 300);
        $this->actingAs($this->fm)->post('/cheques/' . $r2->id . '/bounce', ['bounce_reason' => 'Stopped by drawer'])->assertSessionHasNoErrors();
        $this->assertSame(0.0, (float) $this->gcb->fresh()->total);
    }

    public function test_a_receipt_also_paid_in_cash_is_edited_instead_of_bounced(): void
    {
        $this->receipt($this->invoice(), ['mode' => ['cheque', 'cash'], 'cash_amount' => 200, 'cheque_reference' => 'MIX', 'cheque_amount' => 800,
            'cheque_bank' => 'Stanbic', 'cheque_to_bank_id' => $this->gcb->id])->assertSessionHasNoErrors();
        $r = Receipt::latest('id')->first();
        $this->assertSame(Receipt::CHEQUE_IN_HAND, $r->cheque_status);
        $this->assertSame('undeposited', DB::table('collections')->where('receipt_id', $r->id)->value('status'), 'the cash still goes to Bank Deposit');

        $this->actingAs($this->fm)->post('/cheques/' . $r->id . '/bounce', ['bounce_reason' => 'Insufficient funds'])->assertSessionHasErrors('receipts');
        $this->assertNotNull(Receipt::find($r->id));
    }

    public function test_existing_cheques_are_sorted_out_by_the_migration(): void
    {
        $mk = fn (array $a) => DB::table('receipts')->insertGetId($a + ['client_id' => $this->client->id, 'ho_status' => 'approved', 'cheque_amount' => 100,
            'receipt_month' => '2026-11-20', 'created_at' => now(), 'updated_at' => now()]);
        $posted = $mk(['cheque_to_bank_id' => $this->gcb->id]);
        DB::table('bank_transactions')->insert(['bank_id' => $this->gcb->id, 'receipt_id' => $posted, 'channel' => 'cheque', 'credit' => 100,
            'balance' => 100, 'entry_date' => '2026-11-21', 'created_at' => now(), 'updated_at' => now()]);
        $waiting = $mk(['cheque_to_bank_id' => $this->gcb->id, 'ho_status' => 'pending']);
        $old = $mk(['cheque_to_bank_id' => null]);                       // before October: goes through Bank Deposit

        (require database_path('migrations/2026_12_10_090000_add_cheque_deposit_tracking_to_receipts.php'))->up();

        $row = fn ($id) => DB::table('receipts')->where('id', $id)->first();
        $this->assertSame(['deposited', '2026-11-21'], [$row($posted)->cheque_status, substr($row($posted)->cheque_deposited_on, 0, 10)]);
        $this->assertSame(['in_hand', '2026-11-20'], [$row($waiting)->cheque_status, substr($row($waiting)->cheque_deposit_on, 0, 10)]);
        $this->assertNull($row($old)->cheque_status);
    }

    public function test_permissions(): void
    {
        $r = $this->cheque($this->invoice(), 1000);
        $clerk = $this->user(Role::ADMIN_ASSISTANT, Department::ADMINISTRATION);
        config(['access.mode' => 'enforce']);
        $this->actingAs($clerk)->post('/cheques/deposit', ['receipts' => [$r->id], 'deposit_day' => '2026-12-10'])->assertForbidden();
        $this->actingAs($clerk)->post('/cheques/' . $r->id . '/bounce', ['bounce_reason' => 'x bounced'])->assertForbidden();
        $this->assertSame(Receipt::CHEQUE_IN_HAND, $r->fresh()->cheque_status);
    }
}

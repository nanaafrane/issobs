<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Field;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Receipts › Pending lists every receipt head office has not approved. It must open even when
 * a receipt's client or invoice was deleted, or it has no creation time (imported data):
 * one such receipt used to make the whole page fail with a 500.
 */
class ReceiptPendingPageTest extends TestCase
{
    use RefreshDatabase;

    private User $fm;
    private int $receiptId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        $field = Field::forceCreate(['name' => 'Tema']);
        $this->fm = User::create(['name' => 'FM', 'email' => Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => $field->id,
            'role_id' => Role::idOf(Role::FINANCE_MANAGER), 'department_id' => Department::idOf(Department::ACCOUNTS)]);
        $client = Client::forceCreate(['name' => 'Kwame', 'business_name' => 'Harbour Ltd', 'phone_number' => '0302', 'address' => 'Tema',
            'field_id' => $field->id, 'user_id' => $this->fm->id, 'status' => 'active', 'ho_status' => 'approved', 'email' => 'k@x.test']);
        $invoice = DB::table('invoices')->insertGetId(['client_id' => $client->id, 'invoice_month' => '2026-12-01', 'due_date' => '2026-12-31',
            'sub_total' => 1000, 'sub_amount' => 1000, 'total' => 1200, 'status' => 'unpaid', 'balance' => 0, 'user_id' => $this->fm->id,
            'created_at' => now(), 'updated_at' => now()]);
        $this->receiptId = DB::table('receipts')->insertGetId(['client_id' => $client->id, 'invoice_id' => $invoice, 'total' => 1200,
            'cash_amount' => 1200, 'receipt_month' => '2026-12-09', 'ho_status' => 'pending', 'user_id' => $this->fm->id,
            'created_at' => now(), 'updated_at' => now()]);
    }

    private function open()
    {
        return $this->actingAs($this->fm)->get(route('receipt.pending'));
    }

    public function test_pending_receipts_open(): void
    {
        $this->open()->assertOk()->assertSee('Harbour Ltd');
    }

    public function test_a_receipt_whose_invoice_was_deleted_does_not_break_the_page(): void
    {
        DB::table('receipts')->where('id', $this->receiptId)->update(['invoice_id' => 999999]);
        $this->open()->assertOk();
    }

    public function test_a_receipt_whose_client_was_deleted_does_not_break_the_page(): void
    {
        DB::table('receipts')->where('id', $this->receiptId)->update(['client_id' => 999999]);
        $this->open()->assertOk();
    }

    public function test_a_receipt_with_no_creation_time_does_not_break_the_page(): void
    {
        DB::table('receipts')->where('id', $this->receiptId)->update(['created_at' => null]);
        $this->open()->assertOk();
    }
}

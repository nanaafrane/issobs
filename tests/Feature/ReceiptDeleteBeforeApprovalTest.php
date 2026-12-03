<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Field;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** A receipt head office has not approved yet can be deleted by whoever makes receipts for its office. */
class ReceiptDeleteBeforeApprovalTest extends TestCase
{
    use RefreshDatabase;

    private Field $tema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        Field::forceCreate(['name' => 'Accra']);
        $this->tema = Field::forceCreate(['name' => 'Tema']);
    }

    private function user(string $role, string $dept, ?int $field = null): User
    {
        return User::create(['name' => $role, 'email' => Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => $field ?? $this->tema->id,
            'role_id' => Role::idOf($role), 'department_id' => Department::idOf($dept)]);
    }

    private function receipt(string $hoStatus, ?int $field = null): int
    {
        $client = Client::factory()->create(['field_id' => $field ?? $this->tema->id]);

        return DB::table('receipts')->insertGetId(['client_id' => $client->id, 'ho_status' => $hoStatus, 'bran_status' => 'pending',
            'cash_amount' => 150, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_branch_deletes_a_receipt_head_office_has_not_approved(): void
    {
        $id = $this->receipt('pending');

        $this->actingAs($this->user(Role::ADMIN_ASSISTANT, Department::ADMINISTRATION))
            ->delete(route('receipt.deletePending', $id), ['void_reason' => 'Entered twice by mistake'])
            ->assertRedirect('receiptPending');

        $this->assertDatabaseMissing('receipts', ['id' => $id]);
        $this->assertDatabaseHas('receipt_voids', ['receipt_id' => $id, 'kind' => 'deleted', 'reason' => 'Entered twice by mistake']);
        $this->get(route('receipt.voided'))->assertSee('Deleted before approval');
    }

    public function test_once_approved_only_a_void(): void
    {
        $id = $this->receipt('approved');

        $this->actingAs($this->user(Role::MANAGER, Department::ADMINISTRATION))
            ->delete(route('receipt.deletePending', $id), ['void_reason' => 'Changed my mind'])
            ->assertSessionHasErrors('void_reason');

        $this->assertDatabaseHas('receipts', ['id' => $id]);
    }

    public function test_not_another_offices_receipt_and_not_without_a_reason(): void
    {
        $kumasi = Field::forceCreate(['name' => 'Kumasi']);
        $other = $this->receipt('pending', $kumasi->id);
        $assistant = $this->user(Role::ADMIN_ASSISTANT, Department::ADMINISTRATION);

        $this->actingAs($assistant)->delete(route('receipt.deletePending', $other), ['void_reason' => 'Not mine'])->assertForbidden();
        $own = $this->receipt('pending');
        $this->actingAs($assistant)->delete(route('receipt.deletePending', $own))->assertSessionHasErrors('void_reason');
        $this->assertDatabaseHas('receipts', ['id' => $other]);
        $this->assertDatabaseHas('receipts', ['id' => $own]);
    }

    public function test_read_only_roles_cannot_delete(): void
    {
        $id = $this->receipt('pending');

        $this->actingAs($this->user(Role::INTERNAL_AUDITOR, Department::ACCOUNTS))
            ->delete(route('receipt.deletePending', $id), ['void_reason' => 'Looks wrong'])->assertForbidden();
        $this->assertDatabaseHas('receipts', ['id' => $id]);
    }
}

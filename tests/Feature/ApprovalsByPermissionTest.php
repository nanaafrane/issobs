<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Field;
use App\Models\Overtime;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Support\Access\Access;
use App\Support\Approvals\ApprovalInbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Who approves follows approve_branch / approve_ho, whatever the role is called. */
class ApprovalsByPermissionTest extends TestCase
{
    use RefreshDatabase;

    private Field $tema;
    private Field $kumasi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        Field::forceCreate(['name' => 'Accra']);
        $this->tema = Field::forceCreate(['name' => 'Tema']);
        $this->kumasi = Field::forceCreate(['name' => 'Kumasi']);
    }

    /** A role made on screen: "Branch Manager", branch approval for its offices. */
    private function branchManager(int $field): User
    {
        $role = Role::firstOrCreate(['name' => 'Branch Manager']);
        foreach (['receipts.view', 'receipts.approve_branch', 'overtime.view', 'overtime.approve_branch'] as $key) {
            RolePermission::firstOrCreate(['role_id' => $role->id, 'department_id' => null, 'permission_id' => Permission::where('key', $key)->value('id')], ['scope' => 'group']);
        }
        Access::flush();

        return User::create(['name' => 'BM ' . $field, 'email' => Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => $field,
            'role_id' => $role->id, 'department_id' => Department::firstOrCreate(['name' => 'Branch'])->id]);
    }

    private function overtimeAtStage2(int $field): Overtime
    {
        $o = new Overtime();
        $o->forceFill(['field_id' => $field, 'status_1' => 'approved', 'status_2' => null]);

        return $o;
    }

    public function test_a_new_branch_manager_role_approves_its_offices(): void
    {
        $bm = $this->branchManager($this->tema->id);

        $this->assertTrue($this->overtimeAtStage2($this->tema->id)->canActOnStage($bm, 2));
        $this->assertFalse($this->overtimeAtStage2($this->kumasi->id)->canActOnStage($bm, 2), 'not their office');
        $this->assertFalse($this->overtimeAtStage2($this->tema->id)->canActOnStage($bm, 3), 'head office stage');

        $client = Client::factory()->create(['field_id' => $this->tema->id]);
        DB::table('receipts')->insert(['client_id' => $client->id, 'bran_status' => 'pending', 'ho_status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $keys = collect(ApprovalInbox::for($bm)->summary(true)['items'])->pluck('key')->all();
        $this->assertContains('receipt.branch', $keys);
        $this->assertContains('overtime.branch', $keys);
    }

    public function test_head_office_approves_stage_3_and_offices_without_a_branch_approver(): void
    {
        $fm = User::create(['name' => 'FM', 'email' => 'fm@x.test', 'password' => 'x', 'field_id' => 1,
            'role_id' => Role::idOf(Role::FINANCE_MANAGER), 'department_id' => Department::idOf(Department::ACCOUNTS)]);
        $this->branchManager($this->tema->id);

        $this->assertTrue($this->overtimeAtStage2($this->kumasi->id)->canActOnStage($fm, 2));
        $this->assertTrue($this->overtimeAtStage2($this->tema->id)->canActOnStage($fm, 3));
        $keys = collect(ApprovalInbox::for($fm)->summary(true)['items'])->pluck('key')->all();
        $this->assertNotContains('overtime.branch', $keys, 'head office is not the branch');
    }

    public function test_a_role_without_approval_rights_approves_nothing(): void
    {
        $assistant = User::create(['name' => 'AA', 'email' => 'aa@x.test', 'password' => 'x', 'field_id' => $this->tema->id,
            'role_id' => Role::idOf(Role::ADMIN_ASSISTANT), 'department_id' => Department::idOf(Department::ADMINISTRATION)]);

        $this->assertFalse($this->overtimeAtStage2($this->tema->id)->canActOnStage($assistant, 2));
        $this->assertSame([], collect(ApprovalInbox::for($assistant)->summary(true)['items'])->pluck('key')->all());
    }
}

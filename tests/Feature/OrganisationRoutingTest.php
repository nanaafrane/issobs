<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\User;
use App\Services\Receipts\ReceiptWorkflow;
use App\Support\EmployeeCreator;
use App\Support\EmployeeMovements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Who approves what, and who it is sent to, for each kind of staff, with First Watch's own
 * department and role IDs. Written before the hard-coded IDs were replaced by keys and run
 * unchanged after: the routing must be identical.
 *
 *   departments: 1 Accounts, 4 HR, 6 Operations, 7 Administration (field offices)
 *   roles:       1 Invoice, 2 Finance Manager, 3 Manager, 7 Guard, 27 Admin Assistant
 */
class OrganisationRoutingTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, User> */
    private array $u = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['access.mode' => 'off']);

        foreach ([1 => 'Accounts', 4 => 'HR', 6 => 'Operations', 7 => 'Administration', 9 => 'System'] as $id => $name) {
            Department::forceCreate(['id' => $id, 'name' => $name]);
        }
        foreach ([1 => 'Invoice', 2 => 'Finance Manager', 3 => 'Manager', 5 => 'Director', 7 => 'Guard', 27 => 'Admin Assistant', 30 => 'Officer'] as $id => $name) {
            Role::forceCreate(['id' => $id, 'name' => $name]);
        }
        // After the change, keys come from the names (as the migration does on a real install).
        // Routing follows permissions now: the standard grants (AccessSeeder) give the same routing.
        $this->seed(\Database\Seeders\AccessSeeder::class);
        if (class_exists(\App\Support\Organisation::class)) {
            \App\Support\Organisation::assignKeysByName();
        }

        $make = function (string $key, int $dept, int $role, int $field) {
            return $this->u[$key] = User::forceCreate([
                'name' => $key, 'email' => "$key@example.test", 'password' => Hash::make('x'),
                'department_id' => $dept, 'role_id' => $role, 'field_id' => $field,
            ]);
        };
        $make('invoice', 1, 1, 1);
        $make('finance', 1, 2, 1);
        $make('accountsManager', 1, 3, 1);
        $make('hrManager', 4, 3, 1);
        $make('hrAssistant', 4, 27, 2);
        $make('branchManager', 7, 3, 2);
        $make('otherBranchManager', 7, 3, 3);
        $make('branchAssistant', 7, 27, 2);
        $make('director', 1, 5, 1);
        $make('officer', 6, 30, 2);
    }

    public function test_who_adds_employees_and_who_approves_them(): void
    {
        $w = fn (string $who, bool $update = false) => EmployeeCreator::workflowFor($this->u[$who], $update);

        $this->assertSame(['status' => 'Active', 'ho_status' => 'approved', 'user_id2' => $this->u['invoice']->id], $w('invoice'));
        $this->assertSame(['ho_status' => 'pending', 'user_id2' => 'APPROVER', 'status' => 'Pending', 'bran_status' => 'approved', 'user_id1' => $this->u['branchManager']->id], $w('branchManager'));
        $this->assertSame(['bran_status' => 'pending', 'user_id1' => 'APPROVER', 'status' => 'Pending', 'assit_status' => 'pending'], $w('branchAssistant'));
        $this->assertSame(['bran_status' => 'pending', 'user_id1' => 'APPROVER', 'status' => 'Pending', 'assit_status' => 'pending'], $w('hrAssistant'));
        $this->assertSame(['bran_status' => 'pending', 'user_id1' => 'APPROVER', 'status' => 'Pending', 'assit_status' => 'pending', 'ho_status' => null], $w('hrAssistant', true));
        foreach (['finance', 'accountsManager', 'director', 'officer'] as $who) {
            $this->assertNull($w($who), "$who cannot add employees");
        }
        // Changed with employees moving to permissions: HR managers hold employees create and
        // approve_ho, so theirs are approved at head office straight away (they had no path).
        $this->assertSame(['status' => 'Active', 'ho_status' => 'approved', 'user_id2' => $this->u['hrManager']->id], $w('hrManager'));

        $names = fn (string $who) => EmployeeCreator::approversFor($this->u[$who])->pluck('name')->sort()->values()->all();
        $this->assertSame(['branchManager'], $names('branchAssistant'), 'the branch manager of the same office');
        // Head-office approvers for employees (employees.approve_ho): HR and the invoice officer.
        // The Accounts manager, who has no employee permissions, is no longer offered.
        $this->assertSame(['hrManager', 'invoice'], $names('branchManager'));
        $this->assertSame(['branchManager'], $names('hrAssistant'), 'an assistant in HR is also sent to the branch manager of their office');
        $this->assertSame([], $names('invoice'));
    }

    public function test_receipts_go_to_the_right_stage(): void
    {
        $apply = function (string $who) {
            Auth::login($this->u[$who]);
            $r = new Receipt();
            app(ReceiptWorkflow::class)->applyApproval($r, 99);

            return array_filter([
                'ho' => $r->ho_status, 'u2' => $r->user_id2, 'bran' => $r->bran_status, 'u1' => $r->user_id1, 'coll' => $r->coll_status,
            ], fn ($v) => $v !== null);
        };

        $this->assertSame(['ho' => 'approved', 'u2' => $this->u['finance']->id], $apply('finance'));
        $this->assertSame(['ho' => 'pending', 'u2' => 99, 'bran' => 'approved', 'u1' => $this->u['branchManager']->id], $apply('branchManager'));
        $this->assertSame(['ho' => 'pending', 'bran' => 'pending', 'u1' => 99, 'coll' => 'pending'], $apply('branchAssistant'));
        // Changed with receipts moving to permissions: an assistant makes receipts for their own
        // office (receipts.create, office scope), so theirs go to a branch approver first, as
        // the form already offered (the old code offered the branch manager, then skipped them).
        $this->assertSame(['ho' => 'pending', 'bran' => 'pending', 'u1' => 99, 'coll' => 'pending'], $apply('hrAssistant'));
        $this->assertSame(['ho' => 'pending'], $apply('invoice'));

        $this->assertTrue(ReceiptWorkflow::isHeadOfficeApprover($this->u['finance']));
        $this->assertFalse(ReceiptWorkflow::isHeadOfficeApprover($this->u['invoice']));
        $this->assertFalse(ReceiptWorkflow::isHeadOfficeApprover($this->u['branchManager']));
    }

    public function test_terminations_and_reinstatements(): void
    {
        foreach (['invoice' => true, 'hrManager' => true, 'finance' => false, 'branchManager' => false, 'accountsManager' => false, 'hrAssistant' => false] as $who => $decides) {
            $this->assertSame($decides, EmployeeMovements::canDecide($this->u[$who]), $who);
        }
        $this->assertSame($this->u['invoice']->id, EmployeeMovements::defaultApprover());
    }

    public function test_receipt_assign_to_lists(): void
    {
        $list = function (string $who) {
            Auth::login($this->u[$who]);
            $m = new \ReflectionMethod(\App\Http\Controllers\MultiInvoiceReceiptController::class, 'assignableStaff');

            return $m->invoke(app(\App\Http\Controllers\MultiInvoiceReceiptController::class))->pluck('name')->sort()->values()->all();
        };

        $this->assertSame(['branchManager'], $list('branchAssistant'));
        $this->assertSame(['finance'], $list('branchManager'));
        $this->assertSame([], $list('invoice'));
    }
}

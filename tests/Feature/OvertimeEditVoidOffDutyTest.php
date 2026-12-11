<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Client;
use App\Models\Department;
use App\Models\employee;
use App\Models\Overtime;
use App\Models\Role;
use App\Models\User;
use App\Support\Access\Access;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Overtime daily page:
 *  1. a guard marked Off Duty is offered as O.T cover (and the absent guard himself, when he is only off duty);
 *  2. entries are edited or deleted until Finance approves them; after that Finance voids them.
 */
class OvertimeEditVoidOffDutyTest extends TestCase
{
    use RefreshDatabase;

    private User $ops;
    private User $finance;
    private Client $home;
    private Client $other;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-20 10:00:00');
        DB::table('fields')->insert([['id' => 1, 'name' => 'Accra']]);
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        $this->ops = User::create(['name' => 'Ops Manager', 'email' => 'ops@example.test', 'password' => Hash::make('x'), 'field_id' => 1,
            'department_id' => Department::idOf(Department::OPERATIONS), 'role_id' => Role::idOf(Role::MANAGER)]);
        $this->finance = User::create(['name' => 'Finance', 'email' => 'fin@example.test', 'password' => Hash::make('x'), 'field_id' => 1,
            'department_id' => Department::idOf(Department::ACCOUNTS), 'role_id' => Role::idOf(Role::FINANCE_MANAGER)]);
        Access::flush();
        $this->home = $this->client('Home Site');
        $this->other = $this->client('Other Site');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function client(string $name): Client
    {
        return Client::forceCreate(['name' => $name, 'business_name' => $name, 'phone_number' => '000', 'address' => 'x',
            'field_id' => 1, 'user_id' => $this->ops->id, 'status' => 'Active', 'ho_status' => 'approved']);
    }

    private function guard(Client $client, string $name): employee
    {
        $g = new employee();
        $g->forceFill(['name' => $name, 'client_id' => $client->id, 'status' => 'Active', 'field_id' => 1, 'user_id' => $this->ops->id])->save();
        DB::table('client_employee')->insert(['client_id' => $client->id, 'employee_id' => $g->id, 'shift' => 'day']);

        return $g->fresh();
    }

    private function off(employee $g, Client $at): Attendance
    {
        return Attendance::create(['employee_id' => $g->id, 'client_id' => $at->id, 'work_date' => '2026-12-19', 'shift' => 'day',
            'status' => Attendance::OFF, 'source' => 'manual', 'marked_by' => $this->ops->id]);
    }

    private function entry(array $over = []): array
    {
        return $over + ['entry_date' => '2026-12-19', 'shift' => 'day', 'field_id' => 1, 'client_id' => $this->other->id,
            'type' => 'replacement', 'reason' => 'Absent', 'amount' => 30, 'pay_by' => 'cash'];
    }

    public function test_an_off_duty_guard_is_offered_as_cover_and_his_off_mark_comes_back_when_the_entry_goes(): void
    {
        $a = $this->guard($this->home, 'Off Duty Guard');
        $b = $this->guard($this->other, 'Absent Guard');
        $this->off($a, $this->home);

        $groups = $this->actingAs($this->ops)->getJson(route('overtime.lookup.availableGuards', [
            'date' => '2026-12-19', 'shift' => 'day', 'field_id' => 1, 'exclude' => $b->id,
        ]))->assertOk()->json();
        $this->assertSame('Off duty this shift (free to cover)', $groups[0]['text']);
        $this->assertSame([$a->id], array_column($groups[0]['children'], 'id'));

        $this->postJson(route('overtime.store'), $this->entry(['absent_employee_id' => $b->id, 'ot_employee_id' => $a->id]))->assertOk();
        $ot = Overtime::firstOrFail();
        // His OFF stays on his own row at his own client; nothing else is written for him.
        $cell = Attendance::where('employee_id', $a->id)->where('work_date', '2026-12-19')->where('shift', 'day')->firstOrFail();
        $this->assertSame(Attendance::OFF, $cell->status);
        $this->assertSame($this->home->id, (int) $cell->client_id);
        $this->assertSame(1, Attendance::where('employee_id', $a->id)->count());

        // ...and he shows again at the bottom of the other client's sheet, as O.T cover ("P?" until approved).
        $row = $this->coverRow($this->other, $a);
        $this->assertSame('P?', \App\Support\Attendance\MonthSheet::code($row['cells'][19]));
        $this->assertNull($this->coverRow($this->home, $a), 'No cover row at his own client.');

        // Approved: P on the cover row, counted as cover for the shift; his own row still OFF.
        $this->post(route('overtime.approve', $ot));
        $this->actingAs($this->finance)->post(route('overtime.approve', $ot));
        $this->actingAs($this->ops);
        $sheet = new \App\Support\Attendance\MonthSheet($this->other, '2026-12');
        $row = collect($sheet->rows)->first(fn ($r) => ($r['offduty_cover'] ?? false) && $r['employee']->id === $a->id);
        $this->assertSame('P', \App\Support\Attendance\MonthSheet::code($row['cells'][19]));
        $this->assertSame(1, $sheet->cover[19]['day']);
        $this->assertSame(Attendance::OFF, $cell->fresh()->status);
        $this->assertSame(Attendance::ABSENT, Attendance::where('employee_id', $b->id)->value('status'));

        // The daily page says where the cover went; the other client's sheet shows the cover row.
        $this->get(route('overtime.index', ['date' => '2026-12-19', 'field_id' => 1]))->assertOk()->assertSee('O.T: cover row (off duty)', false);
        $this->get(route('attendance.show', ['client' => $this->other->id, 'month' => '2026-12']))->assertOk()
            ->assertSee('O.T cover (off duty)', false)->assertSee('data-virtual="1"', false)->assertSee('Guards set on the sheet', false);

        // Voided: the cover row goes, the OFF stays.
        $this->actingAs($this->finance)->post(route('overtime.void', $ot), ['void_reason' => 'Wrong guard'])->assertRedirect();
        $this->assertNull($this->coverRow($this->other, $a));
        $this->assertSame(Attendance::OFF, $cell->fresh()->status);
    }

    private function coverRow(Client $client, employee $g): ?array
    {
        return collect((new \App\Support\Attendance\MonthSheet($client, '2026-12'))->rows)
            ->first(fn ($r) => ($r['offduty_cover'] ?? false) && $r['employee']->id === $g->id);
    }

    public function test_the_absent_guard_who_is_only_off_duty_can_cover_himself(): void
    {
        $a = $this->guard($this->other, 'Off Duty Guard');
        $this->off($a, $this->other);

        // Listed as cover even though he is the guard named in step 2.
        $groups = $this->actingAs($this->ops)->getJson(route('overtime.lookup.availableGuards', [
            'date' => '2026-12-19', 'shift' => 'day', 'field_id' => 1, 'exclude' => $a->id, 'reason' => 'Off Duty',
        ]))->json();
        $this->assertContains($a->id, array_column($groups[0]['children'], 'id'));
        // Not for an absence.
        $groups = $this->getJson(route('overtime.lookup.availableGuards', [
            'date' => '2026-12-19', 'shift' => 'day', 'field_id' => 1, 'exclude' => $a->id, 'reason' => 'Absent',
        ]))->json();
        $this->assertNotContains($a->id, collect($groups)->pluck('children')->flatten(1)->pluck('id')->all());

        $this->postJson(route('overtime.store'), $this->entry(['absent_employee_id' => $a->id, 'ot_employee_id' => $a->id, 'reason' => 'Off Duty']))->assertOk();
        $ot = Overtime::firstOrFail();
        $this->assertSame($a->id, (int) $ot->absent_employee_id);

        // Approved: OFF on his own row, and his cover again below it on the same sheet.
        $this->post(route('overtime.approve', $ot));
        $this->actingAs($this->finance)->post(route('overtime.approve', $ot));
        $this->assertSame(Attendance::OFF, Attendance::where('employee_id', $a->id)->value('status'));
        $this->assertSame(1, Attendance::where('employee_id', $a->id)->count());
        $sheet = new \App\Support\Attendance\MonthSheet($this->other, '2026-12');
        $rows = collect($sheet->rows)->filter(fn ($r) => $r['employee']->id === $a->id)->values();
        $this->assertCount(2, $rows);
        $this->assertSame('OFF', \App\Support\Attendance\MonthSheet::code($rows[0]['cells'][19]));
        $this->assertTrue($rows[1]['offduty_cover']);
        $this->assertSame('P', \App\Support\Attendance\MonthSheet::code($rows[1]['cells'][19]));
        $this->assertSame(1, $sheet->cover[19]['day']);
        $this->actingAs($this->ops);

        $this->postJson(route('overtime.store'), $this->entry(['absent_employee_id' => $a->id, 'ot_employee_id' => $a->id, 'entry_date' => '2026-12-18']))
            ->assertStatus(422);   // absent (not off duty): still refused
    }

    public function test_edit_and_delete_until_finance_approves_then_void(): void
    {
        $a = $this->guard($this->home, 'Cover');
        $b = $this->guard($this->other, 'Absent');
        $this->actingAs($this->ops)->postJson(route('overtime.store'), $this->entry(['absent_employee_id' => $b->id, 'ot_employee_id' => $a->id]))->assertOk();
        $ot = Overtime::firstOrFail();

        // The Edit modal loads the entry as saved.
        $this->getJson(route('overtime.edit', $ot))->assertOk()->assertJson([
            'id' => $ot->id, 'entry_date' => '2026-12-19', 'shift' => 'day', 'client_id' => $this->other->id, 'client_text' => 'Other Site',
            'absent_employee_id' => $b->id, 'ot_employee_id' => $a->id, 'reason' => 'Absent', 'amount' => '30.00', 'pay_by' => 'cash', 'reviewed' => false,
        ]);

        // Without the pop-up: the Edit link opens a page with a normal form, which saves and goes back to the entry.
        $this->get(route('overtime.edit', $ot))->assertOk()->assertSee('Edit overtime entry #' . $ot->id)
            ->assertSee('name="ot_employee_id"', false)->assertSee('value="' . $a->id . '" selected', false);
        $this->put(route('overtime.update', $ot), $this->entry(['absent_employee_id' => $b->id, 'ot_employee_id' => $a->id, 'amount' => 35]))
            ->assertRedirect(route('overtime.open', $ot->id));
        $this->assertSame('35.00', $ot->fresh()->amount);
        $this->put(route('overtime.update', $ot), $this->entry(['absent_employee_id' => $b->id, 'ot_employee_id' => null]))
            ->assertSessionHasErrors('ot_employee_id');

        // Branch review done: still editable, and goes back to branch review.
        $this->post(route('overtime.approve', $ot))->assertRedirect();
        $this->assertSame('approved', $ot->fresh()->status_2);
        $this->putJson(route('overtime.update', $ot), $this->entry(['absent_employee_id' => $b->id, 'ot_employee_id' => $a->id, 'amount' => 45]))->assertOk();
        $ot->refresh();
        $this->assertSame('45.00', $ot->amount);
        $this->assertNull($ot->status_2);

        // Finance approves: no more edit or delete, only void (by Finance).
        $this->post(route('overtime.approve', $ot));
        $this->actingAs($this->finance)->post(route('overtime.approve', $ot));
        $ot->refresh();
        $this->assertSame('approved', $ot->status_3);
        $this->assertSame(Attendance::ABSENT, Attendance::where('employee_id', $b->id)->value('status'));

        $this->actingAs($this->ops)->putJson(route('overtime.update', $ot), $this->entry(['absent_employee_id' => $b->id, 'ot_employee_id' => $a->id]))->assertForbidden();
        $this->delete(route('overtime.destroy', $ot))->assertForbidden();
        $this->getJson(route('overtime.edit', $ot))->assertForbidden()->assertJsonFragment(['message' => 'Finance has approved entry #' . $ot->id . ': it can only be voided now. Reload the page.']);
        $this->post(route('overtime.void', $ot), ['void_reason' => 'Entered twice'])->assertForbidden();

        $this->get(route('overtime.edit', $ot))->assertRedirect(route('overtime.open', $ot->id));   // edit page: approved, not editable
        $this->get(route('overtime.voidForm', $ot))->assertForbidden();   // void page: only Finance
        $this->actingAs($this->finance)->get(route('overtime.voidForm', $ot))->assertOk()->assertSee('Void overtime entry #' . $ot->id);
        $this->post(route('overtime.void', $ot), ['void_reason' => 'x'])->assertSessionHasErrors('void_reason');
        $this->post(route('overtime.void', $ot), ['void_reason' => 'Entered twice'])->assertRedirect();

        $v = Overtime::withTrashed()->find($ot->id);
        $this->assertTrue($v->trashed());
        $this->assertSame('Entered twice', $v->void_reason);
        $this->assertSame($this->finance->id, (int) $v->voided_by);
        $this->assertSame(0, Attendance::where('employee_id', $b->id)->count(), 'The sheet goes back.');
        $this->assertSame(0.0, (float) Overtime::sum('amount'));

        // Still listed on the daily page, struck through.
        $this->get(route('overtime.index', ['date' => '2026-12-19', 'field_id' => 1]))->assertOk()->assertSee('Entered twice');
    }
}

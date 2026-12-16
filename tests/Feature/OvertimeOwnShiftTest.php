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
use App\Support\Attendance\Employment;
use App\Support\Attendance\MonthSheet;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * A guard who covers on overtime still has his own shift that day (docs/guard-attendance.md, 13):
 * it is not "M", it is asked for on the overtime page, and it can be marked afterwards.
 */
class OvertimeOwnShiftTest extends TestCase
{
    use RefreshDatabase;

    private User $ops;
    private Client $home;
    private Client $other;
    private employee $cover;    // day guard at Home
    private employee $absent;   // night guard at Other

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-20 10:00:00');
        Employment::flush();
        DB::table('fields')->insert([['id' => 1, 'name' => 'Accra']]);
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        $this->ops = User::create(['name' => 'Ops', 'email' => 'ops@example.test', 'password' => Hash::make('x'), 'field_id' => 1,
            'department_id' => Department::idOf(Department::OPERATIONS), 'role_id' => Role::idOf(Role::MANAGER)]);
        Access::flush();
        $this->home = $this->client('Home Site');
        $this->other = $this->client('Other Site');
        $this->cover = $this->guard($this->home, 'Cover Guard', 'day');
        $this->absent = $this->guard($this->other, 'Absent Guard', 'night');
        $this->actingAs($this->ops);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Employment::flush();
        parent::tearDown();
    }

    private function client(string $name): Client
    {
        return Client::forceCreate(['name' => $name, 'business_name' => $name, 'phone_number' => '000', 'address' => 'x',
            'field_id' => 1, 'user_id' => $this->ops->id, 'status' => 'Active', 'ho_status' => 'approved']);
    }

    private function guard(Client $client, string $name, ?string $shift): employee
    {
        $g = new employee();
        $g->forceFill(['name' => $name, 'client_id' => $client->id, 'status' => 'Active', 'field_id' => 1, 'user_id' => $this->ops->id])->save();
        DB::table('client_employee')->insert(['client_id' => $client->id, 'employee_id' => $g->id, 'shift' => $shift]);

        return $g->fresh();
    }

    private function enter(array $over = [])
    {
        return $this->postJson(route('overtime.store'), $over + ['entry_date' => '2026-12-19', 'shift' => 'night', 'field_id' => 1,
            'client_id' => $this->other->id, 'type' => 'replacement', 'reason' => 'Absent', 'amount' => 30, 'pay_by' => 'cash',
            'absent_employee_id' => $this->absent->id, 'ot_employee_id' => $this->cover->id]);
    }

    private function row(Client $client, employee $g): array
    {
        return collect((new MonthSheet($client, '2026-12'))->rows)->first(fn ($r) => $r['employee']->id === $g->id);
    }

    private function at(employee $g, string $shift, string $date = '2026-12-19'): ?Attendance
    {
        return Attendance::where('employee_id', $g->id)->where('work_date', $date)->where('shift', $shift)->first();
    }

    private function ask(employee $g, string $shift = 'night', string $date = '2026-12-19'): ?array
    {
        return $this->getJson(route('overtime.lookup.ownShift', ['employee_id' => $g->id, 'date' => $date, 'shift' => $shift]))->assertOk()->json('ask');
    }

    public function test_overtime_on_the_other_shift_does_not_show_m_at_his_own_post(): void
    {
        $this->enter()->assertOk();

        $row = $this->row($this->home, $this->cover);
        $this->assertEmpty($row['away'], 'not moved: he covered the night, his own shift is the day');
        $this->assertSame(0, $row['moved']);
        $this->assertSame(20, $row['unmarked'], '1-20 December, the 19th included');
        $this->assertSame('day', $row['open'][19]);
        $this->assertSame('-', MonthSheet::text($row, 19));
    }

    public function test_the_form_asks_and_saves_his_own_shift_with_the_entry(): void
    {
        $ask = $this->ask($this->cover);
        $this->assertSame(['Home Site', 'day', true, true, true], [$ask['client'], $ask['shift'], $ask['fixed'], $ask['started'], $ask['can_mark']]);

        $this->enter(['own_status' => 'present'])->assertOk();

        $own = $this->at($this->cover, 'day');
        $this->assertSame([Attendance::PRESENT, $this->home->id, null], [$own->status, (int) $own->client_id, $own->overtime_id]);
        $this->assertSame($this->other->id, (int) $this->at($this->cover, 'night')->client_id);
        $this->assertSame('P', MonthSheet::text($this->row($this->home, $this->cover), 19));
        $this->assertNull($this->ask($this->cover), 'marked: nothing more to ask');

        // Deleting the overtime leaves his own shift alone.
        Overtime::firstOrFail()->delete();
        $this->assertNull($this->at($this->cover, 'night'));
        $this->assertSame(Attendance::PRESENT, $this->at($this->cover, 'day')->status);
    }

    public function test_mark_later_keeps_the_question_on_the_entry_until_it_is_answered(): void
    {
        $this->enter(['own_status' => 'later'])->assertOk();
        $ot = Overtime::firstOrFail();
        $this->assertNull($this->at($this->cover, 'day'));
        $page = route('overtime.index', ['date' => '2026-12-19', 'field_id' => 1]);
        $this->get($page)->assertOk()->assertSee(route('overtime.ownShift', $ot->id), false);

        $this->post(route('overtime.ownShift', $ot), ['own_status' => 'present'])->assertSessionHas('success');
        $this->assertSame(Attendance::PRESENT, $this->at($this->cover, 'day')->status);
        $this->get($page)->assertOk()->assertDontSee(route('overtime.ownShift', $ot->id), false);

        // A second click (another tab) changes nothing.
        $this->post(route('overtime.ownShift', $ot), ['own_status' => 'absent'])->assertSessionHas('error');
        $this->assertSame(Attendance::PRESENT, $this->at($this->cover, 'day')->status);
    }

    public function test_the_shortage_warning_goes_once_his_own_shift_is_marked(): void
    {
        $shortage = ['type' => 'shortage', 'pay_by' => 'salary', 'absent_employee_id' => null];
        $this->enter($shortage + ['own_status' => 'later'])->assertOk();
        $ot = Overtime::firstOrFail();
        $this->assertStringContainsString('No own shift found', implode(' ', (array) $ot->checks));

        $this->post(route('overtime.ownShift', $ot), ['own_status' => 'present']);
        $this->assertStringNotContainsString('No own shift found', implode(' ', (array) $ot->fresh()->checks));
    }

    public function test_nothing_is_asked_for_a_move_a_marked_day_or_a_shift_not_started(): void
    {
        // Covering on his own shift: taken off his post, a real move.
        $this->assertNull($this->ask($this->cover, 'day'));
        $this->enter(['shift' => 'day'])->assertOk();
        $row = $this->row($this->home, $this->cover);
        $this->assertSame('M', MonthSheet::text($row, 19));
        $this->assertSame(1, $row['moved']);
        $this->assertSame([], $row['open']);

        // Own shift already marked (off): nothing to ask.
        Attendance::create(['employee_id' => $this->cover->id, 'client_id' => $this->home->id, 'work_date' => '2026-12-18', 'shift' => 'day',
            'status' => Attendance::OFF, 'source' => 'manual']);
        $this->assertNull($this->ask($this->cover, 'night', '2026-12-18'));

        // A night guard covering today's day shift at 10:00: tonight can't be confirmed, even if sent.
        $night = $this->guard($this->home, 'Night Guard', 'night');
        $this->assertFalse($this->ask($night, 'day', '2026-12-20')['started']);
        $this->enter(['entry_date' => '2026-12-20', 'shift' => 'day', 'ot_employee_id' => $night->id, 'absent_employee_id' => null,
            'type' => 'shortage', 'pay_by' => 'salary', 'own_status' => 'present'])->assertOk();
        $this->assertNull($this->at($night, 'night', '2026-12-20'));
    }

    public function test_fill_marks_the_days_that_were_hidden_behind_m(): void
    {
        $this->enter()->assertOk();
        $rotates = $this->guard($this->home, 'Rotating Guard', 'rotate');
        $this->enter(['entry_date' => '2026-12-18', 'ot_employee_id' => $rotates->id])->assertOk();
        $sheet = route('attendance.show', ['client' => $this->home, 'month' => '2026-12']);
        $this->get($sheet)->assertOk()->assertSee('2 own shifts not marked')->assertSee('data-open="day"', false);

        // "Mark all present": only the overtime days; a rotating guard is named, not guessed.
        $this->post(route('attendance.fill', $this->home), ['month' => '2026-12', 'overtime_only' => 1])->assertSessionHas('success',
            fn ($m) => str_contains($m, 'Marked 1 shift(s)') && str_contains($m, 'Rotating Guard'));
        $this->assertSame(1, Attendance::where('client_id', $this->home->id)->count());
        $this->assertSame(Attendance::PRESENT, $this->at($this->cover, 'day')->status);

        // The ordinary Fill no longer skips an overtime day either, and never fills over a move.
        $this->at($this->cover, 'day')->delete();
        $this->enter(['entry_date' => '2026-12-17', 'shift' => 'day'])->assertOk();
        $this->post(route('attendance.fill', $this->home), ['month' => '2026-12', 'employee_ids' => [$this->cover->id]]);
        $this->assertSame(Attendance::PRESENT, $this->at($this->cover, 'day')->status);
        $this->assertSame($this->other->id, (int) $this->at($this->cover, 'day', '2026-12-17')->client_id);
        $this->assertSame(19, Attendance::where('client_id', $this->home->id)->where('employee_id', $this->cover->id)->count());
    }

    public function test_overtime_at_his_own_client_also_leaves_his_own_shift_to_mark(): void
    {
        $this->enter(['client_id' => $this->home->id, 'absent_employee_id' => $this->guard($this->home, 'Home Night', 'night')->id])->assertOk();
        $row = $this->row($this->home, $this->cover);
        $this->assertSame('-/P?', MonthSheet::text($row, 19));
        $this->assertSame(20, $row['unmarked']);

        $this->postJson(route('attendance.mark', $this->home), ['employee_id' => $this->cover->id, 'date' => '2026-12-19', 'shift' => 'day', 'status' => 'present'])->assertOk();
        $this->assertSame('P/P?', MonthSheet::text($this->row($this->home, $this->cover), 19));
    }

    public function test_m_can_be_overridden_to_p_but_not_over_overtime_or_his_own_sign_in(): void
    {
        $here = fn (string $date, array $more = []) => $this->postJson(route('attendance.mark', $this->home),
            $more + ['employee_id' => $this->cover->id, 'date' => $date, 'shift' => 'day', 'status' => 'present']);

        // Moved by mistake: one click puts him back as P here.
        $this->postJson(route('attendance.move', $this->home), ['employee_id' => $this->cover->id, 'date' => '2026-12-10', 'shift' => 'day', 'to_client_id' => $this->other->id])->assertOk();
        $this->assertSame('M', MonthSheet::text($this->row($this->home, $this->cover), 10));
        $here('2026-12-10')->assertStatus(422);   // only when asked for
        $here('2026-12-10', ['not_moved' => true])->assertOk();
        $row = $this->at($this->cover, 'day', '2026-12-10');
        $this->assertSame([$this->home->id, null, Attendance::PRESENT], [(int) $row->client_id, $row->moved_from_client_id, $row->status]);
        $this->assertStringContainsString('Other Site', $row->note);

        // Overtime on that very shift: the entry has to be corrected, or he would be paid for a post he was not at.
        $this->enter(['shift' => 'day'])->assertOk();
        $here('2026-12-19', ['not_moved' => true])->assertStatus(422)->assertJsonFragment(['message' => 'This shift comes from overtime entry #'
            . Overtime::firstOrFail()->id . '. Change or delete the overtime entry instead.']);

        // He signed in at the other client himself.
        Attendance::create(['employee_id' => $this->cover->id, 'client_id' => $this->other->id, 'moved_from_client_id' => $this->home->id,
            'work_date' => '2026-12-11', 'shift' => 'day', 'status' => Attendance::PRESENT, 'source' => 'scan']);
        $here('2026-12-11', ['not_moved' => true])->assertStatus(422);
        $this->assertSame($this->other->id, (int) $this->at($this->cover, 'day', '2026-12-11')->client_id);
    }

    public function test_own_shift_is_only_marked_by_someone_who_may_take_attendance_there(): void
    {
        // Enters overtime, but may not change attendance.
        \App\Models\UserPermission::create(['user_id' => $this->ops->id, 'effect' => 'deny', 'scope' => 'all',
            'permission_id' => \App\Models\Permission::where('key', 'attendance.edit')->value('id')]);
        Access::flush();
        $this->actingAs($this->ops->fresh());
        $this->assertFalse($this->ask($this->cover)['can_mark']);
        $this->enter(['own_status' => 'present'])->assertStatus(422)->assertJsonValidationErrors('own_status');
        $this->assertSame(0, Overtime::count(), 'nothing saved');

        // The entry itself goes in; the row says the shift is open, without the buttons.
        $this->enter()->assertOk();
        $this->get(route('overtime.index', ['date' => '2026-12-19', 'field_id' => 1]))->assertOk()
            ->assertSee('shift at Home Site not marked')->assertDontSee(route('overtime.ownShift', Overtime::firstOrFail()->id), false);
    }
}

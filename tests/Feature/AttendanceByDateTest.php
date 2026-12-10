<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Client;
use App\Models\Department;
use App\Models\employee;
use App\Models\GuardPosting;
use App\Models\Role;
use App\Models\User;
use App\Support\Attendance\Employment;
use App\Support\Attendance\MonthSheet;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Attendance by date (docs/guard-attendance.md):
 *  1. after a guard's last day employed (a "T" on the sheet, or a termination) nothing more
 *     is marked for them;
 *  2. a guard moved to another client mid-month belongs to each sheet only for their days there.
 */
class AttendanceByDateTest extends TestCase
{
    use RefreshDatabase;

    private User $ops;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-20 10:00:00');
        DB::table('fields')->insert([['id' => 1, 'name' => 'Accra']]);
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
        // An operations officer: attendance for every client, cannot decide terminations.
        $this->ops = User::create(['name' => 'Ops', 'email' => 'ops@example.test', 'password' => Hash::make('x'), 'field_id' => 1,
            'department_id' => Department::idOf(Department::OPERATIONS), 'role_id' => Role::idOf(Role::OFFICER)]);
        // The posting history has run since the start of the month.
        GuardPosting::create(['employee_id' => 0, 'client_id' => 0, 'started_on' => '2026-12-01', 'ended_on' => '2026-12-01', 'source' => 'start']);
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

    private function guard(Client $client): employee
    {
        static $n = 0;
        $n++;
        $g = new employee();
        $g->forceFill(['name' => "Guard $n", 'client_id' => $client->id, 'status' => 'Active', 'field_id' => 1, 'user_id' => $this->ops->id])->save();
        GuardPosting::where('employee_id', $g->id)->update(['started_on' => '2026-12-01']);   // posted all month
        DB::table('client_employee')->insert(['client_id' => $client->id, 'employee_id' => $g->id, 'shift' => 'day']);

        return $g->fresh();
    }

    private function mark(Client $client, employee $g, string $date, string $status = Attendance::PRESENT)
    {
        Employment::flush();

        return $this->actingAs($this->ops)->postJson(route('attendance.mark', $client), [
            'employee_id' => $g->id, 'date' => $date, 'shift' => 'day', 'status' => $status,
        ]);
    }

    public function test_after_a_t_on_the_sheet_nothing_more_is_marked(): void
    {
        $c = $this->client('Harbour');
        $g = $this->guard($c);

        $this->mark($c, $g, '2026-12-10')->assertOk();
        $this->mark($c, $g, '2026-12-15', Attendance::TERMINATED)->assertOk();   // left: last day the 14th

        $this->assertSame('Terminated', $g->fresh()->status, 'a termination request was raised');
        $this->mark($c, $g, '2026-12-16')->assertStatus(422)->assertJsonFragment(['message' =>
            "{$g->name}'s last day employed was 14 Dec 2026 (termination waiting for approval). Nothing can be marked for them on 16 Dec 2026."]);
        $this->mark($c, $g, '2026-12-18', Attendance::ABSENT)->assertStatus(422);
        $this->mark($c, $g, '2026-12-14')->assertOk();   // the last day itself is a working day

        // A mark made after the last day before these checks existed is listed for review.
        DB::table('attendances')->insert(['client_id' => $c->id, 'employee_id' => $g->id, 'work_date' => '2026-12-17',
            'shift' => 'day', 'status' => Attendance::PRESENT, 'source' => 'manual']);
        Employment::flush();
        $this->artisan('attendance:after-last-day')->expectsOutputToContain('1 mark(s)')->assertExitCode(0);
        DB::table('attendances')->where('work_date', '2026-12-17')->delete();

        // The "T" was a mistake: cleared, the request is withdrawn and marking is open again.
        $this->mark($c, $g, '2026-12-15', 'clear')->assertOk();
        $this->assertSame('Active', $g->fresh()->status);
        $this->mark($c, $g, '2026-12-16')->assertOk();
    }

    public function test_a_termination_entered_ahead_keeps_the_guard_until_the_last_day(): void
    {
        $c = $this->client('Harbour');
        $g = $this->guard($c);
        $fm = User::create(['name' => 'HR', 'email' => 'hr@example.test', 'password' => Hash::make('x'), 'field_id' => 1,
            'department_id' => Department::idOf(Department::HR), 'role_id' => Role::idOf(Role::MANAGER)]);

        \App\Support\EmployeeMovements::changeStatus($g, \App\Support\EmployeeMovements::TERMINATION, '2026-12-24', ['reason' => null], $fm);
        Employment::flush();

        $this->assertTrue(\App\Support\Attendance\Roster::guards($c)->pluck('id')->contains($g->id), 'still on the sheet today');
        $this->mark($c, $g, '2026-12-20')->assertOk();

        Carbon::setTestNow('2026-12-27 10:00:00');
        $this->mark($c, $g, '2026-12-24')->assertOk();
        $this->mark($c, $g, '2026-12-25')->assertStatus(422);
        $this->assertFalse(\App\Support\Attendance\Roster::guards($c)->pluck('id')->contains($g->id));
        $this->assertSame('2026-12-24', GuardPosting::where('employee_id', $g->id)->where('client_id', $c->id)->value('ended_on')?->toDateString());
    }

    public function test_a_guard_moved_mid_month_belongs_to_each_sheet_for_their_days_there(): void
    {
        $a = $this->client('Airport');
        $b = $this->client('Bank');
        $g = $this->guard($a);
        $this->mark($a, $g, '2026-12-10')->assertOk();

        // Re-assigned to Bank from the 15th (entered on the 20th).
        $g->client_id = $b->id;
        $g->postedFrom = '2026-12-15';
        $g->save();

        $this->assertSame([[$a->id, '2026-12-01', '2026-12-14'], [$b->id, '2026-12-15', null]],
            GuardPosting::where('employee_id', $g->id)->orderBy('started_on')->get()
                ->map(fn ($p) => [(int) $p->client_id, $p->started_on->toDateString(), $p->ended_on?->toDateString()])->all());

        $this->mark($a, $g, '2026-12-12')->assertOk();                   // still Airport's guard
        $this->mark($a, $g, '2026-12-16')->assertStatus(422)              // Bank's from the 15th
            ->assertJsonFragment(['message' => "{$g->name} was not posted to this client on 16 Dec 2026 (posted at Bank: mark them on that sheet, or use Move for a shift here)."]);
        $this->mark($b, $g, '2026-12-11')->assertStatus(422);            // not Bank's yet
        $this->mark($b, $g, '2026-12-16')->assertOk();

        // Each sheet: the guard's own days only; the rest greyed and not counted as unmarked.
        $rowA = collect((new MonthSheet($a, '2026-12'))->rows)->firstWhere('employee.id', $g->id);
        $rowB = collect((new MonthSheet($b, '2026-12'))->rows)->firstWhere('employee.id', $g->id);
        $this->assertSame('to 14', $rowA['span']);
        $this->assertSame(14 - 2, $rowA['unmarked']);                     // 1-14, two marked
        $this->assertSame('elsewhere', $rowA['off'][16]['kind']);
        $this->assertSame('from 15', $rowB['span']);
        $this->assertSame(6 - 1, $rowB['unmarked']);                      // 15-20, one marked
        $this->assertSame('elsewhere', $rowB['off'][3]['kind']);
        $this->assertSame(0, $rowB['moved'], 'Airport days are not "moved" days on Bank\'s sheet');
        $this->actingAs($this->ops)->get(route('attendance.show', ['client' => $b, 'month' => '2026-12']))->assertOk()
            ->assertSee('from 15')->assertSee('Posted at Airport that day: mark it on that sheet');

        // "Fill" at Bank marks only the 15th to today, never Airport's days.
        DB::table('client_employee')->insert(['client_id' => $b->id, 'employee_id' => $g->id, 'shift' => 'day']);   // shift set at Bank
        $this->actingAs($this->ops)->post(route('attendance.fill', $b), ['month' => '2026-12', 'employee_id' => $g->id]);
        $this->assertSame(0, Attendance::where('client_id', $b->id)->where('employee_id', $g->id)->where('work_date', '<', '2026-12-15')->count());
        $this->assertSame(6, Attendance::where('client_id', $b->id)->where('employee_id', $g->id)->count());
    }
    /** Fill: only the ticked guards, only the chosen days, never past today, never over a mark. */
    public function test_fill_marks_ticked_guards_for_the_chosen_days_only(): void
    {
        $c = $this->client('Mall');
        [$a, $b, $other] = [$this->guard($c), $this->guard($c), $this->guard($c)];
        $this->mark($c, $a, '2026-12-05', Attendance::ABSENT);
        Employment::flush();

        $this->actingAs($this->ops)->post(route('attendance.fill', $c), [
            'month' => '2026-12', 'employee_ids' => [$a->id, $b->id], 'from' => '2026-12-03', 'to' => '2026-12-31',
        ])->assertSessionHas('success');

        // 3rd to today (20th) = 18 days; A's 5th stays absent.
        $this->assertSame(17, Attendance::where('employee_id', $a->id)->where('status', Attendance::PRESENT)->count());
        $this->assertSame(Attendance::ABSENT, Attendance::where('employee_id', $a->id)->whereDate('work_date', '2026-12-05')->value('status'));
        $this->assertSame(18, Attendance::where('employee_id', $b->id)->count());
        $this->assertSame(0, Attendance::where('employee_id', $b->id)->where('work_date', '<', '2026-12-03')->count());
        $this->assertSame(0, Attendance::where('employee_id', $b->id)->where('work_date', '>', '2026-12-20')->count());
        $this->assertSame(0, Attendance::where('employee_id', $other->id)->count(), 'Not ticked: left alone');

        // A guard of another client cannot be filled from this sheet; dates must be in order.
        $elsewhere = $this->guard($this->client('Port'));
        $this->actingAs($this->ops)->post(route('attendance.fill', $c), ['month' => '2026-12', 'employee_ids' => [$elsewhere->id]])
            ->assertSessionHas('error');
        $this->actingAs($this->ops)->post(route('attendance.fill', $c), ['month' => '2026-12', 'employee_ids' => [$other->id], 'from' => '2026-12-10', 'to' => '2026-12-04'])
            ->assertSessionHas('error');
        $this->assertSame(0, Attendance::where('employee_id', $elsewhere->id)->count() + Attendance::where('employee_id', $other->id)->count());
    }
}

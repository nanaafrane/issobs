<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Client;
use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Support\Attendance\MarkingWeek;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The attendance overview: a server-side table of clients, with each client's marking
 * for the day (day / night) and the week, Monday to Sunday.
 */
class AttendanceOverviewTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        // Wednesday: Monday and Tuesday are past, Thursday to Sunday not yet due.
        Carbon::setTestNow('2026-12-02 10:00:00');

        DB::table('fields')->insert([['id' => 1, 'name' => 'Accra'], ['id' => 2, 'name' => 'Kumasi']]);
        $this->user = User::create([
            'name' => 'Ops', 'email' => 'ops@example.test', 'password' => Hash::make('x'),
            'department_id' => Department::create(['name' => 'Operations'])->id,
            'role_id' => Role::create(['name' => 'Officer'])->id,
        ]);
        // Officers in Operations hold guard attendance (AccessSeeder), which puts it in their menu.
        $this->seed(\Database\Seeders\AccessSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function client(string $name, int $field = 1): Client
    {
        return Client::forceCreate([
            'name' => $name, 'business_name' => $name, 'phone_number' => '000', 'address' => 'x',
            'field_id' => $field, 'user_id' => $this->user->id, 'status' => 'Active', 'ho_status' => 'approved',
        ]);
    }

    private function guard(Client $client, ?string $shift): int
    {
        static $n = 0;
        $n++;
        $id = DB::table('employees')->insertGetId([
            'name' => "Guard $n", 'client_id' => $client->id, 'status' => 'Active', 'field_id' => $client->field_id, 'user_id' => $this->user->id,
        ]);
        if ($shift) {
            DB::table('client_employee')->insert(['client_id' => $client->id, 'employee_id' => $id, 'shift' => $shift]);
        }

        return $id;
    }

    private function mark(Client $client, int $guard, string $date, string $shift, string $status = Attendance::PRESENT): void
    {
        DB::table('attendances')->insert([
            'client_id' => $client->id, 'employee_id' => $guard, 'work_date' => $date, 'shift' => $shift, 'status' => $status, 'source' => 'sheet',
        ]);
    }

    public function test_today_counts_any_status_by_shift(): void
    {
        $c = $this->client('Harbour');
        $d1 = $this->guard($c, 'day');
        $d2 = $this->guard($c, 'day');
        $n1 = $this->guard($c, 'night');
        $r1 = $this->guard($c, 'rotate');
        $this->mark($c, $d1, '2026-12-02', 'day');
        $this->mark($c, $d2, '2026-12-02', 'day', Attendance::ABSENT);   // dealt with: counts
        $this->mark($c, $r1, '2026-12-02', 'night', Attendance::OFF);    // rotate: either shift counts

        $today = MarkingWeek::forClients([$c->id])[$c->id]['today'];

        $this->assertSame(['posted' => 2, 'marked' => 2], $today['day']);
        $this->assertSame(['posted' => 1, 'marked' => 0], $today['night']);
        $this->assertSame(['posted' => 1, 'marked' => 1], $today['any']);
        $this->assertSame(MarkingWeek::PART, $today['state']);
    }

    public function test_week_runs_monday_to_sunday(): void
    {
        $c = $this->client('Harbour');
        $g = $this->guard($c, 'day');
        $this->mark($c, $g, '2026-11-30', 'day');                          // Monday: done
        $this->mark($c, $g, '2026-11-29', 'day');                          // Sunday before: not this week
        $this->mark($c, $g, '2026-12-02', 'day', Attendance::PENDING);     // today: by a scan to review

        $week = MarkingWeek::forClients([$c->id])[$c->id]['week'];

        $this->assertSame('2026-11-30', $week[0]['date']);
        $this->assertSame('2026-12-06', $week[6]['date']);
        $this->assertSame(
            [MarkingWeek::DONE, MarkingWeek::NONE, MarkingWeek::REVIEW, MarkingWeek::FUTURE, MarkingWeek::FUTURE, MarkingWeek::FUTURE, MarkingWeek::FUTURE],
            array_column($week, 'state')
        );
    }

    public function test_a_guard_marked_at_another_client_is_dealt_with(): void
    {
        $home = $this->client('Harbour');
        $other = $this->client('Riverside');
        $g = $this->guard($home, 'day');
        $this->mark($other, $g, '2026-12-02', 'day');   // moved there for the shift

        $this->assertSame(MarkingWeek::DONE, MarkingWeek::forClients([$home->id])[$home->id]['today']['state']);
    }

    public function test_past_days_use_the_posting_history(): void
    {
        $c = $this->client('Harbour');
        $stays = $this->guard($c, 'day');
        // A second guard was posted here until Monday, then left (not on the roster today).
        $left = DB::table('employees')->insertGetId(['name' => 'Left', 'status' => 'Terminated', 'user_id' => $this->user->id]);
        DB::table('guard_postings')->insert([
            ['employee_id' => $stays, 'client_id' => $c->id, 'shift' => 'day', 'started_on' => '2026-11-01', 'ended_on' => null, 'source' => 'start'],
            ['employee_id' => $left, 'client_id' => $c->id, 'shift' => 'day', 'started_on' => '2026-11-01', 'ended_on' => '2026-11-30', 'source' => 'start'],
        ]);
        $this->mark($c, $stays, '2026-11-30', 'day');

        $week = MarkingWeek::forClients([$c->id])[$c->id]['week'];

        $this->assertSame([2, 1, MarkingWeek::PART], [$week[0]['posted'], $week[0]['marked'], $week[0]['state']]);   // Monday: both posted
        $this->assertSame([1, 0, MarkingWeek::NONE], [$week[1]['posted'], $week[1]['marked'], $week[1]['state']]);   // Tuesday: one left
    }

    public function test_table_searches_filters_and_puts_unmarked_first(): void
    {
        $done = $this->client('Alpha Bank');
        $none = $this->client('Zulu Mall', 2);
        $part = $this->client('Mike Hotel');
        $empty = $this->client('Echo Empty');
        $g = $this->guard($done, 'day');
        $this->mark($done, $g, '2026-12-02', 'day');
        $this->guard($none, 'day');
        $p1 = $this->guard($part, 'day');
        $this->guard($part, 'night');
        $this->mark($part, $p1, '2026-12-02', 'day');

        $get = fn (array $q = []) => $this->actingAs($this->user)
            ->getJson(route('attendance.data', $q + ['draw' => 1, 'start' => 0, 'length' => 25, 'order' => [['column' => 1, 'dir' => 'asc']]]))
            ->assertOk()->json();

        $all = $get();
        $this->assertSame(4, $all['recordsTotal']);
        $this->assertSame(['unmarked' => 1, 'partial' => 1, 'marked' => 1], $all['counts']);
        $order = array_map(fn ($r) => strip_tags(explode('</a>', $r['client'])[0]), $all['data']);
        $this->assertSame(['Zulu Mall', 'Mike Hotel', 'Alpha Bank', 'Echo Empty'], $order);
        $this->assertStringContainsString('mk-none', $all['data'][0]['DT_RowClass']);
        $this->assertStringContainsString('Night <b class="mk-n-none">0/1</b>', $all['data'][1]['today']);

        $this->assertSame(1, $get(['marking' => 'unmarked'])['recordsFiltered']);
        $this->assertSame(1, $get(['search' => ['value' => 'kumasi']])['recordsFiltered']);   // field name
        $this->assertSame(1, $get(['search' => ['value' => 'hotel']])['recordsFiltered']);
        $this->assertSame(1, $get(['field_id' => 2])['recordsFiltered']);
        $this->assertCount(2, $get(['length' => 2])['data']);   // paged

        // Yesterday: nothing was marked anywhere.
        $this->assertSame(['unmarked' => 3, 'partial' => 0, 'marked' => 0], $get(['date' => '2026-12-01'])['counts']);
        // A future date is read as today.
        $this->assertSame('2026-12-02', $get(['date' => '2027-01-01'])['date']);
    }

    public function test_marking_date_follows_the_month_picked(): void
    {
        $this->client('Alpha Bank');
        $date = fn (array $q) => $this->actingAs($this->user)
            ->getJson(route('attendance.data', $q + ['draw' => 1, 'start' => 0, 'length' => 25]))->assertOk()->json('date');

        $this->assertSame('2026-12-02', $date(['month' => '2026-12']));                         // this month: today
        $this->assertSame('2026-11-30', $date(['month' => '2026-11']));                         // past month: its last day
        $this->assertSame('2026-11-12', $date(['month' => '2026-11', 'date' => '2026-11-12']));  // a day in the month is kept
        $this->assertSame('2026-11-30', $date(['month' => '2026-11', 'date' => '2026-12-01']));  // outside the month: its last day
        $this->assertSame('2026-12-02', $date(['month' => '2027-01']));                         // future month: today

        // The picker only offers the month's days.
        $this->actingAs($this->user)->get(route('attendance.index', ['month' => '2026-11']))
            ->assertOk()->assertSee('min="2026-11-01" max="2026-11-30"', false);
        $this->actingAs($this->user)->get(route('attendance.index'))
            ->assertOk()->assertSee('min="2026-12-01" max="2026-12-02"', false);
    }

    public function test_overview_page_renders(): void
    {
        $this->client('Alpha Bank');
        $this->actingAs($this->user)->get(route('attendance.index'))
            ->assertOk()
            ->assertSee('Marking for')
            ->assertSee(route('attendance.data'), false);
    }

    public function test_operations_user_sees_attendance_even_when_not_in_management_menu(): void
    {
        $this->actingAs($this->user)->get(route('attendance.index'))
            ->assertOk()
            ->assertSee(route('attendance.index'), false)
            ->assertSee('data-i18n="Attendance">Guard Attendance</div>', false);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserPermission;
use App\Support\Access\Access;
use App\Support\Menu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The one side menu (config/menu.php): links by permission, never by role. */
class SideMenuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\OrganisationSeeder::class);
        $this->seed(\Database\Seeders\AccessSeeder::class);
    }

    private function user(string $role, string $dept): User
    {
        return User::create(['name' => $role, 'email' => Str::random(8) . '@x.test', 'password' => 'x', 'field_id' => 1,
            'role_id' => Role::idOf($role), 'department_id' => Department::idOf($dept)]);
    }

    /** @return list<string> "Group › Link" */
    private function labels(User $user, string $path = '/home'): array
    {
        $out = [];
        foreach (Menu::for($user, Request::create($path)) as $section) {
            foreach ($section['items'] as $e) {
                foreach ($e['links'] ?? [$e] as $l) {
                    $out[] = isset($e['links']) ? "{$e['label']} › {$l['label']}" : $l['label'];
                }
            }
        }

        return $out;
    }

    public function test_every_link_names_a_page_with_a_permission(): void
    {
        foreach (config('menu') as $section) {
            foreach ($section['items'] as $e) {
                foreach ($e['items'] ?? [$e] as $l) {
                    $this->assertTrue(! empty($l['always']) || ! empty($l['approvals']) || isset($l['gate']) || Menu::needs($l) !== null, "{$l['label']}: its page has no permission check");
                }
            }
        }
    }

    public function test_each_role_sees_what_its_permissions_allow(): void
    {
        $fm = $this->labels($this->user(Role::FINANCE_MANAGER, Department::ACCOUNTS));
        // Pay rules permission: Absent deductions is on the menu (Pay priority rules is hidden there for now).
        $this->assertContains('Payroll › Absent deductions', $fm);
        $this->assertNotContains('Payroll › Pay priority rules', $fm);
        $this->assertContains('Accounts › Creditors (loans)', $fm);
        $this->assertNotContains('Clients › Pending', $fm, 'the invoice officer approves clients at head office');

        $invoice = $this->labels($this->user(Role::INVOICE_OFFICER, Department::ACCOUNTS));
        $this->assertContains('Accounts › Bank Deposit', $invoice);
        $this->assertContains('Clients › Pending', $invoice);
        $this->assertNotContains('Payroll › Pay priority rules', $invoice);

        $director = $this->labels($this->user(Role::DIRECTOR, Department::ADMINISTRATION));
        $this->assertContains('Receipts › Reports', $director);
        $this->assertNotContains('Receipts › New Receipt', $director, 'reports only');
        $this->assertNotContains('Invoices › Invoices', $director);

        $assistant = $this->labels($this->user(Role::ADMIN_ASSISTANT, Department::ADMINISTRATION));
        $this->assertContains('Receipts › New Receipt', $assistant);
        $this->assertContains('Employees › New Recruit', $assistant, 'branch assistants add employees for their office');
        // The Pending lists are open to everyone who can see receipts / employees (so staff can follow
        // what they sent); approving on them still needs the approve permission.
        $this->assertContains('Employees › Pending', $assistant);
        $this->assertContains('Receipts › Pending', $assistant);
        // Hidden from the menu for now.
        foreach (['Receipts › Collections', 'Receipts › Payments to check', 'Payroll › Invoice to Payroll'] as $hidden) {
            $this->assertNotContains($hidden, $fm);
        }

        $this->assertContains('Guard Attendance', $this->labels($this->user(Role::OFFICER, Department::OPERATIONS)));
        $this->assertSame(['Dashboard'], $this->labels($this->user(Role::MANAGER, Department::ACCOUNTS)), 'no grants, no links');
    }

    public function test_the_access_screen_decides_the_menu(): void
    {
        $assistant = $this->user(Role::ADMIN_ASSISTANT, Department::ADMINISTRATION);
        $this->assertNotContains('Fleet › Vehicles', $this->labels($assistant));

        UserPermission::create(['user_id' => $assistant->id, 'permission_id' => Permission::where('key', 'fleet.view')->value('id'),
            'effect' => UserPermission::ALLOW, 'scope' => 'office']);
        Access::flush();
        $this->assertContains('Fleet › Vehicles', $this->labels($assistant));
    }

    public function test_the_page_you_are_on_is_highlighted(): void
    {
        $menu = Menu::for($this->user(Role::INVOICE_OFFICER, Department::ACCOUNTS), Request::create('/employees/create'));
        $employees = collect($menu)->flatMap(fn ($s) => $s['items'])->firstWhere('label', 'Employees');
        $this->assertTrue($employees['open']);
        $active = collect($employees['links'])->where('active', true)->pluck('label')->all();
        $this->assertSame(['New Recruit'], $active, '"List" is not lit on the new-recruit form');
    }

    public function test_every_link_is_lit_on_its_own_page(): void
    {
        $this->actingAs($system = User::create(['name' => 'S', 'email' => 's@x.test', 'password' => 'x', 'field_id' => 1,
            'department_id' => Department::idOf(Department::SYSTEM)]));
        foreach (Menu::for($system) as $section) {
            foreach ($section['items'] as $e) {
                foreach ($e['links'] ?? [$e] as $l) {
                    $path = parse_url($l['href'], PHP_URL_PATH);
                    $all = collect(Menu::for($system, Request::create($path)))->flatMap(fn ($s) => $s['items'])
                        ->flatMap(fn ($x) => $x['links'] ?? [$x]);
                    $this->assertTrue($all->firstWhere('href', $l['href'])['active'], "{$l['label']} ($path) is not lit on its own page");
                    $this->assertSame([$l['label']], $all->where('active', true)->pluck('label')->values()->all(), "only {$l['label']} is lit on $path");
                }
            }
        }
    }

    public function test_every_page_shows_the_same_menu(): void
    {
        $this->actingAs($this->user(Role::FINANCE_MANAGER, Department::ACCOUNTS));
        $one = view('partials.side_nav')->render();
        foreach (['receipt', 'payroll', 'bank'] as $old) {
            $this->assertSame($one, view("partials.{$old}_side_nav")->render(), "partials.{$old}_side_nav");
        }
        $this->assertStringNotContainsString('hasRole', file_get_contents(resource_path('views/partials/side_nav.blade.php')));
    }
}

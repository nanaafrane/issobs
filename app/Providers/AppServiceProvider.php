<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Schema;
use App\Models\Overtime;
use App\Observers\OvertimeObserver;
use Illuminate\Support\Facades\Gate;
use App\Support\Approvals\ApprovalInbox;
use App\Support\Access\Access;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Subscription state is worked out once per request.
        $this->app->scoped(\App\Support\Subscription::class);

        // app()->usePublicPath(__DIR__ . '/../../public_html');
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
        // Paginator::useBootstrapFive();
        Schema::defaultStringLength(200);
        Overtime::observe(OvertimeObserver::class);

        // Salary amounts: one rule for every screen (employee list, category page, ...):
        // the "View pay" permission of employees.
        Gate::define('view-salaries', fn ($user) => $user->canDo('employees.view_pay'));

        // The access screens (/access): System users, HR Manager, or users.manage_access.
        // Expense types are shared by every office: whoever edits expenses for all of them.
        Gate::define('manage-expense-types', fn ($user) => \App\Support\Access\Access::for($user)->allowsAt('expenses.edit', \App\Support\Access\Access::ALL));
        Gate::define('manage-access', fn ($user) => \App\Policies\UserPolicy::canManageStaff($user));

        // One Gate per module permission: @can('receipts.create'), Gate::allows('payroll.pay').
        // Pass a record (or an office id) to check its office too:
        // @can('receipts.approve_branch', $receipt). See docs/access-control.md.
        foreach (config('modules.modules', []) as $module => $def) {
            foreach (array_keys($def['actions']) as $action) {
                $key = "$module.$action";
                Gate::define($key, fn ($user, $subject = null) => $subject === null
                    ? Access::for($user)->allows($key)
                    : Access::for($user)->coversField($key, Access::fieldOf($subject)));
            }
        }

        // Approvals waiting for the signed-in user: the bell in the top bar and the strip on
        // the dashboards. A failure here must never break a page, so it falls back to nothing.
        View::composer(['partials.approvals_bell', 'dashboards._approvals'], function ($view) {
            $summary = null;
            try {
                $summary = ApprovalInbox::for(Auth::user())?->summary();
            } catch (\Throwable $e) {
                report($e);
            }
            $view->with('approvalSummary', $summary);
        });

        // Any change to an approvable record refreshes everyone's counts.
        foreach ([
            \App\Models\Expense::class, Overtime::class, \App\Models\FuelEntry::class, \App\Models\VehicleMaintenance::class,
            \App\Models\Receipt::class, \App\Models\Client::class, \App\Models\employee::class,
        ] as $model) {
            $model::saved(fn () => ApprovalInbox::flush());
            $model::deleted(fn () => ApprovalInbox::flush());
        }
    }
}

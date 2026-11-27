<?php

namespace App\Support\Dashboards;

use App\Support\Access\Access;
use App\Support\PaymentRuns;
use App\Support\PayList;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * The Executive dashboard: the headline figures of the Accounts, HR and Operations
 * dashboards (same period and offices), a tile with the reports of every module the user
 * has "reports" for, and the pay lists waiting for their approval.
 *
 * Read-only: nothing on it changes data. Directors and auditors open on it (/home);
 * anyone with a report permission has it as a tab. See docs/access-control.md.
 */
final class ExecutiveDashboard
{
    public static function build(DashboardContext $ctx): array
    {
        $access = Access::for($ctx->user);
        $has = fn (string ...$modules) => collect($modules)->contains(fn ($m) => $access->allows("$m.reports"));

        return [
            'accounts' => $has('invoices', 'receipts', 'expenses') ? AccountsDashboard::build($ctx->forBoard(DashboardContext::ACCOUNTS))['kpi'] : null,
            'hr' => $has('employees') ? HrDashboard::build($ctx->forBoard(DashboardContext::HR))['kpi'] : null,
            'operations' => $has('attendance', 'overtime') ? OperationsDashboard::build($ctx->forBoard(DashboardContext::OPERATIONS))['kpi'] : null,
            'reports' => self::reportTiles($ctx, $access),
            'pay_lists' => ($access->allows('payroll.approve_ho') || PayList::canDecide($ctx->user)) ? self::payLists() : null,
        ];
    }

    /**
     * One tile per module the user has reports for: [module, label, links[[label, url]]].
     * Modules without a report page yet are listed with no links.
     */
    public static function reportTiles(DashboardContext $ctx, Access $access): array
    {
        $tiles = [];
        foreach (config('modules.modules') as $module => $def) {
            if (! isset($def['actions']['reports']) || ! $access->allows("$module.reports")) {
                continue;
            }
            $links = [];
            foreach ($def['reports'] ?? [] as [$label, $target]) {
                $links[] = [$label, Route::has($target)
                    ? route($target, $ctx->reportQuery(array_keys(DashboardContext::PERIODS)))
                    : url($target)];
            }
            $tiles[] = ['module' => $module, 'label' => $def['label'], 'links' => $links,
                'scope' => config('modules.scopes.' . $access->scope("$module.reports"))];
        }

        return $tiles;
    }

    /** Open pay runs with guards saved or confirmed on their pay list. */
    public static function payLists(): array
    {
        $rows = DB::table('salary_pay_list')
            ->join('payment_runs', 'payment_runs.id', '=', 'salary_pay_list.payment_run_id')
            ->where('payment_runs.status', 'open')
            ->whereIn('salary_pay_list.status', PayList::LIVE)
            ->groupBy('salary_pay_list.payment_run_id')
            ->selectRaw("salary_pay_list.payment_run_id as run_id,
                SUM(CASE WHEN salary_pay_list.status = 'saved' THEN 1 ELSE 0 END) as saved,
                SUM(CASE WHEN salary_pay_list.status = 'confirmed' THEN 1 ELSE 0 END) as confirmed,
                SUM(COALESCE(salary_pay_list.net_at_confirm, salary_pay_list.net_at_save, 0)) as amount")
            ->get();

        $runs = DB::table('payment_runs')->whereIn('id', $rows->pluck('run_id'))->get()->keyBy('id');

        return $rows->map(fn ($r) => [
            'run_id' => (int) $r->run_id,
            'label' => isset($runs[$r->run_id]) ? PaymentRuns::label($runs[$r->run_id]) : 'Payment run ' . $r->run_id,
            'saved' => (int) $r->saved,
            'confirmed' => (int) $r->confirmed,
            'amount' => (float) $r->amount,
            'url' => route('pay-list.show', $r->run_id),
        ])->sortByDesc('run_id')->values()->all();
    }
}

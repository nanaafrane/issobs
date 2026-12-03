<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\employee;
use App\Support\Attendance\Employment;
use Illuminate\Console\Command;

/**
 * Marks recorded for guards on days they were not employed (after their last day employed,
 * or before joining): made before attendance checked dates. It lists them; it changes nothing.
 * Correct them on the sheet (Clear) or fix the termination date. docs/guard-attendance.md
 */
class AttendanceAfterLastDay extends Command
{
    protected $signature = 'attendance:after-last-day {--since= : only marks on or after this date (Y-m-d)}';

    protected $description = 'List attendance marked on days a guard was not employed';

    public function handle(): int
    {
        $q = Attendance::with('client:id,name,business_name')
            ->whereNotIn('status', [Attendance::TERMINATED])
            ->whereIn('employee_id', employee::where('status', 'Terminated')->select('id')
                ->union(\App\Models\EmployeeMovement::select('employee_id')->whereNotNull('effective_date')));
        if ($since = $this->option('since')) {
            $q->where('work_date', '>=', $since);
        }

        $rows = [];
        $guards = [];
        foreach ($q->orderBy('employee_id')->orderBy('work_date')->cursor() as $a) {
            $g = $guards[$a->employee_id] ??= employee::find($a->employee_id);
            if ($g && ! Employment::worksOn($g, $a->work_date)) {
                $rows[] = [$g->name, $a->work_date->format('Y-m-d'), $a->shift, $a->status,
                    $a->client?->business_name ?: $a->client?->name, Employment::whyNot($g, $a->work_date)];
            }
        }

        if (! $rows) {
            $this->info('No attendance on days a guard was not employed.');

            return self::SUCCESS;
        }
        $this->table(['Guard', 'Date', 'Shift', 'Status', 'Client', 'Why'], $rows);
        $this->warn(count($rows) . ' mark(s). Clear them on the sheet, or correct the termination date if it is wrong.');

        return self::SUCCESS;
    }
}

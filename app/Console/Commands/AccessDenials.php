<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Who was refused (or, in "log" mode, would have been) and where. Before enforcing a module,
 * every line for it should be either a real "should not have access" or fixed in the grants.
 */
class AccessDenials extends Command
{
    protected $signature = 'access:denials {--module= : Only this module} {--since= : Only seen since this date} {--clear : Delete the recorded lines (all, or the --module ones)}';

    protected $description = 'List requests the module permissions refused or would have refused';

    public function handle(): int
    {
        $query = DB::table('access_denials')
            ->leftJoin('users', 'users.id', '=', 'access_denials.user_id')
            ->leftJoin('roles', 'roles.id', '=', 'users.role_id')
            ->leftJoin('departments', 'departments.id', '=', 'users.department_id')
            ->when($this->option('module'), fn ($q, $m) => $q->where('access_denials.permission', 'like', "$m.%"))
            ->when($this->option('since'), fn ($q, $d) => $q->where('access_denials.last_seen_at', '>=', $d));

        if ($this->option('clear')) {
            $ids = (clone $query)->pluck('access_denials.id');
            DB::table('access_denials')->whereIn('id', $ids)->delete();
            $this->info("Deleted {$ids->count()} lines.");

            return self::SUCCESS;
        }

        $rows = $query->orderBy('access_denials.permission')->orderByDesc('access_denials.hits')
            ->get(['users.name', 'departments.name as dept', 'roles.name as role', 'access_denials.permission',
                'access_denials.route', 'access_denials.hits', 'access_denials.enforced', 'access_denials.last_seen_at'])
            ->map(fn ($r) => [$r->name, $r->dept, $r->role, str_replace('|', ' or ', $r->permission), $r->route, $r->hits,
                $r->enforced ? 'refused' : 'logged', $r->last_seen_at])
            ->all();

        $this->table(['User', 'Department', 'Role', 'Missing', 'Route', 'Hits', 'Result', 'Last seen'], $rows);

        return self::SUCCESS;
    }
}

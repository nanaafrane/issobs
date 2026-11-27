<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Access\Access;
use Illuminate\Console\Command;

/**
 * What every user can do under the new permissions, module by module, so it can be checked
 * against what they do today before any module is switched over to canDo().
 */
class AccessReport extends Command
{
    protected $signature = 'access:report {--user= : One user (id or email), with every permission listed}';

    protected $description = 'Show each user\'s access per module (none / reports / view / full / custom) under the new permissions';

    public function handle(): int
    {
        $modules = array_keys(config('modules.modules'));

        if ($one = $this->option('user')) {
            $user = User::with(['role', 'department'])->where('id', $one)->orWhere('email', $one)->first();
            if (! $user) {
                $this->error("No user $one.");

                return self::FAILURE;
            }
            $access = Access::for($user);
            $this->info("{$user->name} — {$user->department?->name} / {$user->role?->name}" . ($access->isSuper() ? ' (System: everything)' : ''));
            $rows = [];
            foreach ($modules as $m) {
                foreach (array_keys(config("modules.modules.$m.actions")) as $a) {
                    $rows[] = ["$m.$a", $access->scope("$m.$a") ?? '—'];
                }
            }
            $this->table(['Permission', 'Scope'], $rows);

            return self::SUCCESS;
        }

        $rows = [];
        foreach (User::with(['role', 'department'])->orderBy('name')->get() as $user) {
            $access = Access::for($user);
            $row = [$user->id, $user->name, $user->department?->name ?? '—', $user->role?->name ?? '—'];
            foreach ($modules as $m) {
                $row[] = $access->isSuper() ? 'ALL' : match ($access->level($m)) {
                    'none' => '·', 'reports' => 'reports', 'view' => 'view', 'full' => 'full', default => 'custom',
                };
            }
            $rows[] = $row;
        }
        $this->table(array_merge(['id', 'User', 'Department', 'Role'], $modules), $rows);

        return self::SUCCESS;
    }
}

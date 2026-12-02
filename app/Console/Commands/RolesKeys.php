<?php

namespace App\Console\Commands;

use App\Models\Department;
use App\Models\Role;
use App\Support\Organisation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Check and fix the stable keys of departments and roles (docs/organisation.md).
 *
 *   php artisan roles:keys                          list every department and role with its key
 *   php artisan roles:keys --set=role:27=admin_assistant --set=department:7=administration
 *   php artisan roles:keys --standard               create missing standard departments / roles
 *   php artisan roles:keys --first-watch            also check the IDs the old code hard-coded
 *                                                   (First Watch's install only)
 *
 * Exit code 1 when, with --first-watch, a key is not on the ID the old code used.
 */
class RolesKeys extends Command
{
    protected $signature = 'roles:keys
        {--set=* : kind:id=key, e.g. role:27=admin_assistant (empty key removes it: role:27=)}
        {--standard : create the standard departments and roles that are missing}
        {--first-watch : check the keys sit on the IDs the old code hard-coded (First Watch only)}';

    protected $description = 'List, check and set the stable keys of departments and roles';

    public function handle(): int
    {
        foreach ((array) $this->option('set') as $spec) {
            if (! preg_match('/^(role|department):(\d+)=([a-z_]*)$/', $spec, $m)) {
                $this->error("\"$spec\" is not kind:id=key (e.g. role:27=admin_assistant).");

                return self::FAILURE;
            }
            [, $kind, $id, $key] = $m;
            $model = $kind === 'role' ? Role::class : Department::class;
            $catalogue = $kind === 'role' ? Organisation::ROLES : Organisation::DEPARTMENTS;
            if ($key !== '' && ! isset($catalogue[$key])) {
                $this->error("\"$key\" is not a standard $kind key: " . implode(', ', array_keys($catalogue)) . '.');

                return self::FAILURE;
            }
            if (! $model::whereKey($id)->exists()) {
                $this->error("No $kind has ID $id.");

                return self::FAILURE;
            }
            DB::transaction(function () use ($model, $id, $key) {
                if ($key !== '') {
                    $model::where('key', $key)->where('id', '!=', $id)->update(['key' => null]);
                }
                $model::whereKey($id)->update(['key' => $key === '' ? null : $key]);
            });
            $model::flushKeys();
            $this->info("$kind $id: key " . ($key === '' ? 'removed' : "set to $key") . '.');
        }

        if ($this->option('standard')) {
            $created = Organisation::ensureStandardSet();
            foreach ($created as $kind => $names) {
                foreach ($names as $name) {
                    $this->info("Created $kind: $name");
                }
            }
        } else {
            Organisation::assignKeysByName();
        }

        foreach (['departments' => Department::class, 'roles' => Role::class] as $label => $model) {
            $this->line('');
            $this->line(ucfirst($label));
            $this->table(['ID', 'Name', 'Key', 'Users'], $model::orderBy('id')->get()->map(fn ($r) => [
                $r->id, $r->name, $r->key ?? '-',
                DB::table('users')->where($label === 'roles' ? 'role_id' : 'department_id', $r->id)->count(),
            ])->all());
        }

        $firstWatch = (bool) $this->option('first-watch');
        $problems = array_filter(Organisation::report($firstWatch), fn ($r) => $r['problem'] !== null);
        foreach ($problems as $p) {
            $p['serious'] ? $this->error("{$p['kind']} {$p['key']} ({$p['name']}): {$p['problem']}.")
                : $this->line("<comment>{$p['kind']} {$p['key']} ({$p['name']}):</comment> {$p['problem']}.");
        }
        if (array_filter($problems, fn ($p) => $p['serious'])) {
            $this->line('Fix with --set=kind:id=key (e.g. --set=role:27=admin_assistant), then run this again.');

            return self::FAILURE;
        }
        $this->info($firstWatch ? 'Every key matches the IDs the old code used: routing is unchanged.' : 'Keys checked.');

        return self::SUCCESS;
    }
}

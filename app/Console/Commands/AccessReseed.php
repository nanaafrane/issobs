<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\RolePermission;
use Database\Seeders\AccessSeeder;
use Illuminate\Console\Command;

/**
 * Give roles their AccessSeeder::PROFILES grants again, dropping what they have now. For
 * the switch-over period, after PROFILES is corrected. Once access is managed on the screens
 * this undoes those changes, so it asks first.
 */
class AccessReseed extends Command
{
    protected $signature = 'access:reseed {roles?* : Role names (default: every role)} {--force : Do not ask}';

    protected $description = 'Replace roles\' permissions with the AccessSeeder profiles';

    public function handle(): int
    {
        $names = $this->argument('roles');
        $roles = $names ? Role::whereIn('name', $names)->get() : Role::all();

        if ($names && $roles->count() !== count(array_unique($names))) {
            $this->error('Unknown role(s): ' . implode(', ', array_diff($names, $roles->pluck('name')->all())));

            return self::FAILURE;
        }

        $list = $roles->pluck('name')->implode(', ');
        if (! $this->option('force') && ! $this->confirm("Replace the permissions of: $list?")) {
            return self::FAILURE;
        }

        RolePermission::whereIn('role_id', $roles->pluck('id'))->delete();
        $seeder = new AccessSeeder();
        $seeder->setCommand($this);
        $seeder->run();

        $this->info("Re-seeded: $list.");

        return self::SUCCESS;
    }
}

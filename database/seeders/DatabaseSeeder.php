<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // What every install needs: the standard departments and roles (with their keys),
        // then their default permissions (docs/organisation.md, docs/access-control.md).
        // (ExpenseTypeSeeder is First Watch's own offices and expense types: run it by name there.)
        $this->call([OrganisationSeeder::class, AccessSeeder::class]);

        // Sample clients only on a developer's machine, never on a company's install.
        if (app()->environment('local')) {
            Client::factory()->count(20)->create();
        }

        // User::factory()->create([
        //     'name' => 'Test User',
        //     'email' => 'test@example.com',
        // ]);
    }
}

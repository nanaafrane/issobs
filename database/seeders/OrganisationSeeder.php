<?php

namespace Database\Seeders;

use App\Support\Organisation;
use Illuminate\Database\Seeder;

/**
 * The standard departments and roles with their keys (App\Support\Organisation). On an
 * install that has them already it only adds keys by name; it never renames anything.
 */
class OrganisationSeeder extends Seeder
{
    public function run(): void
    {
        Organisation::ensureStandardSet();
    }
}

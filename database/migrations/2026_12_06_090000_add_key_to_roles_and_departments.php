<?php

use App\Support\Organisation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * roles.key / departments.key: what the code refers to a standard role or department by
 * ("finance_manager", "hr"), in place of its ID (different at every install) or its name
 * (renamed on screen). Keys are given by name here; check them with php artisan roles:keys.
 * docs/organisation.md
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['roles', 'departments'] as $table) {
            if (! Schema::hasColumn($table, 'key')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->string('key', 40)->nullable()->unique()->after('name');
                });
            }
        }

        Organisation::assignKeysByName();
    }

    public function down(): void
    {
        foreach (['roles', 'departments'] as $table) {
            if (Schema::hasColumn($table, 'key')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropUnique(['key']);
                    $t->dropColumn('key');
                });
            }
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** receipt_voids.kind: "void" (after approval, Finance Manager) or "deleted" (before head office approved). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('receipt_voids') && ! Schema::hasColumn('receipt_voids', 'kind')) {
            Schema::table('receipt_voids', fn (Blueprint $t) => $t->string('kind', 10)->default('void')->after('reason'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('receipt_voids', 'kind')) {
            Schema::table('receipt_voids', fn (Blueprint $t) => $t->dropColumn('kind'));
        }
    }
};

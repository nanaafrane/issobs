<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * clients.code: the client's ID in the company's old system (e.g. "ECO-014"). Set when
 * clients are imported; the opening invoices and client credit imports find the client
 * by it first, so "Ecobank Spintex" vs "ECOBANK - SPINTEX" never matters.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('clients', 'code')) {
            Schema::table('clients', function (Blueprint $table) {
                $table->string('code', 40)->nullable()->unique()->after('id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('clients', 'code')) {
            Schema::table('clients', function (Blueprint $table) {
                $table->dropUnique(['code']);
                $table->dropColumn('code');
            });
        }
    }
};

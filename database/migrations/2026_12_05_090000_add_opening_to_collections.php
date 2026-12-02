<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cash and MoMo collected in the old system but not yet banked at the cut-over date
 * (Company setup › Import data › Cash waiting to be banked). Each is a collection with no
 * receipt (origin = 'opening'): it waits on Bank Deposit like any other until it is taken
 * to the bank on a slip. note = what it is ("Tema office safe, receipts R-2201 to R-2230").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collections', function (Blueprint $table) {
            if (! Schema::hasColumn('collections', 'origin')) {
                $table->string('origin', 20)->nullable()->index();
                $table->string('note', 255)->nullable();
                $table->unsignedBigInteger('import_id')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('collections', function (Blueprint $table) {
            $table->dropIndex(['origin']);
            $table->dropIndex(['import_id']);
            $table->dropColumn(['origin', 'note', 'import_id']);
        });
    }
};

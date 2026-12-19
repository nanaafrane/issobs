<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_transactions', function (Blueprint $table) {
            $table->string('narration', 255)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Keep the wider column; existing narrations may use the additional space.
    }
};

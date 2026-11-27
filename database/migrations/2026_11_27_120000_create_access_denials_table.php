<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Requests the module permissions refused (or, in "log" mode, would have refused):
 * one row per user, permission and route. `php artisan access:denials` lists them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_denials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('permission', 190);  // "receipts.create", or "a|b" when either would do
            $table->string('route', 190);
            $table->string('action', 255);      // Controller@method
            $table->boolean('enforced')->default(false);
            $table->unsignedInteger('hits')->default(0);
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();

            $table->unique(['user_id', 'permission', 'route']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_denials');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every change made in the System console: direct data edits (insert / update / delete /
 * revert) and maintenance actions, with who, why, and the row before and after, so any
 * edit can be reverted and any deleted row restored. Read-only in the console itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_changes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('action', 20);                 // insert | update | delete | maintenance
            $table->string('table_name', 100)->nullable()->index();
            $table->string('row_key', 100)->nullable();   // primary key value
            $table->longText('before')->nullable();       // JSON; secret columns encrypted
            $table->longText('after')->nullable();
            $table->text('reason');
            $table->unsignedBigInteger('reverts_id')->nullable();     // this change undid that one
            $table->unsignedBigInteger('reverted_by_id')->nullable(); // that change undid this one
            $table->timestamp('created_at')->nullable();

            $table->index(['table_name', 'row_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_changes');
    }
};

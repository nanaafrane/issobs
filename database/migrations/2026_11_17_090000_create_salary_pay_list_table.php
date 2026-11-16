<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The pay list of a salary payment (App\Support\PayList): salaries saved from the Bank /
 * MoMo / Client pages, confirmed and then approved by a Finance Manager or Director.
 * One row per salary; status saved -> confirmed -> approved, or removed (can be added back).
 * net_at_save / net_at_confirm catch a salary that changed after it was listed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('salary_pay_list')) {
            return;
        }
        Schema::create('salary_pay_list', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('payment_run_id')->index();
            $table->unsignedBigInteger('salary_id')->unique();
            $table->string('status', 10);                       // saved | confirmed | approved | removed
            $table->decimal('net_at_save', 15, 2)->nullable();
            $table->decimal('net_at_confirm', 15, 2)->nullable();
            $table->unsignedBigInteger('saved_by')->nullable();
            $table->timestamp('saved_at')->nullable();
            $table->unsignedBigInteger('confirmed_by')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('removed_by')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_pay_list');
    }
};

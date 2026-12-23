<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Salary budget (App\Support\SalaryBudget): guards ticked for the next payment before it is
 * funded, to know how much to fund. One row per salary; amounts are always the salary's own.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('salary_budget_list')) {
            return;
        }
        Schema::create('salary_budget_list', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('salary_id')->unique();
            $table->unsignedBigInteger('saved_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_budget_list');
    }
};

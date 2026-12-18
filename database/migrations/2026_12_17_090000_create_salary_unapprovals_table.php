<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Approved salaries a Finance Manager unapproved (App\Support\SalaryUnapproval): who, when
 * and the note saying why, with the approval that was taken back. One row per unapproval
 * and payment, so a guard unapproved twice keeps both. Nothing here is edited or deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('salary_unapprovals')) {
            return;
        }
        Schema::create('salary_unapprovals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('salary_id')->index();
            $table->unsignedBigInteger('employee_id')->nullable()->index();
            $table->date('salary_month')->nullable();
            $table->unsignedBigInteger('payment_run_id')->nullable()->index(); // null = approved before payment runs
            $table->decimal('amount', 15, 2)->default(0);                       // what had been paid in it
            $table->string('channel', 10)->nullable();                          // bank | momo
            $table->boolean('after_close')->default(false);                     // the payment was already closed
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->date('approved_on')->nullable();
            $table->unsignedBigInteger('unapproved_by');
            $table->string('note');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_unapprovals');
    }
};

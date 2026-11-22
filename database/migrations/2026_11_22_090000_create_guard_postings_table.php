<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * guard_postings: which client each guard was posted to, on which shift, from when to when
 * (App\Support\Attendance\PostingHistory). employees.client_id only says where a guard is
 * today, so past months' "posted" and "shortage" changed every time a guard was moved.
 *
 * One row per stretch: started_on .. ended_on (null = still posted there). Moving a guard,
 * changing his shift, terminating him or re-instating him closes the open row and opens
 * the next. Rows are written by the employee model and Roster::setShift, and the nightly
 * `staffing:postings` check repairs any drift.
 *
 * History starts the day `staffing:postings` first runs: before that, months are worked
 * out from attendance (see PostingHistory::since()). No existing data is modified.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('guard_postings')) {
            return;
        }
        Schema::create('guard_postings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('client_id');
            $table->string('shift', 10)->nullable();        // day | night | rotate | null (not set)
            $table->date('started_on');
            $table->date('ended_on')->nullable();           // last day posted there; null = still there
            $table->string('source', 12);                   // live | start | repair
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();

            $table->index(['client_id', 'started_on', 'ended_on']);
            $table->index(['employee_id', 'ended_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guard_postings');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A guard ticked by mistake in a closed payment, replaced by the guard who was really paid
 * (App\Support\SalaryReplacement): the unapproval of the first one says who replaced him.
 *
 *  salary_unapprovals.replaced_by      salaries.id of the guard recorded as paid instead
 *  salary_unapprovals.replaced_amount  what that guard was recorded as paid
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('salary_unapprovals', 'replaced_by')) {
            return;
        }
        Schema::table('salary_unapprovals', function (Blueprint $table) {
            $table->unsignedBigInteger('replaced_by')->nullable()->index();
            $table->decimal('replaced_amount', 15, 2)->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('salary_unapprovals', 'replaced_by')) {
            Schema::table('salary_unapprovals', fn (Blueprint $t) => $t->dropColumn(['replaced_by', 'replaced_amount']));
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One Excel upload of any kind (App\Support\Imports): employees now; clients, opening
 * invoices, client credit, bank and creditor balances as they are added for onboarding
 * a new company. Every kind goes upload -> preview (nothing saved) -> confirm.
 *
 * New-employee uploads used to live in employee_imports (mode = create). They are
 * copied here with the same ids, so links to earlier uploads and their error reports
 * keep working. employee_imports stays for the bulk UPDATE screen (mode = update).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('data_imports')) {
            Schema::create('data_imports', function (Blueprint $table) {
                $table->id();
                $table->string('type', 40);                 // employees, clients, opening_invoices ...
                $table->unsignedBigInteger('user_id')->index();
                $table->string('original_name');
                $table->string('stored_path');
                $table->string('status', 20)->default('previewed');   // previewed | completed
                $table->json('options')->nullable();       // the upload form's own fields (e.g. approver_id)
                $table->unsignedInteger('total_rows')->default(0);
                $table->unsignedInteger('valid_rows')->default(0);
                $table->unsignedInteger('error_rows')->default(0);
                $table->unsignedInteger('warning_rows')->default(0);
                $table->unsignedInteger('created_count')->default(0);
                $table->unsignedInteger('skipped_count')->default(0);
                $table->json('created_ids')->nullable();   // spreadsheet row => id created
                $table->decimal('expected_total', 15, 2)->nullable();  // control total typed by the user
                $table->decimal('actual_total', 15, 2)->nullable();    // the same total from the ready rows
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();

                $table->index(['type', 'user_id', 'status']);
            });
        }

        if (Schema::hasTable('employee_imports') && ! DB::table('data_imports')->exists()) {
            DB::table('employee_imports')->where(fn ($q) => $q->where('mode', 'create')->orWhereNull('mode'))->orderBy('id')
                ->chunk(200, function ($rows) {
                    DB::table('data_imports')->insert($rows->map(fn ($r) => [
                        'id' => $r->id,
                        'type' => 'employees',
                        'user_id' => $r->user_id,
                        'original_name' => $r->original_name,
                        'stored_path' => $r->stored_path,
                        'status' => $r->status,
                        'options' => json_encode(['approver_id' => $r->approver_id]),
                        'total_rows' => $r->total_rows ?? 0,
                        'valid_rows' => $r->valid_rows ?? 0,
                        'error_rows' => $r->error_rows ?? 0,
                        'created_count' => $r->created_count ?? 0,
                        'skipped_count' => $r->skipped_count ?? 0,
                        'created_ids' => $r->created_ids,
                        'completed_at' => $r->completed_at,
                        'created_at' => $r->created_at,
                        'updated_at' => $r->updated_at,
                    ])->all());
                });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('data_imports');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Permissions per module and action, given to roles and to single users.
 * See docs/access-control.md. Nothing checks these yet: the existing hasRole()
 * checks keep working until each module is switched over.
 */
return new class extends Migration
{
    public function up(): void
    {
        // One row per "<module>.<action>" in config/modules.php (kept in step by AccessSeeder).
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->string('module', 50)->index();
            $table->string('action', 50);
            $table->string('label');
            $table->timestamps();
        });

        // What a role gives. department_id set = only for holders of the role in that
        // department (today "Manager" means different things in HR and Administration).
        Schema::create('role_permission', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            // cascade, not null-on-delete: a removed department must not widen the grant to every department
            $table->foreignId('department_id')->nullable()->constrained('departments')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->string('scope', 10)->default('all'); // office | group | all
            $table->timestamps();

            $table->unique(['role_id', 'department_id', 'permission_id'], 'role_permission_unique');
        });

        // One user's exceptions to their role: allow (with a scope) or deny.
        Schema::create('user_permission', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->string('effect', 5);                  // allow | deny
            $table->string('scope', 10)->nullable();      // for allow
            $table->unsignedBigInteger('granted_by')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'permission_id']);
        });

        // Every change to who can do what.
        Schema::create('permission_audits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->string('subject_type', 10);           // role | user
            $table->unsignedBigInteger('subject_id');
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_audits');
        Schema::dropIfExists('user_permission');
        Schema::dropIfExists('role_permission');
        Schema::dropIfExists('permissions');
    }
};

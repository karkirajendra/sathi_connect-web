<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batch 1A — admin RBAC. One RBAC schema only.
 *
 * Adapted from the consultancy custom RBAC (roles / permissions /
 * role_permission / admin_user_role with `module` and `is_system`), renamed to
 * the blueprint's admin-scoped table names so they can never be mistaken for
 * public-user roles. Roles are archived via `is_active` instead of soft
 * deletes (blueprint archive/restore endpoints). Pivots cascade only when a
 * role/permission is hard-deleted by an authorized maintenance process.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('module', 50)->index();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('admin_roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('admin_permission_role', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admin_role_id')->constrained('admin_roles')->cascadeOnDelete();
            $table->foreignId('admin_permission_id')->constrained('admin_permissions')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['admin_role_id', 'admin_permission_id']);
            $table->index(['admin_permission_id', 'admin_role_id']);
        });

        Schema::create('admin_role_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admin_user_id')->constrained('admin_users')->cascadeOnDelete();
            $table->foreignId('admin_role_id')->constrained('admin_roles')->restrictOnDelete();
            $table->foreignId('assigned_by_admin_user_id')->nullable()
                ->constrained('admin_users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['admin_user_id', 'admin_role_id']);
            $table->index(['admin_role_id', 'admin_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_role_user');
        Schema::dropIfExists('admin_permission_role');
        Schema::dropIfExists('admin_roles');
        Schema::dropIfExists('admin_permissions');
    }
};

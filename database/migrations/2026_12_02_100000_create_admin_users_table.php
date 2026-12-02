<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batch 1A — administrator identity, separate from `users` (independent ID
 * sequence) and its own password broker table. Consultancy-only columns
 * (branch, bank, access_type, email mailbox access, duplicate last-login
 * columns, persisted MFA QR image) are intentionally absent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_users', function (Blueprint $table): void {
            $table->id();
            $table->string('first_name', 80);
            $table->string('middle_name', 80)->nullable();
            $table->string('last_name', 80);
            $table->string('username', 50)->unique();
            $table->string('email', 254)->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('mobile', 32)->nullable();
            $table->string('password');
            $table->string('image')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_mfa_enabled')->default(false);
            $table->text('mfa_secret_code')->nullable();
            $table->text('mfa_recovery_codes')->nullable();
            $table->timestamp('mfa_confirmed_at')->nullable();
            $table->unsignedBigInteger('last_mfa_counter')->nullable();
            $table->timestamp('password_changed_at')->nullable();
            $table->unsignedInteger('auth_version')->default(1);
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            // Kept nullable for Authenticatable compatibility; admin remember-me is disabled.
            $table->rememberToken();
            $table->foreignId('created_by_admin_user_id')->nullable()
                ->constrained('admin_users')->restrictOnDelete();
            $table->foreignId('updated_by_admin_user_id')->nullable()
                ->constrained('admin_users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'deleted_at']);
        });

        Schema::create('admin_password_reset_tokens', function (Blueprint $table): void {
            $table->string('email', 254)->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_password_reset_tokens');
        Schema::dropIfExists('admin_users');
    }
};

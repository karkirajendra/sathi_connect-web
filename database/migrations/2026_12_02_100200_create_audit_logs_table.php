<?php

declare(strict_types=1);

use App\Support\Database\SchemaConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batch 1A — append-only security/moderation audit trail with typed actors.
 * Used instead of Spatie Activitylog (see docs/reuse-register.md) so an event
 * is never recorded twice and an actor can never be an ambiguous numeric ID.
 * No `updated_at`: rows are never edited.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('actor_admin_user_id')->nullable()->constrained('admin_users')->restrictOnDelete();
            $table->string('action', 100);
            $table->string('subject_type', 80)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('safe_changes')->nullable();
            $table->string('request_id', 64)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->nullable();

            $table->index(['actor_user_id', 'occurred_at']);
            $table->index(['actor_admin_user_id', 'occurred_at']);
            $table->index(['action', 'occurred_at']);
            $table->index(['subject_type', 'subject_id']);
        });

        SchemaConstraints::check(
            'audit_logs',
            'audit_logs_single_actor_chk',
            'NOT (`actor_user_id` IS NOT NULL AND `actor_admin_user_id` IS NOT NULL)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};

<?php

declare(strict_types=1);

use App\Support\Database\SchemaConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batch 1E — reports, reviews and append-only moderation actions.
 *
 * Deviation (docs/database-design.md): moderation_actions gains
 * `target_review_id` because review hide/restore are moderation actions in
 * the blueprint admin API; "exactly one target" now spans user, activity and
 * review. Report workflow transitions without an affected target
 * (assign/start-review) are recorded in audit_logs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reporter_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('reported_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('activity_id')->nullable()->constrained('activities')->restrictOnDelete();
            $table->foreignId('message_id')->nullable()->constrained('messages')->restrictOnDelete();
            $table->string('reason_code', 40);
            $table->string('details', 1000)->nullable();
            $table->string('status', 20)->default('open');
            $table->foreignId('assigned_admin_user_id')->nullable()->constrained('admin_users')->restrictOnDelete();
            $table->string('resolution_outcome', 300)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['assigned_admin_user_id', 'status']);
            $table->index(['reporter_user_id', 'created_at']);
        });

        SchemaConstraints::check('reports', 'reports_single_target_chk', '((`reported_user_id` IS NOT NULL) + (`activity_id` IS NOT NULL) + (`message_id` IS NOT NULL)) = 1');
        SchemaConstraints::check('reports', 'reports_not_self_chk', '`reported_user_id` IS NULL OR `reported_user_id` <> `reporter_user_id`');
        SchemaConstraints::check('reports', 'reports_status_chk', SchemaConstraints::in('status', ['open', 'investigating', 'resolved', 'dismissed']));
        SchemaConstraints::check('reports', 'reports_reason_chk', SchemaConstraints::in('reason_code', [
            'harassment', 'misleading_activity', 'spam', 'impersonation', 'inappropriate_content', 'safety_concern', 'other',
        ]));

        Schema::create('reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->restrictOnDelete();
            $table->foreignId('reviewer_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewee_user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->string('comment', 500)->nullable();
            $table->string('status', 20)->default('visible');
            $table->foreignId('moderated_by_admin_user_id')->nullable()->constrained('admin_users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['activity_id', 'reviewer_user_id', 'reviewee_user_id']);
            $table->index(['reviewee_user_id', 'status']);
        });

        SchemaConstraints::check('reviews', 'reviews_rating_chk', '`rating` BETWEEN 1 AND 5');
        SchemaConstraints::check('reviews', 'reviews_not_self_chk', '`reviewer_user_id` <> `reviewee_user_id`');
        SchemaConstraints::check('reviews', 'reviews_status_chk', SchemaConstraints::in('status', ['visible', 'hidden']));

        Schema::create('moderation_actions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_id')->nullable()->constrained('reports')->restrictOnDelete();
            $table->foreignId('admin_user_id')->constrained('admin_users')->restrictOnDelete();
            $table->foreignId('target_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('target_activity_id')->nullable()->constrained('activities')->restrictOnDelete();
            $table->foreignId('target_review_id')->nullable()->constrained('reviews')->restrictOnDelete();
            $table->string('action', 40);
            $table->string('reason', 500);
            $table->string('previous_state', 40)->nullable();
            $table->string('new_state', 40)->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->nullable();

            $table->index(['target_user_id', 'occurred_at']);
            $table->index(['target_activity_id', 'occurred_at']);
            $table->index(['admin_user_id', 'occurred_at']);
        });

        SchemaConstraints::check('moderation_actions', 'moderation_actions_single_target_chk', '((`target_user_id` IS NOT NULL) + (`target_activity_id` IS NOT NULL) + (`target_review_id` IS NOT NULL)) = 1');
        SchemaConstraints::check('moderation_actions', 'moderation_actions_action_chk', SchemaConstraints::in('action', [
            'user_suspended', 'user_restored', 'activity_cancelled', 'review_hidden', 'review_restored',
        ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_actions');
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('reports');
    }
};

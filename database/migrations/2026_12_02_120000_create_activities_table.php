<?php

declare(strict_types=1);

use App\Support\Database\SchemaConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batch 1C — the shared aggregate for local activities, trips and rides.
 * Lifecycle: draft -> published -> completed | cancelled; draft -> cancelled.
 * Capacity counts the host plus accepted members. There is no `is_full`
 * flag: availability is computed from members/reservations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('host_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('activity_category_id')->constrained('activity_categories')->restrictOnDelete();
            $table->string('title', 150);
            $table->text('description');
            $table->foreignId('meeting_location_id')->constrained('locations')->restrictOnDelete();
            $table->foreignId('destination_location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->unsignedSmallInteger('capacity');
            $table->unsignedBigInteger('estimated_cost_minor')->nullable();
            $table->char('currency', 3)->default('NPR');
            $table->string('experience_required', 20)->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'activity_category_id', 'starts_at']);
            $table->index(['host_user_id', 'status']);
            $table->index(['meeting_location_id', 'status']);
        });

        SchemaConstraints::check('activities', 'activities_interval_chk', '`ends_at` > `starts_at`');
        SchemaConstraints::check('activities', 'activities_capacity_chk', '`capacity` >= 2');
        SchemaConstraints::check('activities', 'activities_status_chk', SchemaConstraints::in('status', ['draft', 'published', 'completed', 'cancelled']));
        SchemaConstraints::check('activities', 'activities_experience_chk', SchemaConstraints::in('experience_required', ['beginner', 'intermediate', 'advanced'], nullable: true));
        SchemaConstraints::check('activities', 'activities_published_at_chk', "`status` NOT IN ('published', 'completed') OR `published_at` IS NOT NULL");
        SchemaConstraints::check('activities', 'activities_cancelled_at_chk', "`status` <> 'cancelled' OR `cancelled_at` IS NOT NULL");
        SchemaConstraints::check('activities', 'activities_completed_at_chk', "`status` <> 'completed' OR `completed_at` IS NOT NULL");
    }

    public function down(): void
    {
        Schema::dropIfExists('activities');
    }
};

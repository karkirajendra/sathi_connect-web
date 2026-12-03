<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - activity_polls (+ options, votes): members vote on dates or choices for a plan.
 * - activity_photos: photos members share after a plan; re-encoded, private,
 *   visible to that plan's members only.
 * - activities.repeat_of_activity_id: links a repeated plan to the one it was copied from.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_polls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
            $table->foreignId('created_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('question', 150);
            $table->boolean('multiple')->default(true);
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['activity_id', 'id']);
        });

        Schema::create('activity_poll_options', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('poll_id')->constrained('activity_polls')->cascadeOnDelete();
            $table->string('label', 80);
            $table->timestamp('starts_at')->nullable();
            $table->unsignedTinyInteger('position');
        });

        Schema::create('activity_poll_votes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('poll_id')->constrained('activity_polls')->cascadeOnDelete();
            $table->foreignId('option_id')->constrained('activity_poll_options')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['option_id', 'user_id']);
            $table->index(['poll_id', 'user_id']);
        });

        Schema::create('activity_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('path', 120);
            $table->string('thumb_path', 120);
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->string('caption', 140)->nullable();
            $table->timestamps();
            $table->index(['activity_id', 'id']);
        });

        Schema::table('activities', function (Blueprint $table): void {
            $table->foreignId('repeat_of_activity_id')->nullable()->after('ride_series_id')->constrained('activities')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('repeat_of_activity_id');
        });
        Schema::dropIfExists('activity_photos');
        Schema::dropIfExists('activity_poll_votes');
        Schema::dropIfExists('activity_poll_options');
        Schema::dropIfExists('activity_polls');
    }
};

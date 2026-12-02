<?php

declare(strict_types=1);

use App\Support\Database\SchemaConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batch 1B — user interests, preferred categories and private availability.
 *
 * Availability non-overlap per user cannot be expressed as a MySQL constraint;
 * the availability service enforces it under a lock on the owning user row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_interests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('interest_id')->constrained('interests')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'interest_id']);
            $table->index(['interest_id', 'user_id']);
        });

        Schema::create('user_category_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('activity_category_id')->constrained('activity_categories')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'activity_category_id']);
            $table->index(['activity_category_id', 'user_id']);
        });

        Schema::create('availabilities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamps();

            $table->index(['user_id', 'starts_at', 'ends_at']);
        });

        SchemaConstraints::check('availabilities', 'availabilities_interval_chk', '`ends_at` > `starts_at`');
    }

    public function down(): void
    {
        Schema::dropIfExists('availabilities');
        Schema::dropIfExists('user_category_preferences');
        Schema::dropIfExists('user_interests');
    }
};

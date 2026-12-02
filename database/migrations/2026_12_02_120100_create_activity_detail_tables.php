<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batch 1C — activity interest tags and the local/trip itinerary.
 * Ride routes use `ride_stops`, never `itinerary_stops`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_interests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
            $table->foreignId('interest_id')->constrained('interests')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['activity_id', 'interest_id']);
            $table->index(['interest_id', 'activity_id']);
        });

        Schema::create('itinerary_stops', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->timestamp('planned_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->unique(['activity_id', 'position']);
            $table->index('location_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('itinerary_stops');
        Schema::dropIfExists('activity_interests');
    }
};

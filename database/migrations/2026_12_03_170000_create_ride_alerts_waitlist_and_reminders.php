<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - ride_alerts: a member's saved route; matched against rides as they are
 *   published (pickup/drop-off within walking distance, in route order).
 * - activity_waitlist: members queued for a full plan or ride; notified in
 *   order when a spot opens. A place in line is never a seat: the host still
 *   decides on the request.
 * - activities.*_at: one-shot markers so each reminder is sent once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ride_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('pickup_location_id')->constrained('locations')->cascadeOnDelete();
            $table->foreignId('dropoff_location_id')->constrained('locations')->cascadeOnDelete();
            $table->decimal('radius_km', 4, 1)->default(1.5);
            $table->unsignedTinyInteger('seats')->default(1);
            $table->timestamp('expires_at');
            $table->timestamp('last_notified_at')->nullable();
            $table->unsignedInteger('match_count')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'pickup_location_id', 'dropoff_location_id'], 'ride_alerts_route_unique');
            $table->index(['pickup_location_id', 'dropoff_location_id', 'expires_at'], 'ride_alerts_lookup_idx');
        });

        Schema::create('activity_waitlist', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
            $table->unique(['activity_id', 'user_id']);
            $table->index(['activity_id', 'notified_at', 'id'], 'activity_waitlist_queue_idx');
        });

        Schema::table('activities', function (Blueprint $table): void {
            $table->timestamp('reminded_day_at')->nullable()->after('completed_at');
            $table->timestamp('reminded_hour_at')->nullable()->after('reminded_day_at');
            $table->timestamp('completion_nudged_at')->nullable()->after('reminded_hour_at');
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table): void {
            $table->dropColumn(['reminded_day_at', 'reminded_hour_at', 'completion_nudged_at']);
        });
        Schema::dropIfExists('activity_waitlist');
        Schema::dropIfExists('ride_alerts');
    }
};

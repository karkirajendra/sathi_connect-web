<?php

declare(strict_types=1);

use App\Support\Database\SchemaConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batch 1C — planned carpool extension of an activity (1:1), its ordered
 * stops and seat reservations.
 *
 * Database-enforced invariants:
 *  - one ride per activity; 1–6 passenger seats; free rides by default;
 *  - stops: unique position and unique location per ride, positions 0..9;
 *  - reservation pickup/dropoff stops belong to the SAME ride (composite FKs
 *    onto ride_stops(ride_id, id));
 *  - reservation passenger equals the join request's requester (composite FK
 *    onto join_requests(id, requester_user_id));
 *  - one reservation per join request and per (ride, passenger).
 *
 * Service-enforced invariants (cross-row): pickup.position < dropoff.position,
 * contiguous positions with increasing times, confirmed count <= seats.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rides', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('activity_id')->unique()->constrained('activities')->restrictOnDelete();
            $table->string('vehicle_type', 20);
            $table->unsignedTinyInteger('passenger_seats');
            $table->unsignedBigInteger('contribution_minor')->default(0);
            $table->string('notes', 300)->nullable();
            $table->timestamps();
        });

        SchemaConstraints::check('rides', 'rides_vehicle_type_chk', SchemaConstraints::in('vehicle_type', ['car', 'van']));
        SchemaConstraints::check('rides', 'rides_passenger_seats_chk', '`passenger_seats` BETWEEN 1 AND 6');

        Schema::create('ride_stops', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ride_id')->constrained('rides')->restrictOnDelete();
            $table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
            $table->unsignedTinyInteger('position');
            $table->timestamp('estimated_at');
            $table->timestamps();

            $table->unique(['ride_id', 'position']);
            $table->unique(['ride_id', 'location_id']);
            $table->unique(['ride_id', 'id']);
            $table->index(['location_id', 'ride_id']);
        });

        SchemaConstraints::check('ride_stops', 'ride_stops_position_chk', '`position` <= 9');

        Schema::create('ride_reservations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ride_id')->constrained('rides')->restrictOnDelete();
            $table->unsignedBigInteger('join_request_id')->unique();
            $table->unsignedBigInteger('passenger_user_id');
            $table->unsignedBigInteger('pickup_ride_stop_id');
            $table->unsignedBigInteger('dropoff_ride_stop_id');
            $table->timestamp('requested_pickup_from');
            $table->timestamp('requested_pickup_to');
            $table->string('status', 20)->default('pending');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->unique(['ride_id', 'passenger_user_id']);
            $table->index(['ride_id', 'status']);
            $table->index(['passenger_user_id', 'status']);

            $table->foreign('passenger_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['join_request_id', 'passenger_user_id'], 'ride_reservations_request_passenger_fk')
                ->references(['id', 'requester_user_id'])->on('join_requests')->restrictOnDelete();
            $table->foreign(['ride_id', 'pickup_ride_stop_id'], 'ride_reservations_pickup_stop_fk')
                ->references(['ride_id', 'id'])->on('ride_stops')->restrictOnDelete();
            $table->foreign(['ride_id', 'dropoff_ride_stop_id'], 'ride_reservations_dropoff_stop_fk')
                ->references(['ride_id', 'id'])->on('ride_stops')->restrictOnDelete();
        });

        SchemaConstraints::check('ride_reservations', 'ride_reservations_status_chk', SchemaConstraints::in('status', ['pending', 'confirmed', 'rejected', 'cancelled']));
        SchemaConstraints::check('ride_reservations', 'ride_reservations_distinct_stops_chk', '`pickup_ride_stop_id` <> `dropoff_ride_stop_id`');
        SchemaConstraints::check('ride_reservations', 'ride_reservations_window_chk', '`requested_pickup_to` >= `requested_pickup_from`');
        SchemaConstraints::check('ride_reservations', 'ride_reservations_confirmed_at_chk', "`status` <> 'confirmed' OR `confirmed_at` IS NOT NULL");
    }

    public function down(): void
    {
        Schema::dropIfExists('ride_reservations');
        Schema::dropIfExists('ride_stops');
        Schema::dropIfExists('rides');
    }
};

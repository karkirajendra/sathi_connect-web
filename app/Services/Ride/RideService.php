<?php

declare(strict_types=1);

namespace App\Services\Ride;

use App\DTOs\Ride\RideData;
use App\DTOs\Ride\RideStopData;
use App\Enums\Activity\ActivityStatus;
use App\Enums\Activity\MemberRole;
use App\Enums\Activity\MemberStatus;
use App\Enums\Catalog\CategoryKind;
use App\Exceptions\ApiException;
use App\Models\Activity\Activity;
use App\Models\Activity\ActivityMember;
use App\Models\Catalog\ActivityCategory;
use App\Models\Ride\Ride;
use App\Models\Ride\RideReservation;
use App\Models\Ride\RideStop;
use App\Models\User\User;
use App\Services\Activity\ActivityLocks;
use App\Services\Activity\ActivityRules;
use App\Services\Audit\AuditLogger;
use App\Support\Database\Tx;

/**
 * Planned carpools (blueprint §16.1): activity + ride + ordered stops are one
 * aggregate, created and updated atomically. Activity meeting/destination and
 * time bounds are DERIVED from the first/last stop (never contradictory client
 * input). Capacity = passenger seats + driver. Free rides only.
 */
final class RideService
{
    public function __construct(
        private readonly ActivityLocks $locks,
        private readonly ActivityRules $rules,
        private readonly AuditLogger $audit,
    ) {}

    public function create(User $host, RideData $data): Ride
    {
        $this->assertStops((array) $data->stops);

        return Tx::run(function () use ($host, $data): Ride {
            $categoryId = $data->categoryId ?? ActivityCategory::query()->active()->where('kind', CategoryKind::Ride->value)->orderBy('id')->value('id');
            if ($categoryId === null) {
                throw ApiException::conflict('Ride sharing is not available right now.', 'CATEGORY_INACTIVE');
            }

            $activity = new Activity;
            $activity->forceFill([
                'host_user_id' => $host->id,
                'activity_category_id' => $categoryId,
                'title' => $data->title,
                'description' => $data->description,
                'capacity' => (int) $data->passengerSeats + 1,
                'currency' => 'NPR',
                'status' => ActivityStatus::Draft,
            ] + $this->boundsFrom($data->stops))->save();

            ActivityMember::query()->forceCreate([
                'activity_id' => $activity->id, 'user_id' => $host->id,
                'role' => MemberRole::Host, 'status' => MemberStatus::Active, 'joined_at' => now(),
            ]);

            $ride = Ride::query()->forceCreate([
                'activity_id' => $activity->id,
                'vehicle_type' => $data->vehicleType,
                'passenger_seats' => $data->passengerSeats,
                'contribution_minor' => 0,
                'notes' => $data->notes,
            ] + $data->options);
            $this->writeStops($ride, $data->stops);

            $this->audit->record('ride.created', $host, $activity);

            return $ride;
        });
    }

    /**
     * Route edits replace all stops and are allowed only while the ride has no
     * reservation rows at all (stops referenced by any reservation are never
     * altered in place). Seats may not drop below confirmed passengers.
     */
    public function update(User $host, Ride $ride, RideData $data): Ride
    {
        if ($data->stops !== null) {
            $this->assertStops($data->stops);
        }

        return Tx::run(function () use ($host, $ride, $data): Ride {
            [$activity, $ride] = $this->locks->lock((int) $ride->activity_id);
            $this->rules->assertHost($host, $activity);
            $this->rules->assertStatus($activity, ActivityStatus::Draft, ActivityStatus::Published);
            $this->rules->assertNotStarted($activity);

            $activityFields = array_filter(['title' => $data->title, 'description' => $data->description], static fn ($v) => $v !== null);
            $rideFields = array_filter(['vehicle_type' => $data->vehicleType, 'passenger_seats' => $data->passengerSeats], static fn ($v) => $v !== null);
            if ($data->notesPresent) {
                $rideFields['notes'] = $data->notes;
            }
            $rideFields += $data->options;

            if (isset($rideFields['passenger_seats'])) {
                if ((int) $rideFields['passenger_seats'] < $this->rules->confirmedSeatCount($ride)) {
                    throw ApiException::conflict('Seats cannot be fewer than confirmed passengers.', 'CAPACITY_CONFLICT');
                }
                $activityFields['capacity'] = (int) $rideFields['passenger_seats'] + 1;
            }

            if ($data->stops !== null) {
                if (RideReservation::query()->where('ride_id', $ride->id)->exists()) {
                    throw ApiException::conflict('The route is locked once passengers have requested seats. Cancel and repost to change it.', 'ROUTE_LOCKED');
                }
                RideStop::query()->where('ride_id', $ride->id)->delete();
                $this->writeStops($ride, $data->stops);
                $activityFields += $this->boundsFrom($data->stops);
            }

            $activity->forceFill($activityFields)->save();
            $ride->forceFill($rideFields)->save();
            $this->audit->record('ride.updated', $host, $activity, ['route_changed' => $data->stops !== null]);

            return $ride;
        });
    }

    /** @param list<RideStopData> $stops */
    private function assertStops(array $stops): void
    {
        if (count($stops) < 2 || count($stops) > 10) {
            throw ApiException::invalid('stops', 'A ride needs 2 to 10 stops.');
        }
        foreach ($stops as $i => $stop) {
            if ($i > 0 && $stop->estimatedAt->lte($stops[$i - 1]->estimatedAt)) {
                throw ApiException::invalid("stops.{$i}.estimated_at", 'Stop times must increase along the route.', 'ROUTE_TIMES_INVALID');
            }
        }
        if ($stops[0]->estimatedAt->lte(now())) {
            throw ApiException::invalid('stops.0.estimated_at', 'The ride must start in the future.');
        }
    }

    /**
     * @param  list<RideStopData>  $stops
     * @return array<string, mixed>
     */
    private function boundsFrom(array $stops): array
    {
        $first = $stops[0];
        $last = $stops[array_key_last($stops)];

        return [
            'meeting_location_id' => $first->locationId,
            'destination_location_id' => $last->locationId,
            'starts_at' => $first->estimatedAt,
            'ends_at' => $last->estimatedAt,
        ];
    }

    /** @param list<RideStopData> $stops */
    private function writeStops(Ride $ride, array $stops): void
    {
        foreach ($stops as $position => $stop) {
            RideStop::query()->forceCreate([
                'ride_id' => $ride->id, 'location_id' => $stop->locationId,
                'position' => $position, 'estimated_at' => $stop->estimatedAt,
            ]);
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Resources\Activity;

use App\Enums\Ride\Luggage;
use App\Http\Resources\Catalog\CategoryResource;
use App\Http\Resources\Catalog\InterestResource;
use App\Http\Resources\Catalog\LocationResource;
use App\Http\Resources\Ride\RideStopResource;
use App\Http\Resources\User\UserSummaryResource;
use App\Models\Activity\Activity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Activity (local / trip / ride). Availability is computed server-side from
 * members or confirmed seats; the client never supplies it. Meeting points
 * are public catalog places only.
 *
 * @mixin Activity
 */
final class ActivityResource extends JsonResource
{
    /** Viewer-relative state, set per instance by the controller. */
    public ?array $viewer = null;

    /** Trust signals for the host (see HostStats); only set where shown. */
    public ?array $hostStats = null;

    /** @param array<int, array<string, mixed>> $states */
    public static function collectionWithViewer(iterable $activities, array $states): AnonymousResourceCollection
    {
        $collection = self::collection($activities);
        $collection->collection->each(fn (self $r) => $r->viewer = $states[$r->resource->id] ?? null);

        return $collection;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $ride = $this->relationLoaded('ride') ? $this->ride : null;
        $spots = $ride !== null
            ? max(0, (int) $ride->passenger_seats - (int) ($ride->confirmed_reservations_count ?? 0))
            : max(0, (int) $this->capacity - (int) ($this->active_members_count ?? 0));

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status->value,
            'category' => new CategoryResource($this->whenLoaded('category')),
            'host' => $this->when($this->relationLoaded('host'), fn () => $this->host ? new UserSummaryResource($this->host) : null),
            'meeting_location' => new LocationResource($this->whenLoaded('meetingLocation')),
            'destination_location' => $this->destinationLocation ? new LocationResource($this->destinationLocation) : null,
            'starts_at' => $this->starts_at->toIso8601ZuluString(),
            'ends_at' => $this->ends_at->toIso8601ZuluString(),
            'capacity' => (int) $this->capacity,
            'available_spots' => $spots,
            'is_full' => $spots === 0,
            'estimated_cost_minor' => $this->estimated_cost_minor,
            'currency' => $this->currency,
            'experience_required' => $this->experience_required?->value,
            'interests' => InterestResource::collection($this->whenLoaded('interests')),
            'itinerary' => $this->whenLoaded('itineraryStops', fn () => $this->itineraryStops->map(fn ($s) => [
                'position' => $s->position,
                'location' => new LocationResource($s->location),
                'planned_at' => $s->planned_at?->toIso8601ZuluString(),
                'notes' => $s->notes,
            ])->values()),
            'ride' => $ride ? [
                'id' => $ride->id,
                'vehicle_type' => $ride->vehicle_type->value,
                'passenger_seats' => (int) $ride->passenger_seats,
                'seats_available' => $spots,
                'contribution_minor' => (int) $ride->contribution_minor,
                'notes' => $ride->notes,
                'instant_booking' => (bool) $ride->instant_booking,
                'vehicle_model' => $ride->vehicle_model,
                'vehicle_colour' => $ride->vehicle_colour,
                // Plate digits help passengers find the right car; only the driver and confirmed passengers see them.
                'plate_suffix' => $this->canSeePlate() ? $ride->plate_suffix : null,
                'smoking_allowed' => (bool) $ride->smoking_allowed,
                'pets_allowed' => (bool) $ride->pets_allowed,
                'luggage' => ($ride->luggage ?? Luggage::Small)->value,
                'quiet_ride' => (bool) $ride->quiet_ride,
                'stops' => RideStopResource::collection($ride->stops),
            ] : null,
            'published_at' => $this->published_at?->toIso8601ZuluString(),
            'cancelled_at' => $this->cancelled_at?->toIso8601ZuluString(),
            'completed_at' => $this->completed_at?->toIso8601ZuluString(),
            'viewer' => $this->viewer,
            'host_stats' => $this->when($this->hostStats !== null, fn () => $this->hostStats),
        ];
    }

    private function canSeePlate(): bool
    {
        $viewer = is_array($this->viewer ?? null) ? $this->viewer : [];

        return ($viewer['role'] ?? null) === 'host' || ($viewer['membership'] ?? null) === 'active';
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Resources\Ride;

use App\Http\Resources\User\UserSummaryResource;
use App\Models\Ride\RideReservation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RideReservation */
final class ReservationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'join_request_id' => $this->join_request_id,
            'passenger' => new UserSummaryResource($this->whenLoaded('passenger')),
            'pickup' => new RideStopResource($this->whenLoaded('pickupStop')),
            'dropoff' => new RideStopResource($this->whenLoaded('dropoffStop')),
            'requested_pickup_from' => $this->requested_pickup_from->toIso8601ZuluString(),
            'requested_pickup_to' => $this->requested_pickup_to->toIso8601ZuluString(),
            'confirmed_at' => $this->confirmed_at?->toIso8601ZuluString(),
            'cancelled_at' => $this->cancelled_at?->toIso8601ZuluString(),
            'ride' => $this->whenLoaded('ride', fn () => $this->ride->relationLoaded('activity') ? [
                'id' => $this->ride->id,
                'activity_id' => $this->ride->activity_id,
                'title' => $this->ride->activity->title,
                'status' => $this->ride->activity->status->value,
                'starts_at' => $this->ride->activity->starts_at->toIso8601ZuluString(),
                'host' => $this->ride->activity->relationLoaded('host') ? new UserSummaryResource($this->ride->activity->host) : null,
            ] : null),
        ];
    }
}

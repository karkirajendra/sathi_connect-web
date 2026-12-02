<?php

declare(strict_types=1);

namespace App\Http\Resources\Activity;

use App\Http\Resources\Ride\ReservationResource;
use App\Http\Resources\User\UserSummaryResource;
use App\Models\Activity\JoinRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin JoinRequest */
final class JoinRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $viewerId = (int) $request->user()?->getKey();

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'message' => $this->message,
            'direction' => (int) $this->requester_user_id === $viewerId ? 'outgoing' : 'incoming',
            'requester' => new UserSummaryResource($this->whenLoaded('requester')),
            'activity' => $this->whenLoaded('activity', fn () => [
                'id' => $this->activity->id,
                'title' => $this->activity->title,
                'kind' => $this->activity->relationLoaded('category') ? $this->activity->category->kind->value : null,
                'status' => $this->activity->status->value,
                'starts_at' => $this->activity->starts_at->toIso8601ZuluString(),
            ]),
            'reservation' => $this->whenLoaded('rideReservation', fn () => $this->rideReservation ? new ReservationResource($this->rideReservation) : null),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'decided_at' => $this->decided_at?->toIso8601ZuluString(),
        ];
    }
}

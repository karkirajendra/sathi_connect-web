<?php

declare(strict_types=1);

namespace App\Http\Resources\Ride;

use App\Http\Resources\Catalog\LocationResource;
use App\Models\Ride\RideStop;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RideStop */
final class RideStopResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'position' => $this->position,
            'estimated_at' => $this->estimated_at->toIso8601ZuluString(),
            'location' => new LocationResource($this->whenLoaded('location')),
        ];
    }
}

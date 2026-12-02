<?php

declare(strict_types=1);

namespace App\Http\Resources\Social;

use App\Http\Resources\User\PublicProfileResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A connection from the VIEWER's perspective. @mixin \App\Models\Social\Connection */
final class ConnectionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $viewerId = (int) $request->user()->getKey();
        $other = (int) $this->user_low_id === $viewerId ? $this->userHigh : $this->userLow;

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'direction' => (int) $this->requested_by_user_id === $viewerId ? 'outgoing' : 'incoming',
            'user' => $other ? new PublicProfileResource($other) : null,
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
            'responded_at' => $this->responded_at?->toIso8601ZuluString(),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Resources\Chat;

use App\Http\Resources\User\UserSummaryResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Plain-text message for an authorised member. Deleted → tombstone. @mixin \App\Models\Chat\Message */
final class MessageResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $own = (int) $this->sender_user_id === (int) $request->user()?->getKey();
        $deleted = $this->deleted_at !== null;

        return [
            'id' => $this->id,
            'conversation_id' => $this->conversation_id,
            'sender' => $this->relationLoaded('sender') && $this->sender ? new UserSummaryResource($this->sender) : ['id' => $this->sender_user_id],
            'is_own' => $own,
            'body' => $deleted ? null : $this->getAttribute('body'),
            'deleted' => $deleted,
            'client_message_id' => $own ? $this->client_message_id : null,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}

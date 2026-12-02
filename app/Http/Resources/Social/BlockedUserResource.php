<?php

declare(strict_types=1);

namespace App\Http\Resources\Social;

use App\Models\Social\Block;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Block */
final class BlockedUserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'user_id' => $this->blocked_user_id,
            'username' => $this->blocked?->username,
            'display_name' => $this->blocked ? trim($this->blocked->first_name.' '.mb_substr((string) $this->blocked->last_name, 0, 1).'.') : null,
            'blocked_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}

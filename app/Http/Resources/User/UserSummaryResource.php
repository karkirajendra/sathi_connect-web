<?php

declare(strict_types=1);

namespace App\Http\Resources\User;

use App\Services\User\ProfileService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Minimal person projection for hosts, members and requesters. @mixin \App\Models\User\User */
final class UserSummaryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'username' => $this->username,
            'display_name' => trim($this->first_name.' '.mb_substr((string) $this->last_name, 0, 1).'.'),
            'avatar_url' => ProfileService::avatarUrl($this->image),
            'experience_level' => $this->whenLoaded('profile', fn () => $this->profile?->experience_level?->value),
        ];
    }
}

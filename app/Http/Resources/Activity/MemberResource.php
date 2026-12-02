<?php

declare(strict_types=1);

namespace App\Http\Resources\Activity;

use App\Http\Resources\User\UserSummaryResource;
use App\Models\Activity\ActivityMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ActivityMember */
final class MemberResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'user' => new UserSummaryResource($this->user),
            'role' => $this->role->value,
            'status' => $this->status->value,
            'joined_at' => $this->joined_at->toIso8601ZuluString(),
            'left_at' => $this->left_at?->toIso8601ZuluString(),
        ];
    }
}

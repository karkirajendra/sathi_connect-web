<?php

declare(strict_types=1);

namespace App\Http\Resources\Safety;

use App\Http\Resources\User\UserSummaryResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Participant feedback — explicitly not a safety or trust rating. @mixin \App\Models\Safety\Review */
final class ReviewResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rating' => $this->rating,
            'comment' => $this->comment,
            'reviewer' => new UserSummaryResource($this->whenLoaded('reviewer')),
            'activity' => $this->whenLoaded('activity', fn () => ['id' => $this->activity->id, 'title' => $this->activity->title,
                'kind' => $this->activity->relationLoaded('category') ? $this->activity->category->kind->value : null]),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}

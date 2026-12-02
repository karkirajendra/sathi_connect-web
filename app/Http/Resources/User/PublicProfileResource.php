<?php

declare(strict_types=1);

namespace App\Http\Resources\User;

use App\Models\User\User;
use App\Services\User\ProfileService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What OTHER users may see (blueprint §1.2, §15): no email, mobile, full
 * surname, budget, availability, timezone or exact location. The area is
 * shown only when the person enabled `show_area`.
 *
 * @mixin User
 */
final class PublicProfileResource extends JsonResource
{
    /** Viewer-relative connection state, set per instance by the controller (never static). */
    public ?array $connection = null;

    /**
     * @param  iterable<User>  $people
     * @param  array<int, array{id: int, status: string, direction: string}>  $states
     */
    public static function collectionWithConnections(iterable $people, array $states): AnonymousResourceCollection
    {
        $collection = self::collection($people);
        $collection->collection->each(fn (self $r) => $r->connection = $states[$r->resource->id] ?? null);

        return $collection;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $profile = $this->profile;
        $showArea = (bool) $profile?->show_area && $profile?->location !== null;

        return [
            'id' => $this->id,
            'username' => $this->username,
            'display_name' => trim($this->first_name.' '.mb_substr((string) $this->last_name, 0, 1).'.'),
            'avatar_url' => ProfileService::avatarUrl($this->image),
            'bio' => $profile?->bio,
            'area' => $showArea ? ['name' => $profile->location->name, 'district' => $profile->location->district] : null,
            'experience_level' => $profile?->experience_level?->value,
            'interests' => $this->whenLoaded('interests', fn () => $this->interests->map(fn ($i) => ['id' => $i->id, 'name' => $i->name])->values()),
            'categories' => $this->whenLoaded('preferredCategories', fn () => $this->preferredCategories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values()),
            'member_since' => $this->created_at?->format('Y-m'),
            'connection' => $this->connection,
        ];
    }
}

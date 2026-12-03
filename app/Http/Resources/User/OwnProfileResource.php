<?php

declare(strict_types=1);

namespace App\Http\Resources\User;

use App\Http\Resources\Catalog\CategoryResource;
use App\Http\Resources\Catalog\InterestResource;
use App\Http\Resources\Catalog\LocationResource;
use App\Services\User\ProfileService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** The signed-in user's OWN full profile and private settings. @mixin \App\Models\User\User */
final class OwnProfileResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $profile = $this->profile;

        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'middle_name' => $this->middle_name,
            'last_name' => $this->last_name,
            'username' => $this->username,
            'email' => $this->email,
            'email_verified' => $this->hasVerifiedEmail(),
            'mobile' => $this->mobile,
            'identity_verified' => $this->identity_verified_at !== null,
            'avatar_url' => ProfileService::avatarUrl($this->image),
            'bio' => $profile?->bio,
            'location' => $profile?->location ? new LocationResource($profile->location) : null,
            'timezone' => $profile?->timezone,
            'adult_confirmed' => $profile?->adult_confirmed_at !== null,
            'experience_level' => $profile?->experience_level?->value,
            'preferred_radius_km' => $profile ? (float) $profile->preferred_radius_km : null,
            'budget_max_minor' => $profile?->budget_max_minor,
            'currency' => $profile?->currency,
            'privacy' => [
                'discovery_enabled' => (bool) $profile?->discovery_enabled,
                'show_area' => (bool) $profile?->show_area,
            ],
            'interests' => InterestResource::collection($this->whenLoaded('interests')),
            'categories' => CategoryResource::collection($this->whenLoaded('preferredCategories')),
        ];
    }
}

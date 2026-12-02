<?php

declare(strict_types=1);

namespace App\DTOs\Matching;

use App\Enums\Activity\ExperienceLevel;
use App\Models\User\User;

/** The viewer's own matching inputs, loaded once per request. */
final readonly class ViewerContext
{
    /**
     * @param  array<int, string>  $interests  id → name
     * @param  list<int>  $categoryIds
     * @param  list<array{0: int, 1: int}>  $availability  merged UTC intervals
     */
    public function __construct(
        public User $user,
        public array $interests,
        public array $categoryIds,
        public ?float $latitude,
        public ?float $longitude,
        public float $radiusKm,
        public ?int $budgetMaxMinor,
        public ?ExperienceLevel $experience,
        public array $availability,
    ) {}

    public function hasLocation(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }
}

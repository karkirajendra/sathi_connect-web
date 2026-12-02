<?php

declare(strict_types=1);

namespace Database\Factories\User;

use App\Enums\Activity\ExperienceLevel;
use App\Models\User\Profile;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Profile>
 */
class ProfileFactory extends Factory
{
    protected $model = Profile::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'bio' => fake()->optional(0.7)->randomElement([
                'Weekend hiker who loves sunrise viewpoints.',
                'Cycling around the valley before office hours.',
                'Looking for a morning walk group near my area.',
                'New to Kathmandu and keen to meet people through activities.',
                'Amateur photographer; happy to join short trips.',
            ]),
            'location_id' => null,
            'timezone' => 'Asia/Kathmandu',
            'adult_confirmed_at' => now(),
            'experience_level' => fake()->optional(0.8)->randomElement(ExperienceLevel::cases()),
            'discovery_enabled' => false,
            'show_area' => false,
            'preferred_radius_km' => fake()->randomElement([2, 3, 5, 8, 10]),
            'budget_max_minor' => fake()->optional(0.6)->randomElement([0, 50_000, 150_000, 300_000, 500_000]),
            'currency' => 'NPR',
        ];
    }

    public function discoverable(): static
    {
        return $this->state(['discovery_enabled' => true, 'show_area' => true]);
    }

    public function notAdultConfirmed(): static
    {
        return $this->state(['adult_confirmed_at' => null]);
    }
}

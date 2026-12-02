<?php

declare(strict_types=1);

namespace Database\Factories\User;

use App\Models\User\Availability;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Availability>
 */
class AvailabilityFactory extends Factory
{
    protected $model = Availability::class;

    public function definition(): array
    {
        $start = now()->addDays(fake()->numberBetween(1, 14))->startOfHour();

        return [
            'user_id' => User::factory(),
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHours(fake()->numberBetween(1, 4)),
        ];
    }
}

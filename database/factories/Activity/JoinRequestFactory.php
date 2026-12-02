<?php

declare(strict_types=1);

namespace Database\Factories\Activity;

use App\Enums\Activity\JoinRequestStatus;
use App\Models\Activity\Activity;
use App\Models\Activity\JoinRequest;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JoinRequest>
 */
class JoinRequestFactory extends Factory
{
    protected $model = JoinRequest::class;

    public function definition(): array
    {
        return [
            'activity_id' => Activity::factory()->published(),
            'requester_user_id' => User::factory(),
            'status' => JoinRequestStatus::Pending,
            'message' => fake()->optional()->randomElement(['Count me in!', 'Is a beginner welcome?', 'I can bring snacks.']),
        ];
    }
}

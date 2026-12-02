<?php

declare(strict_types=1);

namespace Database\Factories\Activity;

use App\Enums\Activity\MemberRole;
use App\Enums\Activity\MemberStatus;
use App\Models\Activity\Activity;
use App\Models\Activity\ActivityMember;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Participant membership (host memberships come from ActivityFactory).
 *
 * @extends Factory<ActivityMember>
 */
class ActivityMemberFactory extends Factory
{
    protected $model = ActivityMember::class;

    public function definition(): array
    {
        return [
            'activity_id' => Activity::factory(),
            'user_id' => User::factory(),
            'role' => MemberRole::Participant,
            'status' => MemberStatus::Active,
            'joined_at' => now(),
        ];
    }
}

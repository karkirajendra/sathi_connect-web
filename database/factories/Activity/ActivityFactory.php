<?php

declare(strict_types=1);

namespace Database\Factories\Activity;

use App\Enums\Activity\ActivityStatus;
use App\Enums\Activity\MemberRole;
use App\Enums\Activity\MemberStatus;
use App\Enums\Catalog\CategoryKind;
use App\Models\Activity\Activity;
use App\Models\Activity\ActivityMember;
use App\Models\Catalog\ActivityCategory;
use App\Models\Catalog\Location;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Creates the activity together with its single host membership, mirroring
 * ActivityService. Default: a draft local activity three days ahead.
 *
 * @extends Factory<Activity>
 */
class ActivityFactory extends Factory
{
    protected $model = Activity::class;

    public function definition(): array
    {
        $start = now()->addDays(3)->setTime(6, 0);

        return [
            'host_user_id' => User::factory(),
            'activity_category_id' => ActivityCategory::factory(),
            'title' => fake()->randomElement(['Morning walk', 'Evening cycling loop', 'Weekend coffee meetup', 'Futsal friendly']),
            'description' => 'Fictional demo activity. Meet at the public meeting point.',
            'meeting_location_id' => Location::factory(),
            'destination_location_id' => null,
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHours(2),
            'capacity' => 6,
            'estimated_cost_minor' => null,
            'currency' => 'NPR',
            'experience_required' => null,
            'status' => ActivityStatus::Draft,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Activity $activity): void {
            if (ActivityMember::query()->where('activity_id', $activity->id)->where('role', MemberRole::Host->value)->exists()) {
                return;
            }

            ActivityMember::query()->forceCreate([
                'activity_id' => $activity->id,
                'user_id' => $activity->host_user_id,
                'role' => MemberRole::Host,
                'status' => MemberStatus::Active,
                'joined_at' => $activity->created_at,
            ]);
        });
    }

    public function ofKind(CategoryKind $kind): static
    {
        return $this->state(['activity_category_id' => ActivityCategory::factory()->kind($kind)]);
    }

    public function published(): static
    {
        return $this->state(['status' => ActivityStatus::Published, 'published_at' => now()]);
    }

    public function cancelled(): static
    {
        return $this->state(['status' => ActivityStatus::Cancelled, 'cancelled_at' => now()]);
    }

    /** Completed activities must have ended; shifts times into the past. */
    public function completed(): static
    {
        return $this->state(function (): array {
            $start = now()->subDays(5)->setTime(7, 0);

            return [
                'starts_at' => $start,
                'ends_at' => $start->copy()->addHours(3),
                'status' => ActivityStatus::Completed,
                'published_at' => $start->copy()->subDays(3),
                'completed_at' => $start->copy()->addHours(4),
            ];
        });
    }
}

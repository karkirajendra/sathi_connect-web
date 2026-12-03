<?php

declare(strict_types=1);

namespace App\Services\Activity;

use App\DTOs\Activity\ActivityData;
use App\Enums\Activity\ActivityStatus;
use App\Enums\Activity\MemberRole;
use App\Enums\Activity\MemberStatus;
use App\Exceptions\ApiException;
use App\Models\Activity\Activity;
use App\Models\Activity\ActivityMember;
use App\Models\User\User;
use App\Notifications\Activity\ActivityNotification;
use Illuminate\Support\Facades\DB;

/**
 * "Repeat this plan": the host publishes copies of a plan every 1, 2 or 4
 * weeks (up to 8). Each copy goes through the normal create + publish rules.
 * People who were in the original are told once about the new dates — they
 * still request to join each one; nobody is added automatically.
 */
final class PlanRepeatService
{
    public const array INTERVALS = [1, 2, 4];

    public const int MAX_COPIES = 8;

    public function __construct(private readonly ActivityService $activities) {}

    /** @return list<int> ids of the new plans */
    public function repeat(User $host, Activity $activity, int $intervalWeeks, int $count): array
    {
        if (! $activity->isHostedBy($host)) {
            throw new ApiException('Resource not found.', 'NOT_FOUND', 404);
        }
        $activity->loadMissing(['category', 'interests']);
        if ($activity->category?->isRide()) {
            throw ApiException::conflict('Use a repeating ride for rides.', 'USE_RIDE_SERIES');
        }
        if (! in_array($activity->status, [ActivityStatus::Published, ActivityStatus::Completed], true)) {
            throw ApiException::conflict('Only published or completed plans can be repeated.', 'ACTIVITY_NOT_PUBLISHED');
        }
        if (! in_array($intervalWeeks, self::INTERVALS, true) || $count < 1 || $count > self::MAX_COPIES) {
            throw ApiException::invalid('count', 'Choose every 1, 2 or 4 weeks, up to '.self::MAX_COPIES.' times.');
        }

        $duration = $activity->starts_at->diffInMinutes($activity->ends_at);
        $created = [];
        $step = 0;
        DB::transaction(function () use ($host, $activity, $intervalWeeks, $count, $duration, &$created, &$step): void {
            while (count($created) < $count && $step < $count + 52) {
                $step++;
                $starts = $activity->starts_at->copy()->addWeeks($intervalWeeks * $step);
                if ($starts->lte(now()->addHour())) {
                    continue; // a completed plan's next dates may already be in the past
                }
                $copy = $this->activities->create($host, new ActivityData([
                    'activity_category_id' => $activity->activity_category_id,
                    'title' => $activity->title,
                    'description' => $activity->description,
                    'meeting_location_id' => $activity->meeting_location_id,
                    'destination_location_id' => $activity->destination_location_id,
                    'capacity' => $activity->capacity,
                    'estimated_cost_minor' => $activity->estimated_cost_minor,
                    'experience_required' => $activity->experience_required,
                    'starts_at' => $starts->toImmutable()->utc(),
                    'ends_at' => $starts->copy()->addMinutes($duration)->toImmutable()->utc(),
                ], $activity->interests->pluck('id')->map(fn ($id) => (int) $id)->all()));
                $copy->forceFill(['repeat_of_activity_id' => $activity->id])->save();
                $this->activities->publish($host, $copy);
                $created[] = (int) $copy->id;
            }
        });

        if ($created !== []) {
            $first = Activity::query()->findOrFail($created[0]);
            User::query()->where('is_active', true)->whereKeyNot($host->id)
                ->whereIn('id', ActivityMember::query()->where('activity_id', $activity->id)->where('role', MemberRole::Participant->value)
                    ->where('status', MemberStatus::Active->value)->select('user_id'))
                ->get()->each(fn (User $u) => $u->notify(ActivityNotification::make('repeat_published', $first)));
        }

        return $created;
    }
}

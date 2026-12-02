<?php

declare(strict_types=1);

namespace App\Services\Activity;

use App\Exceptions\ApiException;
use App\Models\Activity\Activity;
use App\Models\Ride\Ride;
use App\Services\Social\UserLocks;
use Symfony\Component\HttpFoundation\Response;

/**
 * Global lock order for activity work (blueprint §16.2), always:
 *   1. participating user rows, ascending ID
 *   2. the activity row
 *   3. the ride row (ride categories)
 *   then request / reservation / member rows, then the conversation.
 * Every capacity-affecting operation takes the SAME activity lock, so seat
 * and membership counts are computed and changed serially.
 */
final class ActivityLocks
{
    public function __construct(private readonly UserLocks $users) {}

    /**
     * @param  list<int>  $userIds
     * @return array{0: Activity, 1: Ride|null}
     */
    public function lock(int $activityId, array $userIds = []): array
    {
        if ($userIds !== []) {
            $this->users->lockMany($userIds);
        }

        $activity = Activity::query()->with('category')->lockForUpdate()->find($activityId);
        if ($activity === null) {
            throw new ApiException('Resource not found.', 'NOT_FOUND', Response::HTTP_NOT_FOUND);
        }

        $ride = $activity->category->isRide()
            ? Ride::query()->where('activity_id', $activity->id)->lockForUpdate()->first()
            : null;

        return [$activity, $ride];
    }
}

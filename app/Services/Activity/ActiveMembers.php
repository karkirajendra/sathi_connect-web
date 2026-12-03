<?php

declare(strict_types=1);

namespace App\Services\Activity;

use App\Enums\Activity\MemberStatus;
use App\Exceptions\ApiException;
use App\Models\Activity\Activity;
use App\Models\Activity\ActivityMember;
use App\Models\User\User;
use App\Notifications\Activity\ActivityNotification;

/** "Is this person in the plan right now?" plus notifying everyone else in it. */
final class ActiveMembers
{
    public function isActive(User $user, Activity $activity): bool
    {
        return ActivityMember::query()->where('activity_id', $activity->id)->where('user_id', $user->id)
            ->where('status', MemberStatus::Active->value)->exists();
    }

    /** 404 (not 403) for outsiders, so plan contents never leak. */
    public function assert(User $user, Activity $activity): void
    {
        if (! $this->isActive($user, $activity)) {
            throw new ApiException('Resource not found.', 'NOT_FOUND', 404);
        }
    }

    public function notifyOthers(User $actor, Activity $activity, string $event, ?string $detail = null): void
    {
        User::query()->whereKeyNot($actor->id)->where('is_active', true)
            ->whereIn('id', ActivityMember::query()->where('activity_id', $activity->id)->where('status', MemberStatus::Active->value)->select('user_id'))
            ->get()->each(fn (User $u) => $u->notify(ActivityNotification::make($event, $activity, $detail)));
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Activity;

use App\Enums\Activity\ActivityStatus;
use App\Enums\Activity\JoinRequestStatus;
use App\Enums\Activity\MemberStatus;
use App\Exceptions\ApiException;
use App\Models\Activity\Activity;
use App\Models\Activity\ActivityMember;
use App\Models\Activity\JoinRequest;
use App\Models\Activity\WaitlistEntry;
use App\Models\Ride\Ride;
use App\Models\User\User;
use App\Notifications\Activity\ActivityNotification;
use App\Services\Social\BlockGuard;
use App\Support\Database\Tx;

/**
 * Waitlist for full plans and rides. When a spot opens, the next people in
 * line (first come, first served; as many as there are free spots) get a
 * notice to request it. A place in line never reserves a seat — the host
 * still decides, so the normal request rules (identity, blocks, experience,
 * route) apply unchanged.
 */
final class WaitlistService
{
    public const int MAX_LENGTH = 50;

    public function __construct(
        private readonly ActivityLocks $locks,
        private readonly ActivityRules $rules,
        private readonly BlockGuard $blocks,
    ) {}

    /** @return int position in line (1-based) */
    public function join(User $user, Activity $activity): int
    {
        return Tx::run(function () use ($user, $activity): int {
            [$activity, $ride] = $this->locks->lock((int) $activity->id, [(int) $user->id]);
            $this->rules->assertStatus($activity, ActivityStatus::Published);
            $this->rules->assertNotStarted($activity);
            if ($activity->isHostedBy($user) || $this->blocks->blockedEitherWay((int) $user->id, (int) $activity->host_user_id)) {
                throw $this->rules->notFound();
            }
            $member = ActivityMember::query()->where('activity_id', $activity->id)->where('user_id', $user->id)->first();
            if ($member?->status === MemberStatus::Active) {
                throw ApiException::conflict('You are already a member.', 'ALREADY_MEMBER');
            }
            if ($member?->status === MemberStatus::Removed) {
                throw ApiException::forbidden('The host removed you from this activity.', 'REMOVED_BY_HOST');
            }
            if (JoinRequest::query()->where('activity_id', $activity->id)->where('requester_user_id', $user->id)
                ->where('status', JoinRequestStatus::Pending->value)->exists()) {
                throw ApiException::conflict('You already have a pending request.', 'REQUEST_PENDING');
            }
            if ($this->rules->availableSpots($activity, $ride) > 0) {
                throw ApiException::conflict('There are spots available — send a request instead.', 'NOT_FULL');
            }

            $entry = WaitlistEntry::query()->where('activity_id', $activity->id)->where('user_id', $user->id)->first();
            if ($entry === null) {
                if (WaitlistEntry::query()->where('activity_id', $activity->id)->count() >= self::MAX_LENGTH) {
                    throw ApiException::conflict('The waitlist is full.', 'WAITLIST_FULL');
                }
                $entry = WaitlistEntry::query()->create(['activity_id' => $activity->id, 'user_id' => $user->id]);
            }

            return $this->positionOf($entry);
        });
    }

    public function leave(User $user, Activity $activity): void
    {
        WaitlistEntry::query()->where('activity_id', $activity->id)->where('user_id', $user->id)->delete();
    }

    /** Called when someone joins for real: their place in line is no longer needed. */
    public function forget(int $activityId, int $userId): void
    {
        WaitlistEntry::query()->where('activity_id', $activityId)->where('user_id', $userId)->delete();
    }

    /**
     * A spot opened (someone left or was removed): tell the next people in line.
     *
     * @return int members notified
     */
    public function spotOpened(Activity $activity): int
    {
        $activity->refresh();
        if ($activity->status !== ActivityStatus::Published || $activity->starts_at->lte(now())) {
            return 0;
        }
        $ride = Ride::query()->where('activity_id', $activity->id)->first();
        $free = $this->rules->availableSpots($activity, $ride);
        if ($free < 1) {
            return 0;
        }

        $next = WaitlistEntry::query()->where('activity_id', $activity->id)->whereNull('notified_at')
            ->orderBy('id')->limit($free)->with('user')->get();
        foreach ($next as $entry) {
            $entry->forceFill(['notified_at' => now()])->save();
            $entry->user?->notify(ActivityNotification::make('waitlist_spot_open', $activity));
        }

        return $next->count();
    }

    /**
     * Viewer's position per activity (null when not waiting).
     *
     * @param  list<int>  $activityIds
     * @return array<int, array{position: int, notified: bool}>
     */
    public function positions(User $user, array $activityIds): array
    {
        $entries = WaitlistEntry::query()->where('user_id', $user->id)->whereIn('activity_id', $activityIds)->get();
        $out = [];
        foreach ($entries as $entry) {
            $out[(int) $entry->activity_id] = ['position' => $this->positionOf($entry), 'notified' => $entry->notified_at !== null];
        }

        return $out;
    }

    private function positionOf(WaitlistEntry $entry): int
    {
        return WaitlistEntry::query()->where('activity_id', $entry->activity_id)->where('id', '<=', $entry->id)->count();
    }
}

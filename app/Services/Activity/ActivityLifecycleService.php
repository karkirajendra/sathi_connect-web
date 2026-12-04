<?php

declare(strict_types=1);

namespace App\Services\Activity;

use App\Enums\Activity\ActivityStatus;
use App\Enums\Activity\JoinRequestStatus;
use App\Enums\Activity\MemberRole;
use App\Enums\Activity\MemberStatus;
use App\Enums\Ride\ReservationStatus;
use App\Enums\Safety\ModerationActionType;
use App\Exceptions\ApiException;
use App\Models\Activity\Activity;
use App\Models\Activity\ActivityMember;
use App\Models\Activity\JoinRequest;
use App\Models\AdminUser\AdminUser;
use App\Models\Ride\RideReservation;
use App\Models\Safety\Report;
use App\Models\User\User;
use App\Notifications\Activity\ActivityNotification;
use App\Services\Admin\ModerationRecorder;
use App\Services\Audit\AuditLogger;
use App\Services\Chat\GroupConversationService;
use App\Support\Database\Tx;
use Illuminate\Support\Facades\DB;

/**
 * Cancel / complete / withdraw (blueprint §6, §16.2). No hard deletion:
 * cancellation keeps history, cancels pending requests and all seats, and
 * closes the group chat. Completion freezes the roster after the end time.
 * Admin cancellation (Phase 7) reuses cancel() with an admin audit actor.
 */
final class ActivityLifecycleService
{
    /** Hours after the end time before an uncompleted plan is completed automatically. */
    public const int AUTO_COMPLETE_AFTER_HOURS = 24;

    public function __construct(
        private readonly ActivityLocks $locks,
        private readonly ActivityRules $rules,
        private readonly GroupConversationService $groups,
        private readonly MembershipService $memberships,
        private readonly AuditLogger $audit,
    ) {}

    public function cancel(User $host, Activity $activity, string $reason): Activity
    {
        $cancelled = Tx::run(function () use ($host, $activity, $reason): Activity {
            [$activity] = $this->locks->lock((int) $activity->id);
            $this->rules->assertHost($host, $activity);

            return $this->applyCancellation($activity, $reason, $host);
        });

        $this->notifyParticipants($cancelled, 'cancelled', $reason);

        return $cancelled;
    }

    /**
     * Admin cancellation (blueprint §22.2): the same transition as a host
     * cancellation, attributed to the admin, with a moderation record. The
     * host is notified too.
     */
    public function cancelByAdmin(AdminUser $admin, Activity $activity, string $reason, ?Report $report): Activity
    {
        $cancelled = Tx::run(function () use ($admin, $activity, $reason, $report): Activity {
            [$activity] = $this->locks->lock((int) $activity->id);
            $previous = $activity->status->value;
            $this->applyCancellation($activity, $reason, null);
            app(ModerationRecorder::class)->record(
                $admin, ModerationActionType::ActivityCancelled, $activity, $reason, $previous, 'cancelled', $report,
            );

            return $activity;
        });

        $this->notifyParticipants($cancelled, 'cancelled_by_moderator', null);
        User::query()->find($cancelled->host_user_id)?->notify(ActivityNotification::make('cancelled_by_moderator', $cancelled));

        return $cancelled;
    }

    public function complete(User $host, Activity $activity): Activity
    {
        return Tx::run(function () use ($host, $activity): Activity {
            [$activity] = $this->locks->lock((int) $activity->id);
            $this->rules->assertHost($host, $activity);
            $this->rules->assertStatus($activity, ActivityStatus::Published);

            if ($activity->ends_at->gt(now())) {
                throw ApiException::conflict('An activity can be completed only after it ends.', 'ACTIVITY_NOT_ENDED');
            }

            $this->applyCompletion($activity);
            $this->audit->record('activity.completed', $host, $activity);

            return $activity;
        });
    }

    /**
     * Owner-approved deviation D8: a published plan the host has not marked
     * completed is completed automatically AUTO_COMPLETE_AFTER_HOURS after it
     * ends, so members can still leave reviews. Same transition as the host
     * action, audited without an actor. Returns false if it no longer applies
     * (the host completed or cancelled it meanwhile).
     */
    public function autoComplete(Activity $activity): bool
    {
        $done = Tx::run(function () use ($activity): ?Activity {
            [$activity] = $this->locks->lock((int) $activity->id);
            if ($activity->status !== ActivityStatus::Published || $activity->ends_at->gt(now()->subHours(self::AUTO_COMPLETE_AFTER_HOURS))) {
                return null;
            }

            $this->applyCompletion($activity);
            $this->audit->record('activity.auto_completed', null, $activity, ['after_hours' => self::AUTO_COMPLETE_AFTER_HOURS]);

            return $activity;
        });

        if ($done === null) {
            return false;
        }

        $this->notifyParticipants($done, 'auto_completed', null);
        User::query()->find($done->host_user_id)?->notify(ActivityNotification::make('auto_completed', $done));

        return true;
    }

    private function applyCompletion(Activity $activity): void
    {
        $activity->forceFill(['status' => ActivityStatus::Completed, 'completed_at' => now()])->save();
        $this->closePendingRequests($activity);
    }

    /**
     * Account closure/suspension: cancel future hosted activities and leave
     * future memberships; pending requests are withdrawn. History is kept.
     * Caller already holds the user's lock (users come first in lock order).
     */
    public function withdrawUser(User $user, string $reason): void
    {
        Activity::query()->where('host_user_id', $user->id)
            ->whereIn('status', [ActivityStatus::Draft->value, ActivityStatus::Published->value])
            ->where('ends_at', '>', now())->pluck('id')
            ->each(function (int $id) use ($reason): void {
                [$activity] = $this->locks->lock($id);
                $this->applyCancellation($activity, $reason, null);
                DB::afterCommit(fn () => $this->notifyParticipants($activity, 'cancelled', $reason));
            });

        ActivityMember::query()->where('user_id', $user->id)->where('role', MemberRole::Participant->value)
            ->where('status', MemberStatus::Active->value)
            ->whereHas('activity', fn ($q) => $q->where('status', ActivityStatus::Published->value)->where('starts_at', '>', now()))
            ->pluck('activity_id')
            ->each(fn (int $activityId) => $this->memberships->leave($user, Activity::query()->findOrFail($activityId), notify: false));

        $pending = JoinRequest::query()->where('requester_user_id', $user->id)->where('status', JoinRequestStatus::Pending->value);
        RideReservation::query()->whereIn('join_request_id', (clone $pending)->select('id'))
            ->where('status', ReservationStatus::Pending->value)->update(['status' => ReservationStatus::Cancelled->value, 'cancelled_at' => now()]);
        $pending->update(['status' => JoinRequestStatus::Cancelled->value, 'decided_at' => now()]);
    }

    private function applyCancellation(Activity $activity, string $reason, ?User $actor): Activity
    {
        $this->rules->assertStatus($activity, ActivityStatus::Draft, ActivityStatus::Published);

        $activity->forceFill(['status' => ActivityStatus::Cancelled, 'cancelled_at' => now()])->save();
        $this->closePendingRequests($activity);
        RideReservation::query()->whereHas('ride', fn ($q) => $q->where('activity_id', $activity->id))
            ->where('status', ReservationStatus::Confirmed->value)
            ->update(['status' => ReservationStatus::Cancelled->value, 'cancelled_at' => now()]);
        $this->groups->close($activity);
        $this->audit->record('activity.cancelled', $actor, $activity, ['reason' => $reason]);

        return $activity;
    }

    private function closePendingRequests(Activity $activity): void
    {
        $pending = JoinRequest::query()->where('activity_id', $activity->id)->where('status', JoinRequestStatus::Pending->value);
        RideReservation::query()->whereIn('join_request_id', (clone $pending)->select('id'))
            ->update(['status' => ReservationStatus::Cancelled->value, 'cancelled_at' => now()]);
        $pending->update(['status' => JoinRequestStatus::Cancelled->value, 'decided_at' => now()]);
    }

    private function notifyParticipants(Activity $activity, string $event, ?string $reason): void
    {
        User::query()->whereIn('id', ActivityMember::query()->where('activity_id', $activity->id)
            ->where('role', MemberRole::Participant->value)->where('status', MemberStatus::Active->value)->select('user_id'))
            ->get()->each(fn (User $u) => $u->notify(ActivityNotification::make($event, $activity, $reason)));
    }
}

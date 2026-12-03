<?php

declare(strict_types=1);

namespace App\Services\Activity;

use App\DTOs\Ride\SeatRequestData;
use App\Enums\Activity\ActivityStatus;
use App\Enums\Activity\ExperienceLevel;
use App\Enums\Activity\JoinRequestStatus;
use App\Enums\Activity\MemberRole;
use App\Enums\Activity\MemberStatus;
use App\Enums\Ride\ReservationStatus;
use App\Exceptions\ApiException;
use App\Models\Activity\Activity;
use App\Models\Activity\ActivityMember;
use App\Models\Activity\JoinRequest;
use App\Models\Ride\Ride;
use App\Models\Ride\RideReservation;
use App\Models\Ride\RideStop;
use App\Models\Social\Block;
use App\Models\User\User;
use App\Notifications\Activity\ActivityNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Chat\GroupConversationService;
use App\Services\Matching\RouteMatcher;
use App\Services\Social\BlockGuard;
use App\Services\Social\UserEligibility;
use App\Support\Database\Tx;
use Carbon\CarbonImmutable;

/**
 * Join requests, acceptance, leaving and removal for activities AND rides
 * (blueprint §16.2). Every decision runs in one transaction under the global
 * lock order and re-checks all state under lock: a ride request can never use
 * the generic acceptance path without its seat reservation.
 */
final class MembershipService
{
    private const int MAX_PICKUP_WINDOW_HOURS = 6;

    public function __construct(
        private readonly ActivityLocks $locks,
        private readonly ActivityRules $rules,
        private readonly BlockGuard $blocks,
        private readonly GroupConversationService $groups,
        private readonly RouteMatcher $routes,
        private readonly AuditLogger $audit,
        private readonly WaitlistService $waitlist,
    ) {}

    // ------------------------------------------------------------- requests

    public function requestToJoin(User $user, Activity $activity, ?string $message): JoinRequest
    {
        $request = Tx::run(function () use ($user, $activity, $message): JoinRequest {
            [$activity, $ride] = $this->locks->lock((int) $activity->id, [(int) $user->id, (int) $activity->host_user_id]);
            if ($ride !== null || $activity->category->isRide()) {
                throw ApiException::invalid('activity', 'Request a seat through the ride instead.', 'USE_RIDE_ENDPOINT');
            }
            $this->assertCanRequest($user, $activity, null);

            return $this->upsertPendingRequest($user, $activity, $message);
        });

        $this->notifyHost('join_requested', $activity);

        return $request;
    }

    public function requestSeat(User $user, Ride $ride, SeatRequestData $data): RideReservation
    {
        $reservation = Tx::run(function () use ($user, $ride, $data): RideReservation {
            [$activity, $ride] = $this->locks->lock((int) $ride->activity_id, [(int) $user->id]);
            $this->assertCanRequest($user, $activity, $ride);

            if ($data->pickupFrom->diffInHours($data->pickupTo) > self::MAX_PICKUP_WINDOW_HOURS) {
                throw ApiException::invalid('requested_pickup_to', 'The pickup window can be at most 6 hours.');
            }
            [$pickup, $dropoff] = $this->assertRoute($ride, $data->pickupStopId, $data->dropoffStopId, $data->pickupFrom, $data->pickupTo);

            $request = $this->upsertPendingRequest($user, $activity, $data->message);

            $reservation = RideReservation::query()->where('join_request_id', $request->id)->lockForUpdate()->first() ?? new RideReservation;
            $reservation->forceFill([
                'ride_id' => $ride->id,
                'join_request_id' => $request->id,
                'passenger_user_id' => $user->id,
                'pickup_ride_stop_id' => $pickup->id,
                'dropoff_ride_stop_id' => $dropoff->id,
                'requested_pickup_from' => $data->pickupFrom,
                'requested_pickup_to' => $data->pickupTo,
                'status' => ReservationStatus::Pending,
                'confirmed_at' => null,
                'cancelled_at' => null,
            ])->save();

            return $reservation;
        });

        $activity = $ride->activity()->firstOrFail();

        // Instant booking: the driver pre-approved anyone eligible. Run the same
        // accept path (seat count, route, blocks, experience — all under locks);
        // if any rule fails the request simply stays pending for the driver.
        if ((bool) $ride->fresh()?->instant_booking) {
            $host = User::query()->find($activity->host_user_id);
            $request = JoinRequest::query()->find($reservation->join_request_id);
            if ($host !== null && $request !== null) {
                try {
                    $this->accept($host, $activity, $request, automatic: true);
                    $this->notifyHost('seat_booked', $activity);

                    return $reservation->refresh();
                } catch (ApiException) {
                    // fall through to the normal request
                }
            }
        }

        $this->notifyHost('seat_requested', $activity);

        return $reservation;
    }

    // ---------------------------------------------------------- decisions

    public function accept(User $host, Activity $activity, JoinRequest $request, bool $automatic = false): JoinRequest
    {
        $accepted = Tx::run(function () use ($host, $activity, $request, $automatic): JoinRequest {
            [$activity, $ride] = $this->locks->lock((int) $activity->id, [(int) $host->id, (int) $request->requester_user_id]);
            $this->rules->assertHost($host, $activity);
            $this->rules->assertStatus($activity, ActivityStatus::Published);
            $this->rules->assertNotStarted($activity);

            $request = $this->lockRequest($activity, $request);
            if ($request->status !== JoinRequestStatus::Pending) {
                throw ApiException::conflict('This request is no longer pending.', 'REQUEST_NOT_PENDING');
            }

            $requester = User::query()->find($request->requester_user_id);
            if ($requester === null || ! UserEligibility::canParticipate($requester)) {
                throw ApiException::conflict('This person can no longer join.', 'REQUESTER_INELIGIBLE');
            }
            $this->assertExperience($requester, $activity);
            $this->assertNoBlocksWithMembers($activity, (int) $requester->id);

            $reservation = null;
            if ($ride !== null) {
                $reservation = RideReservation::query()->where('join_request_id', $request->id)->lockForUpdate()->first();
                if ($reservation === null) {
                    throw ApiException::conflict('This ride request has no seat details.', 'RESERVATION_MISSING');
                }
                // Re-validate route order and pickup window against the CURRENT stops.
                $this->assertRoute($ride, (int) $reservation->pickup_ride_stop_id, (int) $reservation->dropoff_ride_stop_id,
                    $reservation->requested_pickup_from->toImmutable(), $reservation->requested_pickup_to->toImmutable());
            }

            $this->testingDelay();

            if ($this->rules->availableSpots($activity, $ride) < 1) {
                throw ApiException::conflict('This activity is full.', 'ACTIVITY_FULL');
            }

            $request->forceFill(['status' => JoinRequestStatus::Accepted, 'decided_by_user_id' => $host->id, 'decided_at' => now()])->save();
            $reservation?->forceFill(['status' => ReservationStatus::Confirmed, 'confirmed_at' => now(), 'cancelled_at' => null])->save();
            $this->activateMember($activity, (int) $requester->id);
            $this->groups->addMember($activity, (int) $requester->id);
            $this->audit->record($automatic ? 'activity.request.instant_booked' : 'activity.request.accepted', $host, $request);
            $this->waitlist->forget((int) $activity->id, (int) $requester->id);

            return $request;
        });

        User::query()->find($accepted->requester_user_id)?->notify(ActivityNotification::make('request_accepted', $activity));

        return $accepted;
    }

    public function reject(User $host, Activity $activity, JoinRequest $request): JoinRequest
    {
        $rejected = Tx::run(function () use ($host, $activity, $request): JoinRequest {
            [$activity] = $this->locks->lock((int) $activity->id, [(int) $host->id, (int) $request->requester_user_id]);
            $this->rules->assertHost($host, $activity);
            $request = $this->lockRequest($activity, $request);
            if ($request->status !== JoinRequestStatus::Pending) {
                throw ApiException::conflict('This request is no longer pending.', 'REQUEST_NOT_PENDING');
            }

            $request->forceFill(['status' => JoinRequestStatus::Rejected, 'decided_by_user_id' => $host->id, 'decided_at' => now()])->save();
            RideReservation::query()->where('join_request_id', $request->id)->update(['status' => ReservationStatus::Rejected->value]);
            $this->audit->record('activity.request.rejected', $host, $request);

            return $request;
        });

        User::query()->find($rejected->requester_user_id)?->notify(ActivityNotification::make('request_rejected', $activity));

        return $rejected;
    }

    public function cancelRequest(User $user, Activity $activity, JoinRequest $request): JoinRequest
    {
        return Tx::run(function () use ($user, $activity, $request): JoinRequest {
            [$activity] = $this->locks->lock((int) $activity->id, [(int) $user->id]);
            $request = $this->lockRequest($activity, $request);
            if ((int) $request->requester_user_id !== (int) $user->id) {
                throw $this->rules->notFound();
            }
            if ($request->status !== JoinRequestStatus::Pending) {
                throw ApiException::conflict('Only pending requests can be cancelled. Use leave instead.', 'REQUEST_NOT_PENDING');
            }

            $request->forceFill(['status' => JoinRequestStatus::Cancelled, 'decided_at' => now()])->save();
            RideReservation::query()->where('join_request_id', $request->id)->update(['status' => ReservationStatus::Cancelled->value, 'cancelled_at' => now()]);

            return $request;
        });
    }

    // ---------------------------------------------------------- departures

    public function leave(User $user, Activity $activity, bool $notify = true): void
    {
        Tx::run(function () use ($user, $activity): void {
            [$activity] = $this->locks->lock((int) $activity->id, [(int) $user->id]);
            if ($activity->isHostedBy($user)) {
                throw ApiException::conflict('Hosts cannot leave their own activity; cancel it instead.', 'HOST_CANNOT_LEAVE');
            }
            $this->rules->assertStatus($activity, ActivityStatus::Published);
            $this->rules->assertNotStarted($activity);

            $this->release($activity, (int) $user->id, MemberStatus::Left);
            $this->audit->record('activity.member.left', $user, $activity);
        });

        if ($notify) {
            $this->notifyHost('member_left', $activity);
        }
        $this->waitlist->spotOpened($activity);
    }

    public function removeMember(User $host, Activity $activity, int $userId, string $reason): void
    {
        Tx::run(function () use ($host, $activity, $userId, $reason): void {
            [$activity] = $this->locks->lock((int) $activity->id, [(int) $host->id, $userId]);
            $this->rules->assertHost($host, $activity);
            if ($userId === (int) $host->id) {
                throw ApiException::conflict('The host cannot be removed.', 'HOST_CANNOT_LEAVE');
            }
            $this->rules->assertStatus($activity, ActivityStatus::Published);
            $this->rules->assertNotStarted($activity);

            $this->release($activity, $userId, MemberStatus::Removed);
            $this->audit->record('activity.member.removed', $host, $activity, ['user_id' => $userId, 'reason' => $reason]);
        });

        User::query()->find($userId)?->notify(ActivityNotification::make('member_removed', $activity, $reason));
        $this->waitlist->spotOpened($activity);
    }

    /**
     * Ends an active participation: member → left/removed, request →
     * cancelled, confirmed seat → cancelled, chat access revoked. Each step
     * happens exactly once (caller holds the activity lock).
     */
    private function release(Activity $activity, int $userId, MemberStatus $status): void
    {
        $member = ActivityMember::query()->where('activity_id', $activity->id)->where('user_id', $userId)
            ->where('role', MemberRole::Participant->value)->lockForUpdate()->first();

        if ($member === null || $member->status !== MemberStatus::Active) {
            throw ApiException::conflict('This person is not an active participant.', 'NOT_A_MEMBER');
        }

        $member->forceFill(['status' => $status, 'left_at' => now()])->save();

        $request = JoinRequest::query()->where('activity_id', $activity->id)->where('requester_user_id', $userId)->lockForUpdate()->first();
        $request?->forceFill(['status' => JoinRequestStatus::Cancelled])->save();
        if ($request !== null) {
            RideReservation::query()->where('join_request_id', $request->id)
                ->whereIn('status', [ReservationStatus::Pending->value, ReservationStatus::Confirmed->value])
                ->update(['status' => ReservationStatus::Cancelled->value, 'cancelled_at' => now()]);
        }

        $this->groups->removeMember($activity, $userId);
    }

    // ---------------------------------------------------------------- checks

    private function assertCanRequest(User $user, Activity $activity, ?Ride $ride): void
    {
        if ($activity->status !== ActivityStatus::Published) {
            throw $activity->status === ActivityStatus::Draft ? $this->rules->notFound() : ApiException::conflict('This activity is not open for requests.', 'ACTIVITY_STATE_CONFLICT');
        }
        $this->rules->assertNotStarted($activity);

        if ($activity->isHostedBy($user)) {
            throw ApiException::conflict('You are the host of this activity.', 'IS_HOST');
        }
        if (! UserEligibility::canParticipate($user)) {
            throw ApiException::forbidden('Your account cannot join activities right now.', 'NOT_ELIGIBLE');
        }
        if ($this->blocks->blockedEitherWay((int) $user->id, (int) $activity->host_user_id)) {
            throw $this->rules->notFound();
        }

        $member = ActivityMember::query()->where('activity_id', $activity->id)->where('user_id', $user->id)->first();
        if ($member?->status === MemberStatus::Active) {
            throw ApiException::conflict('You are already a member.', 'ALREADY_MEMBER');
        }
        if ($member?->status === MemberStatus::Removed) {
            throw ApiException::forbidden('The host removed you from this activity.', 'REMOVED_BY_HOST');
        }

        $this->assertExperience($user, $activity);

        if ($this->rules->availableSpots($activity, $ride) < 1) {
            throw ApiException::conflict('This activity is full.', 'ACTIVITY_FULL');
        }
    }

    /** Unknown experience never satisfies a stated requirement (blueprint §18). */
    private function assertExperience(User $user, Activity $activity): void
    {
        if ($activity->experience_required === null) {
            return;
        }

        $raw = $user->profile()->value('experience_level');
        $level = $raw instanceof ExperienceLevel ? $raw : ExperienceLevel::tryFrom((string) $raw);

        if ($level === null || ! $level->satisfies($activity->experience_required)) {
            throw ApiException::conflict("This activity requires {$activity->experience_required->value} experience.", 'EXPERIENCE_REQUIRED');
        }
    }

    /** At acceptance time, no blocked pair may end up in the same group (blueprint §7). */
    private function assertNoBlocksWithMembers(Activity $activity, int $userId): void
    {
        $memberIds = ActivityMember::query()->where('activity_id', $activity->id)->where('status', MemberStatus::Active->value)->pluck('user_id')->all();

        $conflict = Block::query()
            ->where(fn ($q) => $q->where('blocker_user_id', $userId)->whereIn('blocked_user_id', $memberIds))
            ->orWhere(fn ($q) => $q->where('blocked_user_id', $userId)->whereIn('blocker_user_id', $memberIds))
            ->exists();

        if ($conflict) {
            throw ApiException::conflict('This person cannot join this group.', 'BLOCKED_PAIR_IN_GROUP');
        }
    }

    /** @return array{0: RideStop, 1: RideStop} */
    private function assertRoute(Ride $ride, int $pickupStopId, int $dropoffStopId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $stops = RideStop::query()->where('ride_id', $ride->id)->get()->keyBy('id');
        $pickup = $stops->get($pickupStopId);
        $dropoff = $stops->get($dropoffStopId);

        if ($pickup === null || $dropoff === null) {
            throw ApiException::invalid('pickup_ride_stop_id', 'Choose stops on this ride.', 'STOP_NOT_ON_RIDE');
        }

        $match = $this->routes->match(
            $stops->map(fn (RideStop $s) => ['id' => $s->id, 'location_id' => $s->location_id, 'position' => $s->position, 'estimated_at' => $s->estimated_at])->values()->all(),
            (int) $pickup->location_id, (int) $dropoff->location_id, $from, $to,
        );

        if (! $match['eligible']) {
            throw ApiException::invalid('pickup_ride_stop_id', match ($match['reason']) {
                'wrong_direction' => 'Pickup must come before drop-off on this route.',
                'pickup_time_outside_window' => 'The estimated pickup time is outside your pickup window.',
                default => 'These stops do not match this ride.',
            }, strtoupper($match['reason']));
        }

        return [$pickup, $dropoff];
    }

    private function upsertPendingRequest(User $user, Activity $activity, ?string $message): JoinRequest
    {
        $request = JoinRequest::query()->where('activity_id', $activity->id)->where('requester_user_id', $user->id)->lockForUpdate()->first();

        if ($request?->status === JoinRequestStatus::Pending) {
            throw ApiException::conflict('Your request is already pending.', 'REQUEST_PENDING');
        }
        if ($request?->status === JoinRequestStatus::Accepted) {
            throw ApiException::conflict('You are already a member.', 'ALREADY_MEMBER');
        }

        $request ??= new JoinRequest;
        $request->forceFill([
            'activity_id' => $activity->id, 'requester_user_id' => $user->id, 'status' => JoinRequestStatus::Pending,
            'message' => $message, 'decided_by_user_id' => null, 'decided_at' => null,
        ])->save();

        return $request;
    }

    private function lockRequest(Activity $activity, JoinRequest $request): JoinRequest
    {
        // Scoped: a request id from another activity is "not found" here.
        $locked = JoinRequest::query()->where('activity_id', $activity->id)->whereKey($request->id)->lockForUpdate()->first();

        return $locked ?? throw $this->rules->notFound();
    }

    private function activateMember(Activity $activity, int $userId): void
    {
        $member = ActivityMember::query()->where('activity_id', $activity->id)->where('user_id', $userId)->lockForUpdate()->first();

        if ($member === null) {
            ActivityMember::query()->forceCreate([
                'activity_id' => $activity->id, 'user_id' => $userId,
                'role' => MemberRole::Participant, 'status' => MemberStatus::Active, 'joined_at' => now(),
            ]);
        } else {
            $member->forceFill(['status' => MemberStatus::Active, 'joined_at' => now(), 'left_at' => null])->save();
        }
    }

    private function notifyHost(string $event, Activity $activity): void
    {
        User::query()->find($activity->host_user_id)?->notify(ActivityNotification::make($event, $activity));
    }

    /** Test-only widening of the race window for the concurrency suite. */
    private function testingDelay(): void
    {
        $ms = (int) config('sathi.testing.accept_delay_ms', 0);
        if ($ms > 0 && app()->environment('testing')) {
            usleep($ms * 1000);
        }
    }
}

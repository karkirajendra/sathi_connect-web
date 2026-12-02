<?php

declare(strict_types=1);

namespace App\Services\Activity;

use App\Enums\Activity\ActivityStatus;
use App\Enums\Activity\MemberRole;
use App\Enums\Activity\MemberStatus;
use App\Enums\Ride\ReservationStatus;
use App\Exceptions\ApiException;
use App\Models\Activity\Activity;
use App\Models\Activity\ActivityMember;
use App\Models\Ride\Ride;
use App\Models\Ride\RideReservation;
use App\Models\User\User;
use Symfony\Component\HttpFoundation\Response;

/** Shared, side-effect-free activity checks used by every activity service. */
final class ActivityRules
{
    /** Host-only operations. A non-host never learns a draft exists (404). */
    public function assertHost(User $user, Activity $activity): void
    {
        if ($activity->isHostedBy($user)) {
            return;
        }

        throw $activity->status === ActivityStatus::Draft
            ? $this->notFound()
            : ApiException::forbidden('Only the host can do this.');
    }

    public function assertStatus(Activity $activity, ActivityStatus ...$allowed): void
    {
        if (! in_array($activity->status, $allowed, true)) {
            throw ApiException::conflict("This activity is {$activity->status->value}.", 'ACTIVITY_STATE_CONFLICT');
        }
    }

    public function assertNotStarted(Activity $activity): void
    {
        if ($activity->starts_at->lte(now())) {
            throw ApiException::conflict('This activity has already started.', 'ACTIVITY_STARTED');
        }
    }

    /** True once anyone was ever accepted (even if they later left): material fields freeze. */
    public function hasHadParticipants(Activity $activity): bool
    {
        return ActivityMember::query()->where('activity_id', $activity->id)->where('role', MemberRole::Participant->value)->exists();
    }

    public function activeMemberCount(Activity $activity): int
    {
        return ActivityMember::query()->where('activity_id', $activity->id)->where('status', MemberStatus::Active->value)->count();
    }

    public function confirmedSeatCount(Ride $ride): int
    {
        return RideReservation::query()->where('ride_id', $ride->id)->where('status', ReservationStatus::Confirmed->value)->count();
    }

    /** Spots left: rides count confirmed seats; others count active members incl. host. */
    public function availableSpots(Activity $activity, ?Ride $ride): int
    {
        return $ride !== null
            ? max(0, (int) $ride->passenger_seats - $this->confirmedSeatCount($ride))
            : max(0, (int) $activity->capacity - $this->activeMemberCount($activity));
    }

    public function notFound(): ApiException
    {
        return new ApiException('Resource not found.', 'NOT_FOUND', Response::HTTP_NOT_FOUND);
    }
}

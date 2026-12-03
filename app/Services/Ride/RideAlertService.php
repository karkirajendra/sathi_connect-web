<?php

declare(strict_types=1);

namespace App\Services\Ride;

use App\Enums\Activity\ActivityStatus;
use App\Exceptions\ApiException;
use App\Models\Activity\Activity;
use App\Models\Catalog\Location;
use App\Models\Ride\Ride;
use App\Models\Ride\RideAlert;
use App\Models\Ride\RideStop;
use App\Models\User\User;
use App\Notifications\Activity\ActivityNotification;
use App\Services\Matching\NearbyLocations;
use App\Services\Matching\RouteMatcher;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Saved routes ("alert me when a ride from A to B is published").
 *
 * Matching runs once per published ride, inverted: instead of re-running every
 * alert as a search, we collect the meeting points within walking distance of
 * the ride's stops (cached catalog scan), fetch only alerts whose pickup AND
 * drop-off are among them (one indexed query), then confirm each candidate
 * with the same ordered best-pair matcher the search uses.
 */
final class RideAlertService
{
    /** Widest walk an alert may ask for; bounds the candidate query. */
    public const float MAX_RADIUS_KM = 3.0;

    public function __construct(
        private readonly NearbyLocations $nearby,
        private readonly RouteMatcher $routes,
    ) {}

    /** @return Collection<int, RideAlert> */
    public function list(User $user): Collection
    {
        return RideAlert::query()->where('user_id', $user->id)->active()
            ->with(['pickupLocation', 'dropoffLocation'])->latest('updated_at')->get();
    }

    /** Creates the alert, or renews it (fresh expiry, new radius/seats) if the route is already saved. */
    public function save(User $user, int $pickupId, int $dropoffId, float $radiusKm, int $seats): RideAlert
    {
        if ($pickupId === $dropoffId) {
            throw ApiException::invalid('dropoff_location_id', 'Pick a drop-off different from the pickup.');
        }
        if (Location::query()->whereIn('id', [$pickupId, $dropoffId])->where('is_active', true)->count() !== 2) {
            throw ApiException::invalid('pickup_location_id', 'A selected place is no longer available.');
        }

        return DB::transaction(function () use ($user, $pickupId, $dropoffId, $radiusKm, $seats): RideAlert {
            // Expired alerts don't count towards the limit and are cleared here.
            RideAlert::query()->where('user_id', $user->id)->where('expires_at', '<=', now())->delete();

            $existing = RideAlert::query()->where('user_id', $user->id)
                ->where('pickup_location_id', $pickupId)->where('dropoff_location_id', $dropoffId)->lockForUpdate()->first();
            if ($existing === null && RideAlert::query()->where('user_id', $user->id)->count() >= RideAlert::MAX_PER_USER) {
                throw ApiException::conflict('You can keep up to '.RideAlert::MAX_PER_USER.' route alerts. Remove one first.', 'ALERT_LIMIT');
            }

            $alert = $existing ?? new RideAlert(['user_id' => $user->id, 'pickup_location_id' => $pickupId, 'dropoff_location_id' => $dropoffId]);
            $alert->fill([
                'radius_km' => min(self::MAX_RADIUS_KM, max(0.2, $radiusKm)),
                'seats' => $seats,
                'expires_at' => now()->addDays(RideAlert::LIFETIME_DAYS),
            ])->save();

            return $alert->load(['pickupLocation', 'dropoffLocation']);
        });
    }

    public function delete(User $user, int $alertId): void
    {
        if (RideAlert::query()->where('user_id', $user->id)->whereKey($alertId)->delete() === 0) {
            throw new ApiException('Resource not found.', 'NOT_FOUND', 404);
        }
    }

    /**
     * Notifies members whose saved route this newly published ride serves.
     *
     * @return int members notified
     */
    public function notifyMatches(int $activityId): int
    {
        $activity = Activity::query()->find($activityId);
        $ride = Ride::query()->where('activity_id', $activityId)->withCount('confirmedReservations')->first();
        if ($activity === null || $ride === null || $activity->status !== ActivityStatus::Published || $activity->starts_at->lte(now())) {
            return 0;
        }

        $stops = RideStop::query()->where('ride_id', $ride->id)->orderBy('position')->get();
        $stopRows = $stops->map(fn (RideStop $s): array => ['id' => (int) $s->id, 'location_id' => (int) $s->location_id, 'position' => (int) $s->position, 'estimated_at' => $s->estimated_at])->all();
        $freeSeats = max(0, (int) $ride->passenger_seats - (int) $ride->confirmed_reservations_count);
        if ($freeSeats < 1 || count($stopRows) < 2) {
            return 0;
        }

        // Phase 1: every meeting point a passenger could walk from/to.
        $reachable = [];
        foreach ($stops as $stop) {
            $point = $this->nearby->point((int) $stop->location_id);
            if ($point !== null) {
                $reachable += $this->nearby->within($point[0], $point[1], self::MAX_RADIUS_KM, (int) $stop->location_id);
            }
        }
        if ($reachable === []) {
            return 0;
        }
        $ids = array_keys($reachable);
        $hostId = (int) $activity->host_user_id;

        // Phase 2: candidate alerts, already filtered for eligibility in SQL.
        $candidates = RideAlert::query()->active()
            ->whereIn('pickup_location_id', $ids)->whereIn('dropoff_location_id', $ids)
            ->where('seats', '<=', $freeSeats)
            ->where('user_id', '<>', $hostId)
            ->whereHas('user', fn ($u) => $u->where('is_active', true)->whereNotNull('identity_verified_at'))
            ->whereNotExists(fn ($q) => $q->from('blocks')->where(fn ($w) => $w
                ->where(fn ($x) => $x->whereColumn('blocks.blocker_user_id', 'ride_alerts.user_id')->where('blocks.blocked_user_id', $hostId))
                ->orWhere(fn ($x) => $x->whereColumn('blocks.blocked_user_id', 'ride_alerts.user_id')->where('blocks.blocker_user_id', $hostId))))
            ->with('user')->orderBy('id')->get();

        // Phase 3: confirm route order + walking distance; one notice per member.
        $notified = [];
        foreach ($candidates as $alert) {
            $userId = (int) $alert->user_id;
            if (isset($notified[$userId])) {
                continue;
            }
            $match = $this->matchAlert($alert, $stopRows, $activity);
            if ($match === null) {
                continue;
            }
            $alert->forceFill(['last_notified_at' => now(), 'match_count' => $alert->match_count + 1])->save();
            $alert->user?->notify(ActivityNotification::make('ride_alert_matched', $activity, $match));
            $notified[$userId] = true;
        }

        return count($notified);
    }

    /** @param list<array<string, mixed>> $stops @return string|null human summary of the match */
    private function matchAlert(RideAlert $alert, array $stops, Activity $activity): ?string
    {
        $pickup = $this->nearby->point((int) $alert->pickup_location_id);
        $dropoff = $this->nearby->point((int) $alert->dropoff_location_id);
        if ($pickup === null || $dropoff === null) {
            return null;
        }
        $result = $this->routes->bestPair(
            $stops,
            $this->nearby->within($pickup[0], $pickup[1], $alert->radius_km, (int) $alert->pickup_location_id),
            $this->nearby->within($dropoff[0], $dropoff[1], $alert->radius_km, (int) $alert->dropoff_location_id),
            now()->toImmutable(),
            $activity->ends_at->toImmutable(),
        );
        if (! $result['eligible']) {
            return null;
        }
        $name = Location::query()->whereKey($result['pickup']['location_id'])->value('name');
        $walk = NearbyLocations::walkMinutes((int) $result['pickup_walk_m']);

        return 'Pickup at '.$name.($walk > 0 ? " ({$walk} min walk)" : '');
    }
}

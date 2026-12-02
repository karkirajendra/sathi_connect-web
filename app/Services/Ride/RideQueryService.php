<?php

declare(strict_types=1);

namespace App\Services\Ride;

use App\DTOs\Ride\RideSearchData;
use App\Enums\Activity\ActivityStatus;
use App\Enums\Ride\ReservationStatus;
use App\Models\Ride\Ride;
use App\Models\Ride\RideReservation;
use App\Models\Ride\RideStop;
use App\Models\User\User;
use App\Services\Activity\ActivityQueryService;
use App\Services\Activity\ActivityRules;
use App\Services\Matching\RouteMatcher;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ride search (blueprint §17, A4). SQL does the strict pre-filter: published,
 * upcoming, host active and not blocked either way, both stops on the route in
 * the right order, pickup inside the window, enough free seats. Each candidate
 * is then confirmed with the pure RouteMatcher (which also explains the match).
 * Ordered by pickup time, then ride id (deterministic).
 */
final class RideQueryService
{
    public function __construct(
        private readonly RouteMatcher $routes,
        private readonly ActivityQueryService $activities,
        private readonly ActivityRules $rules,
    ) {}

    /**
     * Strict eligibility pre-filter shared by search and recommendations:
     * published, upcoming, host active and not blocked either way, both stops
     * on the route in order, pickup inside the window, enough free seats.
     *
     * @return Builder<Ride>
     */
    public function candidates(User $viewer, RideSearchData $s): Builder
    {
        $confirmed = RideReservation::query()->selectRaw('count(*)')
            ->whereColumn('ride_reservations.ride_id', 'rides.id')->where('status', ReservationStatus::Confirmed->value);

        return Ride::query()
            ->select('rides.*', 'p.id as match_pickup_stop_id', 'd.id as match_dropoff_stop_id', 'p.estimated_at as match_pickup_at')
            ->join('activities', 'activities.id', '=', 'rides.activity_id')
            ->join('users as host', 'host.id', '=', 'activities.host_user_id')
            ->join('ride_stops as p', fn ($j) => $j->on('p.ride_id', '=', 'rides.id')->where('p.location_id', $s->pickupLocationId))
            ->join('ride_stops as d', fn ($j) => $j->on('d.ride_id', '=', 'rides.id')->where('d.location_id', $s->dropoffLocationId))
            ->whereColumn('p.position', '<', 'd.position')
            ->whereBetween('p.estimated_at', [$s->earliestPickup, $s->latestPickup])
            ->where('activities.status', ActivityStatus::Published->value)
            ->whereNull('activities.deleted_at')
            ->where('activities.starts_at', '>', now())
            ->where('activities.host_user_id', '<>', $viewer->id)
            ->where('host.is_active', true)->whereNull('host.deleted_at')
            ->whereRaw('rides.passenger_seats - ('.$confirmed->toSql().') >= ?', [...$confirmed->getBindings(), $s->seats])
            ->whereNotExists(fn ($q) => $q->from('blocks')->where(fn ($w) => $w
                ->where(fn ($x) => $x->where('blocks.blocker_user_id', $viewer->id)->whereColumn('blocks.blocked_user_id', 'activities.host_user_id'))
                ->orWhere(fn ($x) => $x->where('blocks.blocked_user_id', $viewer->id)->whereColumn('blocks.blocker_user_id', 'activities.host_user_id'))))
            ->with(['stops.location', 'activity' => fn ($a) => $a->with(ActivityQueryService::WITH)->withCount('activeMembers')])
            ->withCount('confirmedReservations')
            ->orderBy('p.estimated_at')->orderBy('rides.id');
    }

    /** Confirms a candidate with A4 and returns the explanation (null = not eligible). */
    public function routeMatch(Ride $ride, RideSearchData $s): ?array
    {
        $match = $this->routes->match(
            $ride->stops->map(fn (RideStop $st) => ['id' => $st->id, 'location_id' => $st->location_id, 'position' => $st->position, 'estimated_at' => $st->estimated_at])->all(),
            $s->pickupLocationId, $s->dropoffLocationId, $s->earliestPickup, $s->latestPickup,
        );

        return $match['eligible'] ? [
            'pickup_ride_stop_id' => (int) $match['pickup']['id'],
            'dropoff_ride_stop_id' => (int) $match['dropoff']['id'],
            'estimated_pickup_at' => $match['pickup']['estimated_at']->toIso8601ZuluString(),
            'reason' => $match['reason'],
        ] : null;
    }

    public function search(User $viewer, RideSearchData $s): LengthAwarePaginator
    {
        $page = $this->candidates($viewer, $s)->paginate($s->perPage)->withQueryString();

        // Defence in depth + explanation: every SQL candidate must pass A4.
        $page->setCollection($page->getCollection()->filter(function (Ride $ride) use ($s): bool {
            $ride->setAttribute('route_match', $this->routeMatch($ride, $s));

            return $ride->getAttribute('route_match') !== null;
        })->values());

        return $page;
    }

    public function show(User $viewer, Ride $ride): Ride
    {
        $this->activities->show($viewer, (int) $ride->activity_id); // visibility (404 when hidden)

        return $ride->load(['stops.location', 'activity' => fn ($a) => $a->with(ActivityQueryService::WITH)->withCount('activeMembers')])
            ->loadCount('confirmedReservations');
    }

    public function reservationsForHost(User $host, Ride $ride, ?string $status): Collection
    {
        $this->rules->assertHost($host, $ride->activity()->firstOrFail());

        return RideReservation::query()->where('ride_id', $ride->id)
            ->when($status, fn ($q, string $st) => $q->where('status', $st))
            ->with(['passenger.profile', 'pickupStop.location', 'dropoffStop.location', 'joinRequest'])
            ->orderByRaw("status = 'confirmed' desc")->orderBy('created_at')->get();
    }

    public function mine(User $viewer, int $perPage): LengthAwarePaginator
    {
        return RideReservation::query()->where('passenger_user_id', $viewer->id)
            ->with(['pickupStop.location', 'dropoffStop.location', 'ride.activity.category', 'ride.activity.host.profile'])
            ->orderByDesc(DB::raw('(select estimated_at from ride_stops where ride_stops.id = ride_reservations.pickup_ride_stop_id)'))
            ->paginate($perPage);
    }
}

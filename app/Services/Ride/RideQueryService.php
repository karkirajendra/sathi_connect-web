<?php

declare(strict_types=1);

namespace App\Services\Ride;

use App\DTOs\Ride\RideSearchData;
use App\Enums\Activity\ActivityStatus;
use App\Enums\Ride\Luggage;
use App\Enums\Ride\ReservationStatus;
use App\Models\Ride\Ride;
use App\Models\Ride\RideReservation;
use App\Models\Ride\RideStop;
use App\Models\User\User;
use App\Services\Activity\ActivityQueryService;
use App\Services\Activity\ActivityRules;
use App\Services\Matching\NearbyLocations;
use App\Services\Matching\RouteMatcher;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ride search (blueprint §17, A4 extended to proximity matching): passengers
 * search from a start point to an end point, like real carpool apps; any stop
 * within walking distance can serve, in the right order and time window.
 * See search() for the three phases. Results are deterministic for a given
 * input (ties broken by pickup time, then ride id).
 */
final class RideQueryService
{
    public function __construct(
        private readonly RouteMatcher $routes,
        private readonly ActivityQueryService $activities,
        private readonly ActivityRules $rules,
    ) {}

    /** Most rides a single search scores (phase 3); generous for a city-scale catalog. */
    public const int MAX_CANDIDATES = 500;

    /**
     * Phase 2 — strict eligibility in SQL, one row per ride: published,
     * upcoming, host active and not blocked either way, enough free seats,
     * the driver's options match the filters, and SOME stop near the start
     * comes before SOME stop near the destination with that pickup inside the
     * window (an EXISTS over the (location_id, estimated_at) index).
     *
     * @return Builder<Ride>
     */
    private function eligible(User $viewer, RideSearchData $s): Builder
    {
        $confirmed = RideReservation::query()->selectRaw('count(*)')
            ->whereColumn('ride_reservations.ride_id', 'rides.id')->where('status', ReservationStatus::Confirmed->value);
        $pickups = array_keys($s->pickupNear) ?: [0];
        $dropoffs = array_keys($s->dropoffNear) ?: [0];
        $f = $s->filters;

        return Ride::query()
            ->select('rides.*')
            ->join('activities', 'activities.id', '=', 'rides.activity_id')
            ->join('users as host', 'host.id', '=', 'activities.host_user_id')
            ->whereExists(fn ($q) => $q->from('ride_stops as p')
                ->join('ride_stops as d', fn ($j) => $j->on('d.ride_id', '=', 'p.ride_id')->on('d.position', '>', 'p.position'))
                ->whereColumn('p.ride_id', 'rides.id')
                ->whereIn('p.location_id', $pickups)
                ->whereIn('d.location_id', $dropoffs)
                ->whereBetween('p.estimated_at', [$s->earliestPickup, $s->latestPickup]))
            ->where('activities.status', ActivityStatus::Published->value)
            ->whereNull('activities.deleted_at')
            ->where('activities.starts_at', '>', now())
            ->where('activities.host_user_id', '<>', $viewer->id)
            ->where('host.is_active', true)->whereNull('host.deleted_at')
            ->whereRaw('rides.passenger_seats - ('.$confirmed->toSql().') >= ?', [...$confirmed->getBindings(), $s->seats])
            ->when($f['instant'] ?? false, fn ($q) => $q->where('rides.instant_booking', true))
            ->when($f['pets'] ?? false, fn ($q) => $q->where('rides.pets_allowed', true))
            ->when($f['no_smoking'] ?? false, fn ($q) => $q->where('rides.smoking_allowed', false))
            ->when($f['quiet'] ?? false, fn ($q) => $q->where('rides.quiet_ride', true))
            ->when(isset($f['luggage']), fn ($q) => $q->whereIn('rides.luggage', array_map(
                static fn (Luggage $l) => $l->value,
                array_filter(Luggage::cases(), static fn (Luggage $l) => $l->rank() >= Luggage::from($f['luggage'])->rank()),
            )))
            ->whereNotExists(fn ($q) => $q->from('blocks')->where(fn ($w) => $w
                ->where(fn ($x) => $x->where('blocks.blocker_user_id', $viewer->id)->whereColumn('blocks.blocked_user_id', 'activities.host_user_id'))
                ->orWhere(fn ($x) => $x->where('blocks.blocked_user_id', $viewer->id)->whereColumn('blocks.blocker_user_id', 'activities.host_user_id'))));
    }

    /**
     * Eligible rides with everything a ride card needs (used by ride
     * recommendations, which apply their own limit and ranking).
     *
     * @return Builder<Ride>
     */
    public function candidates(User $viewer, RideSearchData $s): Builder
    {
        return $this->eligible($viewer, $s)
            ->with(['stops.location', 'activity' => fn ($a) => $a->with(ActivityQueryService::WITH)->withCount('activeMembers')])
            ->withCount('confirmedReservations')
            ->orderBy('activities.starts_at')->orderBy('rides.id');
    }

    /**
     * Phase 3 for one ride: the best pickup/dropoff pair (single pass, see
     * RouteMatcher::bestPair) plus a 0–100 match and walking estimates.
     * Null = not eligible (defence in depth over the SQL filter).
     */
    public function routeMatch(Ride $ride, RideSearchData $s): ?array
    {
        $match = $this->routes->bestPair(
            $ride->stops->map(fn (RideStop $st) => ['id' => (int) $st->id, 'location_id' => (int) $st->location_id, 'position' => (int) $st->position, 'estimated_at' => $st->estimated_at])->all(),
            $s->pickupNear, $s->dropoffNear, $s->earliestPickup, $s->latestPickup, $s->preferredPickup,
        );
        if (! $match['eligible']) {
            return null;
        }

        return [
            'pickup_ride_stop_id' => (int) $match['pickup']['id'],
            'dropoff_ride_stop_id' => (int) $match['dropoff']['id'],
            'pickup_location_id' => (int) $match['pickup']['location_id'],
            'dropoff_location_id' => (int) $match['dropoff']['location_id'],
            'estimated_pickup_at' => $match['pickup']['estimated_at']->toIso8601ZuluString(),
            'estimated_dropoff_at' => $match['dropoff']['estimated_at']->toIso8601ZuluString(),
            'pickup_walk_m' => $match['pickup_walk_m'],
            'dropoff_walk_m' => $match['dropoff_walk_m'],
            'pickup_walk_min' => NearbyLocations::walkMinutes($match['pickup_walk_m']),
            'dropoff_walk_min' => NearbyLocations::walkMinutes($match['dropoff_walk_m']),
            'time_offset_min' => $match['time_offset_min'],
            'match_percent' => RouteMatcher::matchPercent($match['pickup_walk_m'], $match['dropoff_walk_m'], $match['time_offset_min'], $s->radiusKm, $s->windowMinutes()),
            'reason' => $match['reason'],
        ];
    }

    /**
     * Ride search in three phases: (1) meeting points near start and end
     * (NearbyLocations, cached catalog), (2) eligible rides in one indexed
     * query with only their stops, (3) best pair + score per ride in PHP,
     * sort, and load full details for the requested page only.
     */
    public function search(User $viewer, RideSearchData $s): LengthAwarePaginator
    {
        $light = $this->eligible($viewer, $s)
            ->with(['stops' => fn ($q) => $q->select('id', 'ride_id', 'location_id', 'position', 'estimated_at')])
            ->withCount('confirmedReservations')
            ->orderBy('activities.starts_at')->orderBy('rides.id')
            ->limit(self::MAX_CANDIDATES)->get();

        $scored = $light->map(function (Ride $ride) use ($s): ?array {
            $match = $this->routeMatch($ride, $s);

            return $match === null ? null : ['ride' => $ride, 'match' => $match, 'seats' => (int) $ride->passenger_seats - (int) $ride->confirmed_reservations_count];
        })->filter()->values()->all();

        usort($scored, static function (array $a, array $b) use ($s): int {
            $pickup = strcmp($a['match']['estimated_pickup_at'], $b['match']['estimated_pickup_at']);
            $walk = ($a['match']['pickup_walk_m'] + $a['match']['dropoff_walk_m']) <=> ($b['match']['pickup_walk_m'] + $b['match']['dropoff_walk_m']);

            return match ($s->sort) {
                'earliest' => $pickup,
                'walking' => $walk ?: $pickup,
                'seats' => ($b['seats'] <=> $a['seats']) ?: $pickup,
                default => ($b['match']['match_percent'] <=> $a['match']['match_percent']) ?: $pickup,
            } ?: ($a['ride']->id <=> $b['ride']->id);
        });

        $currentPage = max(1, (int) request()->integer('page', 1));
        $slice = array_slice($scored, ($currentPage - 1) * $s->perPage, $s->perPage);

        $rides = new EloquentCollection(array_map(static fn (array $row): Ride => $row['ride'], $slice));
        $rides->load(['stops.location', 'activity' => fn ($a) => $a->with(ActivityQueryService::WITH)->withCount('activeMembers')]);
        foreach ($slice as $row) {
            $stops = $row['ride']->stops->keyBy('id');
            $row['ride']->setAttribute('route_match', $row['match'] + [
                'pickup_name' => $stops[$row['match']['pickup_ride_stop_id']]?->location?->name,
                'dropoff_name' => $stops[$row['match']['dropoff_ride_stop_id']]?->location?->name,
            ]);
        }

        return (new Paginator($rides, count($scored), $s->perPage, $currentPage, ['path' => request()->url()]))->withQueryString();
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

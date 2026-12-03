<?php

declare(strict_types=1);

namespace App\Services\Matching;

use Carbon\CarbonInterface;

/**
 * A4 — ordered route matching (blueprint §19). Pure and deterministic.
 *
 * A passenger segment (pickup → dropoff) matches a ride when both locations
 * are stops of the ride, pickup comes strictly before dropoff, and the
 * pickup stop's estimated time falls inside the passenger's inclusive
 * window. Routes are supplied by drivers; no road-network routing is done.
 * Complexity: O(s) to index a ride's stops, O(1) per lookup.
 */
final class RouteMatcher
{
    /**
     * @param  list<array{id: int, location_id: int, position: int, estimated_at: CarbonInterface}>  $stops
     * @return array{eligible: bool, reason: string, pickup?: array, dropoff?: array}
     */
    public function match(array $stops, int $pickupLocationId, int $dropoffLocationId, CarbonInterface $windowFrom, CarbonInterface $windowTo): array
    {
        if ($pickupLocationId === $dropoffLocationId) {
            return ['eligible' => false, 'reason' => 'pickup_equals_dropoff'];
        }
        if ($windowTo->lt($windowFrom)) {
            return ['eligible' => false, 'reason' => 'invalid_window'];
        }

        $byLocation = [];
        foreach ($stops as $stop) {
            $byLocation[$stop['location_id']] = $stop;
        }

        $pickup = $byLocation[$pickupLocationId] ?? null;
        $dropoff = $byLocation[$dropoffLocationId] ?? null;

        return match (true) {
            $pickup === null => ['eligible' => false, 'reason' => 'pickup_not_on_route'],
            $dropoff === null => ['eligible' => false, 'reason' => 'dropoff_not_on_route'],
            $pickup['position'] >= $dropoff['position'] => ['eligible' => false, 'reason' => 'wrong_direction'],
            ! $this->withinWindow($pickup['estimated_at'], $windowFrom, $windowTo) => ['eligible' => false, 'reason' => 'pickup_time_outside_window'],
            default => ['eligible' => true, 'reason' => 'ordered_route_match', 'pickup' => $pickup, 'dropoff' => $dropoff],
        };
    }

    /** One minute of pickup-time difference costs this many walking minutes (waiting is easier than walking). */
    public const float TIME_WEIGHT = 0.25;

    /**
     * Proximity matching (real carpool apps): the passenger gives a start and
     * an end point; any stop within walking distance can serve. Finds the
     * cheapest valid (pickup, dropoff) pair in ONE pass over the stops in
     * route order — O(s) — keeping the best pickup seen so far, so every
     * dropoff considered is automatically after its pickup.
     *
     * Cost (minutes) = walk to pickup + walk from dropoff + TIME_WEIGHT × |pickup − preferred time|.
     *
     * @param  list<array{id: int, location_id: int, position: int, estimated_at: CarbonInterface}>  $stops
     * @param  array<int, int>  $pickupNear  location id => metres from the passenger's start
     * @param  array<int, int>  $dropoffNear  location id => metres from the passenger's destination
     * @return array{eligible: bool, reason: string, pickup?: array, dropoff?: array, pickup_walk_m?: int, dropoff_walk_m?: int, time_offset_min?: int, cost?: float}
     */
    public function bestPair(array $stops, array $pickupNear, array $dropoffNear, CarbonInterface $windowFrom, CarbonInterface $windowTo, ?CarbonInterface $preferredAt = null): array
    {
        if ($windowTo->lt($windowFrom)) {
            return ['eligible' => false, 'reason' => 'invalid_window'];
        }
        usort($stops, static fn (array $a, array $b): int => $a['position'] <=> $b['position']);
        $preferred = $preferredAt ?? $windowFrom;

        $bestPickup = null;
        $best = null;
        $sawPickup = $sawDropoff = $sawPickupInWindow = false;

        foreach ($stops as $stop) {
            $location = $stop['location_id'];

            // Dropoff first: a stop can only end a trip that was picked up EARLIER on the route.
            if (isset($dropoffNear[$location])) {
                $sawDropoff = true;
                if ($bestPickup !== null) {
                    $cost = $bestPickup['cost'] + NearbyLocations::walkMinutes($dropoffNear[$location]);
                    if ($best === null || $cost < $best['cost']) {
                        $best = ['cost' => $cost, 'pickup' => $bestPickup, 'dropoff' => $stop, 'dropoff_walk_m' => $dropoffNear[$location]];
                    }
                }
            }

            if (isset($pickupNear[$location])) {
                $sawPickup = true;
                if ($this->withinWindow($stop['estimated_at'], $windowFrom, $windowTo)) {
                    $sawPickupInWindow = true;
                    $offset = (int) round(abs($stop['estimated_at']->getTimestamp() - $preferred->getTimestamp()) / 60);
                    $cost = NearbyLocations::walkMinutes($pickupNear[$location]) + self::TIME_WEIGHT * $offset;
                    if ($bestPickup === null || $cost < $bestPickup['cost']) {
                        $bestPickup = ['cost' => $cost, 'stop' => $stop, 'walk_m' => $pickupNear[$location], 'offset' => $offset];
                    }
                }
            }
        }

        if ($best === null) {
            return ['eligible' => false, 'reason' => match (true) {
                ! $sawPickup => 'pickup_not_on_route',
                ! $sawDropoff => 'dropoff_not_on_route',
                ! $sawPickupInWindow => 'pickup_time_outside_window',
                default => 'wrong_direction',
            }];
        }

        return [
            'eligible' => true,
            'reason' => $best['pickup']['walk_m'] === 0 && $best['dropoff_walk_m'] === 0 ? 'ordered_route_match' : 'nearby_route_match',
            'pickup' => $best['pickup']['stop'],
            'dropoff' => $best['dropoff'],
            'pickup_walk_m' => $best['pickup']['walk_m'],
            'dropoff_walk_m' => $best['dropoff_walk_m'],
            'time_offset_min' => $best['pickup']['offset'],
            'cost' => round($best['cost'], 2),
        ];
    }

    /**
     * 0–100 for display: 60 % walking (0 m = full marks, the search radius at
     * both ends = none), 40 % time (preferred time = full, a whole window or
     * an hour away — whichever is longer — = none).
     */
    public static function matchPercent(int $pickupWalkM, int $dropoffWalkM, int $offsetMin, float $radiusKm, int $windowMinutes): int
    {
        $walk = 1 - min(1.0, ($pickupWalkM + $dropoffWalkM) / max(1.0, 2 * $radiusKm * 1000));
        $time = 1 - min(1.0, $offsetMin / max(60, $windowMinutes));

        return (int) round(100 * (0.6 * $walk + 0.4 * $time));
    }

    /** Inclusive window check (exact match required when the window has zero width). */
    public function withinWindow(CarbonInterface $at, CarbonInterface $from, CarbonInterface $to): bool
    {
        return $at->gte($from) && $at->lte($to);
    }
}

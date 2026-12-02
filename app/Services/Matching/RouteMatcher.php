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

    /** Inclusive window check (exact match required when the window has zero width). */
    public function withinWindow(CarbonInterface $at, CarbonInterface $from, CarbonInterface $to): bool
    {
        return $at->gte($from) && $at->lte($to);
    }
}

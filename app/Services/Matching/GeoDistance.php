<?php

declare(strict_types=1);

namespace App\Services\Matching;

use InvalidArgumentException;

/**
 * A2 — Haversine great-circle distance (blueprint §19) on a sphere of radius
 * 6371 km. O(1). This is straight-line distance between PUBLIC catalog
 * places, not road distance or travel time.
 */
final class GeoDistance
{
    public const float EARTH_RADIUS_KM = 6371.0;

    public function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        foreach ([$lat1, $lat2] as $lat) {
            if ($lat < -90 || $lat > 90) {
                throw new InvalidArgumentException('Latitude must be within [-90, 90].');
            }
        }
        foreach ([$lon1, $lon2] as $lon) {
            if ($lon < -180 || $lon > 180) {
                throw new InvalidArgumentException('Longitude must be within [-180, 180].');
            }
        }

        $phi1 = deg2rad($lat1);
        $phi2 = deg2rad($lat2);
        $dPhi = deg2rad($lat2 - $lat1);
        $dLambda = deg2rad($lon2 - $lon1);

        $a = sin($dPhi / 2) ** 2 + cos($phi1) * cos($phi2) * sin($dLambda / 2) ** 2;
        $a = min(1.0, max(0.0, $a)); // clamp floating-point drift

        return 2 * self::EARTH_RADIUS_KM * asin(sqrt($a));
    }

    /** Distance score max(0, 1 − d/r) for a positive radius. */
    public function proximityScore(float $distanceKm, float $radiusKm): float
    {
        if ($radiusKm <= 0) {
            throw new InvalidArgumentException('Radius must be positive.');
        }
        if ($distanceKm < 0) {
            throw new InvalidArgumentException('Distance cannot be negative.');
        }

        return max(0.0, 1 - $distanceKm / $radiusKm);
    }
}

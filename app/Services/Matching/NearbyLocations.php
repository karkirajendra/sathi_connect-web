<?php

declare(strict_types=1);

namespace App\Services\Matching;

use App\Models\Catalog\Location;
use Illuminate\Support\Facades\Cache;

/**
 * Phase 1 of proximity ride matching: which public meeting points lie within
 * walking distance of a point?
 *
 * Ride stops are always catalog locations, so instead of a spatial query over
 * every stop we scan the (small, cached) catalog once per search: O(L) with a
 * cheap bounding-box test before the haversine. The result feeds an indexed
 * `location_id IN (…)` lookup on ride_stops.
 */
final class NearbyLocations
{
    private const string CACHE_KEY = 'matching:location-coordinates:v1';

    /** Street routes are longer than the straight line; used for walking estimates. */
    public const float WALK_DETOUR_FACTOR = 1.3;

    public const float WALK_METRES_PER_MINUTE = 80.0;

    public function __construct(private readonly GeoDistance $geo) {}

    /**
     * @return array<int, int> location id => straight-line metres, nearest first
     */
    public function within(float $latitude, float $longitude, float $radiusKm, ?int $exactLocationId = null): array
    {
        $latDelta = $radiusKm / 111.32;
        $lonDelta = $radiusKm / max(0.01, 111.32 * cos(deg2rad($latitude)));
        $found = [];

        foreach ($this->coordinates() as $id => [$lat, $lon]) {
            if (abs($lat - $latitude) > $latDelta || abs($lon - $longitude) > $lonDelta) {
                continue; // outside the bounding box: skip the trigonometry
            }
            $km = $this->geo->haversineKm($latitude, $longitude, $lat, $lon);
            if ($km <= $radiusKm) {
                $found[$id] = (int) round($km * 1000);
            }
        }
        if ($exactLocationId !== null) {
            $found[$exactLocationId] = 0; // the chosen meeting point itself
        }
        asort($found);

        return $found;
    }

    /** @return array{0: float, 1: float}|null */
    public function point(int $locationId): ?array
    {
        return $this->coordinates()[$locationId] ?? null;
    }

    public static function walkMinutes(int $metres): int
    {
        return (int) ceil($metres * self::WALK_DETOUR_FACTOR / self::WALK_METRES_PER_MINUTE);
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<int, array{0: float, 1: float}> active locations only */
    private function coordinates(): array
    {
        return Cache::remember(self::CACHE_KEY, 600, static fn (): array => Location::query()->where('is_active', true)
            ->get(['id', 'latitude', 'longitude'])
            ->mapWithKeys(static fn (Location $l): array => [(int) $l->id => [(float) $l->latitude, (float) $l->longitude]])
            ->all());
    }
}

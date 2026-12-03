<?php

declare(strict_types=1);

namespace App\Services\Geo;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * Place search for the map search box (geocoding through a Nominatim-compatible
 * API, config('sathi.maps.geocoder')).
 *
 * - The server makes the request, so a member's IP address and browser never
 *   reach the geocoder.
 * - The search text is not logged or stored. Results are cached under a hash
 *   of the normalised text, so repeated searches cost nothing.
 * - A global per-second limit respects the public Nominatim usage policy.
 *   When the budget is used up or the geocoder fails, the caller receives
 *   `available: false` and the map keeps working with meeting points only.
 * - Results only move the map. Members still choose a public meeting point
 *   from the catalog; nothing here creates or stores a location.
 */
final class PlaceSearchService
{
    /** Half-width in degrees (~55 km) of the area results are biased towards. */
    private const float BIAS_DEGREES = 0.5;

    /**
     * @param  array{0: float, 1: float}|null  $near  map centre [lat, lng]; results near it rank first
     * @return array{available: bool, items: list<array{name: string, detail: string, lat: float, lng: float, kind: string}>}
     */
    public function search(string $query, ?array $near = null): array
    {
        $normalised = Str::of($query)->squish()->lower()->limit(100, '')->toString();
        $config = (array) config('sathi.maps.geocoder');
        $viewbox = $near === null ? null : implode(',', [
            round($near[1] - self::BIAS_DEGREES, 3), round($near[0] + self::BIAS_DEGREES, 3),
            round($near[1] + self::BIAS_DEGREES, 3), round($near[0] - self::BIAS_DEGREES, 3),
        ]);
        $key = 'geo:places:v1:'.hash('sha256', $normalised.'|'.($config['country_codes'] ?? '').'|'.$viewbox);

        $cached = Cache::get($key);
        if (is_array($cached)) {
            return ['available' => true, 'items' => $cached];
        }

        $allowed = RateLimiter::attempt('geocoder-global', max(1, (int) ($config['per_second'] ?? 1)), static fn () => true, 1);
        if (! $allowed) {
            return ['available' => false, 'items' => []];
        }

        try {
            $response = Http::withHeaders(['User-Agent' => (string) $config['user_agent'], 'Accept-Language' => 'en'])
                ->connectTimeout(2)
                ->timeout((int) ($config['timeout'] ?? 4))
                ->acceptJson()
                ->get((string) $config['url'], array_filter([
                    'q' => $normalised,
                    'format' => 'jsonv2',
                    'limit' => (int) ($config['results'] ?? 6),
                    'countrycodes' => $config['country_codes'] ?: null,
                    'addressdetails' => 0,
                    'viewbox' => $viewbox, // bias only: places outside still appear, ranked lower
                    'dedupe' => 1,
                ], static fn ($v) => $v !== null));
        } catch (Throwable) {
            return ['available' => false, 'items' => []];
        }

        if (! $response->successful() || ! is_array($response->json())) {
            return ['available' => false, 'items' => []];
        }

        $items = $this->present($response->json());
        Cache::put($key, $items, now()->addDays((int) ($config['cache_days'] ?? 7)));

        return ['available' => true, 'items' => $items];
    }

    /**
     * Keeps only well-formed rows with valid coordinates and plain-text names.
     *
     * @param  array<mixed>  $rows
     * @return list<array{name: string, detail: string, lat: float, lng: float, kind: string}>
     */
    private function present(array $rows): array
    {
        $items = [];
        $seen = [];
        foreach ($rows as $row) {
            if (! is_array($row) || ! is_numeric($row['lat'] ?? null) || ! is_numeric($row['lon'] ?? null)) {
                continue;
            }
            $lat = round((float) $row['lat'], 6);
            $lng = round((float) $row['lon'], 6);
            if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
                continue;
            }
            $parts = array_values(array_filter(array_map('trim', explode(',', strip_tags((string) ($row['display_name'] ?? ''))))));
            if ($parts === []) {
                continue;
            }
            $name = Str::limit(strip_tags((string) ($row['name'] ?? '')) ?: $parts[0], 80, '');
            $detail = Str::limit(implode(', ', array_slice($parts, 1, 3)), 120);
            if (isset($seen[$name.'|'.$detail])) {
                continue;
            }
            $seen[$name.'|'.$detail] = true;
            $items[] = [
                'name' => $name,
                'detail' => $detail,
                'lat' => $lat,
                'lng' => $lng,
                'kind' => Str::limit(strip_tags((string) ($row['type'] ?? $row['category'] ?? 'place')), 30, ''),
            ];
        }

        return $items;
    }
}

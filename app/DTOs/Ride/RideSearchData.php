<?php

declare(strict_types=1);

namespace App\DTOs\Ride;

use App\Services\Matching\NearbyLocations;
use Carbon\CarbonImmutable;

/**
 * A passenger's ride search. Start and end are either a catalog meeting point
 * or a map point; `pickupNear` / `dropoffNear` are the meeting points within
 * walking distance (location id => metres), computed once per search.
 */
final readonly class RideSearchData
{
    public const array SORTS = ['best', 'earliest', 'walking', 'seats'];

    public const float DEFAULT_RADIUS_KM = 1.5;

    /**
     * @param  array<int, int>  $pickupNear
     * @param  array<int, int>  $dropoffNear
     * @param  array{0: float, 1: float}|null  $pickupPoint
     * @param  array{instant?: bool, pets?: bool, no_smoking?: bool, quiet?: bool, luggage?: string}  $filters
     */
    public function __construct(
        public ?int $pickupLocationId,
        public ?int $dropoffLocationId,
        public array $pickupNear,
        public array $dropoffNear,
        public CarbonImmutable $earliestPickup,
        public CarbonImmutable $latestPickup,
        public int $seats,
        public int $perPage,
        public float $radiusKm = self::DEFAULT_RADIUS_KM,
        public string $sort = 'best',
        public array $filters = [],
        public ?array $pickupPoint = null,
        public ?CarbonImmutable $preferredPickup = null,
    ) {}

    /** @param array<string, mixed> $d validated input */
    public static function fromArray(array $d, int $perPage, NearbyLocations $nearby): self
    {
        $earliest = filled($d['earliest_pickup'] ?? null) ? CarbonImmutable::parse($d['earliest_pickup'])->utc() : CarbonImmutable::now();
        $earliest = $earliest->max(CarbonImmutable::now());
        $radius = (float) ($d['radius_km'] ?? self::DEFAULT_RADIUS_KM);

        $pickupId = isset($d['pickup_location_id']) ? (int) $d['pickup_location_id'] : null;
        $dropoffId = isset($d['dropoff_location_id']) ? (int) $d['dropoff_location_id'] : null;
        $pickupPoint = self::point($d, 'pickup', $pickupId, $nearby);
        $dropoffPoint = self::point($d, 'dropoff', $dropoffId, $nearby);

        return new self(
            pickupLocationId: $pickupId,
            dropoffLocationId: $dropoffId,
            pickupNear: $pickupPoint ? $nearby->within($pickupPoint[0], $pickupPoint[1], $radius, $pickupId) : [],
            dropoffNear: $dropoffPoint ? $nearby->within($dropoffPoint[0], $dropoffPoint[1], $radius, $dropoffId) : [],
            earliestPickup: $earliest,
            latestPickup: filled($d['latest_pickup'] ?? null) ? CarbonImmutable::parse($d['latest_pickup'])->utc() : $earliest->addDays(7),
            seats: (int) ($d['seats'] ?? 1),
            perPage: $perPage,
            radiusKm: $radius,
            sort: in_array($d['sort'] ?? null, self::SORTS, true) ? $d['sort'] : 'best',
            filters: array_filter([
                'instant' => (bool) ($d['instant'] ?? false),
                'pets' => (bool) ($d['pets'] ?? false),
                'no_smoking' => (bool) ($d['no_smoking'] ?? false),
                'quiet' => (bool) ($d['quiet'] ?? false),
                'luggage' => $d['luggage'] ?? null,
            ]),
            pickupPoint: $pickupPoint,
            preferredPickup: $earliest,
        );
    }

    public function windowMinutes(): int
    {
        return (int) round(($this->latestPickup->getTimestamp() - $this->earliestPickup->getTimestamp()) / 60);
    }

    /** @return array{0: float, 1: float}|null */
    private static function point(array $d, string $side, ?int $locationId, NearbyLocations $nearby): ?array
    {
        if (isset($d["{$side}_lat"], $d["{$side}_lng"])) {
            return [(float) $d["{$side}_lat"], (float) $d["{$side}_lng"]];
        }

        return $locationId !== null ? $nearby->point($locationId) : null;
    }
}

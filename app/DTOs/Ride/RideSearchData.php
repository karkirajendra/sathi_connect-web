<?php

declare(strict_types=1);

namespace App\DTOs\Ride;

use Carbon\CarbonImmutable;

final readonly class RideSearchData
{
    public function __construct(
        public int $pickupLocationId,
        public int $dropoffLocationId,
        public CarbonImmutable $earliestPickup,
        public CarbonImmutable $latestPickup,
        public int $seats,
        public int $perPage,
    ) {}

    /** @param array<string, mixed> $d */
    public static function fromArray(array $d, int $perPage): self
    {
        $earliest = filled($d['earliest_pickup'] ?? null) ? CarbonImmutable::parse($d['earliest_pickup'])->utc() : CarbonImmutable::now();

        return new self(
            pickupLocationId: (int) $d['pickup_location_id'],
            dropoffLocationId: (int) $d['dropoff_location_id'],
            earliestPickup: $earliest->max(CarbonImmutable::now()),
            latestPickup: filled($d['latest_pickup'] ?? null) ? CarbonImmutable::parse($d['latest_pickup'])->utc() : $earliest->addDays(7),
            seats: (int) ($d['seats'] ?? 1),
            perPage: $perPage,
        );
    }
}

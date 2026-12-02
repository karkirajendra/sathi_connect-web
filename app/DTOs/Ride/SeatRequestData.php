<?php

declare(strict_types=1);

namespace App\DTOs\Ride;

use Carbon\CarbonImmutable;

final readonly class SeatRequestData
{
    public function __construct(
        public int $pickupStopId,
        public int $dropoffStopId,
        public CarbonImmutable $pickupFrom,
        public CarbonImmutable $pickupTo,
        public ?string $message,
    ) {}

    /** @param array<string, mixed> $d */
    public static function fromArray(array $d): self
    {
        return new self(
            pickupStopId: (int) $d['pickup_ride_stop_id'],
            dropoffStopId: (int) $d['dropoff_ride_stop_id'],
            pickupFrom: CarbonImmutable::parse($d['requested_pickup_from'])->utc(),
            pickupTo: CarbonImmutable::parse($d['requested_pickup_to'])->utc(),
            message: filled($d['message'] ?? null) ? (string) $d['message'] : null,
        );
    }
}

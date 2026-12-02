<?php

declare(strict_types=1);

namespace App\DTOs\Ride;

use Carbon\CarbonImmutable;

final readonly class RideStopData
{
    public function __construct(public int $locationId, public CarbonImmutable $estimatedAt) {}

    /**
     * @param  list<array{location_id: int|string, estimated_at: string}>  $rows
     * @return list<self> travel order as submitted (position = index)
     */
    public static function listFromArray(array $rows): array
    {
        return array_map(static fn (array $r): self => new self((int) $r['location_id'], CarbonImmutable::parse($r['estimated_at'])->utc()), array_values($rows));
    }
}

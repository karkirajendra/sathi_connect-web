<?php

declare(strict_types=1);

namespace App\DTOs\Activity;

use Carbon\CarbonImmutable;

final readonly class ItineraryStopData
{
    public function __construct(public int $locationId, public ?CarbonImmutable $plannedAt, public ?string $notes) {}

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<self> in submitted order (= position)
     */
    public static function listFromArray(array $rows): array
    {
        return array_map(static fn (array $r): self => new self(
            (int) $r['location_id'],
            filled($r['planned_at'] ?? null) ? CarbonImmutable::parse($r['planned_at'])->utc() : null,
            filled($r['notes'] ?? null) ? (string) $r['notes'] : null,
        ), array_values($rows));
    }
}

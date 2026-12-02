<?php

declare(strict_types=1);

namespace App\DTOs\User;

use Carbon\CarbonImmutable;

/** One private availability window, already normalised to UTC. */
final readonly class AvailabilityIntervalData
{
    public function __construct(public CarbonImmutable $startsAt, public CarbonImmutable $endsAt) {}

    /**
     * @param  list<array{starts_at: string, ends_at: string}>  $rows
     * @return list<self> sorted by start
     */
    public static function listFromArray(array $rows): array
    {
        $intervals = array_map(static fn (array $row): self => new self(
            CarbonImmutable::parse($row['starts_at'])->utc(),
            CarbonImmutable::parse($row['ends_at'])->utc(),
        ), $rows);

        usort($intervals, static fn (self $a, self $b): int => $a->startsAt <=> $b->startsAt);

        return $intervals;
    }
}

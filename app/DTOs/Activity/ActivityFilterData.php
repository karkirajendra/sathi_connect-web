<?php

declare(strict_types=1);

namespace App\DTOs\Activity;

use Carbon\CarbonImmutable;

final readonly class ActivityFilterData
{
    public function __construct(
        public ?int $categoryId,
        public ?string $kind,
        public ?int $locationId,
        public ?CarbonImmutable $from,
        public ?CarbonImmutable $to,
        public ?int $budgetMaxMinor,
        public ?string $search,
        public int $perPage,
        /** @var list<int> */
        public array $locationIds = [],
        public string $sort = 'soonest',
    ) {}

    /** @param array<string, mixed> $d */
    public static function fromArray(array $d, int $perPage): self
    {
        return new self(
            categoryId: isset($d['category_id']) ? (int) $d['category_id'] : null,
            kind: $d['kind'] ?? null,
            locationId: isset($d['location_id']) ? (int) $d['location_id'] : null,
            from: filled($d['from'] ?? null) ? CarbonImmutable::parse($d['from'])->utc() : null,
            to: filled($d['to'] ?? null) ? CarbonImmutable::parse($d['to'])->utc() : null,
            budgetMaxMinor: isset($d['budget_max_minor']) ? (int) $d['budget_max_minor'] : null,
            search: filled($d['q'] ?? null) ? trim((string) $d['q']) : null,
            perPage: $perPage,
            locationIds: array_values(array_unique(array_map('intval', (array) ($d['location_ids'] ?? [])))),
            sort: (string) ($d['sort'] ?? 'soonest'),
        );
    }
}

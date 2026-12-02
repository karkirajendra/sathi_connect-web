<?php

declare(strict_types=1);

namespace App\DTOs\User;

final readonly class PeopleFilterData
{
    public function __construct(
        public ?string $search,
        public ?int $locationId,
        public ?int $categoryId,
        public ?int $interestId,
        public int $perPage,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, int $perPage): self
    {
        $int = static fn (string $k): ?int => isset($data[$k]) ? (int) $data[$k] : null;

        return new self(
            search: filled($data['q'] ?? null) ? trim((string) $data['q']) : null,
            locationId: $int('location_id'),
            categoryId: $int('category_id'),
            interestId: $int('interest_id'),
            perPage: $perPage,
        );
    }
}

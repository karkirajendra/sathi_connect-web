<?php

declare(strict_types=1);

namespace App\DTOs\Catalog;

final readonly class LocationFilterData
{
    public function __construct(
        public ?string $search,
        public ?string $district,
        public int $perPage,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, int $perPage): self
    {
        return new self(
            search: filled($data['q'] ?? null) ? trim((string) $data['q']) : null,
            district: filled($data['district'] ?? null) ? (string) $data['district'] : null,
            perPage: $perPage,
        );
    }
}

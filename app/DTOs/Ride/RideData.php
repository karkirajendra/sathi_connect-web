<?php

declare(strict_types=1);

namespace App\DTOs\Ride;

/** Ride aggregate input (create = all keys; PATCH = present keys only). */
final readonly class RideData
{
    /** @param list<RideStopData>|null $stops null = route unchanged */
    public function __construct(
        public ?string $title,
        public ?string $description,
        public ?string $vehicleType,
        public ?int $passengerSeats,
        public ?string $notes,
        public bool $notesPresent,
        public ?int $categoryId,
        public ?array $stops,
    ) {}

    /** @param array<string, mixed> $d */
    public static function fromArray(array $d): self
    {
        return new self(
            title: $d['title'] ?? null,
            description: $d['description'] ?? null,
            vehicleType: $d['vehicle_type'] ?? null,
            passengerSeats: isset($d['passenger_seats']) ? (int) $d['passenger_seats'] : null,
            notes: $d['notes'] ?? null,
            notesPresent: array_key_exists('notes', $d),
            categoryId: isset($d['category_id']) ? (int) $d['category_id'] : null,
            stops: array_key_exists('stops', $d) ? RideStopData::listFromArray($d['stops']) : null,
        );
    }
}

<?php

declare(strict_types=1);

namespace App\DTOs\Ride;

use App\Models\Ride\Ride;

/** Ride aggregate input (create = all keys; PATCH = present keys only). */
final readonly class RideData
{
    /**
     * @param  list<RideStopData>|null  $stops  null = route unchanged
     * @param  array<string, mixed>  $options  present ride options only (see Ride::OPTIONS)
     */
    public function __construct(
        public ?string $title,
        public ?string $description,
        public ?string $vehicleType,
        public ?int $passengerSeats,
        public ?string $notes,
        public bool $notesPresent,
        public ?int $categoryId,
        public ?array $stops,
        public array $options = [],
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
            options: array_map(
                static fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v,
                array_intersect_key($d, array_flip(Ride::OPTIONS)),
            ),
        );
    }
}

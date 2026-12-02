<?php

declare(strict_types=1);

namespace App\DTOs\Activity;

use Carbon\CarbonImmutable;

/** Local/trip activity fields. Times are normalised to UTC here (security checklist S12). */
final readonly class ActivityData
{
    /** @param list<int>|null $interestIds null = unchanged (PATCH) */
    public function __construct(
        public array $fields,
        public ?array $interestIds,
    ) {}

    /** @param array<string, mixed> $data validated input */
    public static function fromArray(array $data): self
    {
        $map = [
            'category_id' => 'activity_category_id',
            'title' => 'title',
            'description' => 'description',
            'meeting_location_id' => 'meeting_location_id',
            'destination_location_id' => 'destination_location_id',
            'capacity' => 'capacity',
            'estimated_cost_minor' => 'estimated_cost_minor',
            'experience_required' => 'experience_required',
        ];

        $fields = [];
        foreach ($map as $input => $column) {
            if (array_key_exists($input, $data)) {
                $fields[$column] = $data[$input];
            }
        }
        foreach (['starts_at', 'ends_at'] as $time) {
            if (array_key_exists($time, $data)) {
                $fields[$time] = CarbonImmutable::parse($data[$time])->utc();
            }
        }

        return new self(
            fields: $fields,
            interestIds: array_key_exists('interest_ids', $data) ? array_values(array_map('intval', $data['interest_ids'] ?? [])) : null,
        );
    }
}

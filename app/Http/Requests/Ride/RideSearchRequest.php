<?php

declare(strict_types=1);

namespace App\Http\Requests\Ride;

use App\DTOs\Ride\RideSearchData;
use App\Enums\Ride\Luggage;
use App\Services\Matching\NearbyLocations;
use App\Support\Http\Pagination;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ride search: start and end as a meeting point (`*_location_id`) or a map
 * point (`*_lat` + `*_lng`), a walking radius, sort and ride-option filters.
 */
final class RideSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $point = static fn (string $side): array => [
            "{$side}_location_id" => ["required_without_all:{$side}_lat,{$side}_lng", 'nullable', 'integer'],
            "{$side}_lat" => ["required_with:{$side}_lng", 'nullable', 'numeric', 'between:-90,90'],
            "{$side}_lng" => ["required_with:{$side}_lat", 'nullable', 'numeric', 'between:-180,180'],
        ];

        return $point('pickup') + $point('dropoff') + [
            'earliest_pickup' => ['nullable', 'date'],
            'latest_pickup' => ['nullable', 'date', 'after_or_equal:earliest_pickup'],
            'seats' => ['nullable', 'integer', 'min:1', 'max:6'],
            'radius_km' => ['nullable', 'numeric', 'min:0.2', 'max:10'],
            'sort' => ['nullable', Rule::in(RideSearchData::SORTS)],
            'instant' => ['nullable', 'boolean'],
            'pets' => ['nullable', 'boolean'],
            'no_smoking' => ['nullable', 'boolean'],
            'quiet' => ['nullable', 'boolean'],
            'luggage' => ['nullable', Rule::enum(Luggage::class)],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX],
        ];
    }

    public function after(): array
    {
        return [function ($validator): void {
            $d = $this->all();
            if (isset($d['pickup_location_id'], $d['dropoff_location_id']) && ! isset($d['pickup_lat'], $d['dropoff_lat'])
                && (int) $d['pickup_location_id'] === (int) $d['dropoff_location_id']) {
                $validator->errors()->add('dropoff_location_id', 'Pick a drop-off different from the pickup.');
            }
        }];
    }

    public function toDto(): RideSearchData
    {
        return RideSearchData::fromArray($this->validated(), Pagination::perPage($this), app(NearbyLocations::class));
    }
}

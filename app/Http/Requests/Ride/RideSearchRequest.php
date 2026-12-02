<?php

declare(strict_types=1);

namespace App\Http\Requests\Ride;

use App\DTOs\Ride\RideSearchData;
use App\Support\Http\Pagination;
use Illuminate\Foundation\Http\FormRequest;

final class RideSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'pickup_location_id' => ['required', 'integer'],
            'dropoff_location_id' => ['required', 'integer', 'different:pickup_location_id'],
            'earliest_pickup' => ['nullable', 'date'],
            'latest_pickup' => ['nullable', 'date', 'after_or_equal:earliest_pickup'],
            'seats' => ['nullable', 'integer', 'min:1', 'max:6'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX],
        ];
    }

    public function toDto(): RideSearchData
    {
        return RideSearchData::fromArray($this->validated(), Pagination::perPage($this));
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\Ride;

use App\DTOs\Ride\RideData;
use App\Enums\Catalog\CategoryKind;
use App\Enums\Ride\Luggage;
use App\Enums\Ride\VehicleType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /rides and PATCH /rides/{ride}. Free planned carpools only:
 * contribution must be 0 (no payments, no commission). 2–10 ordered stops at
 * distinct public locations with strictly increasing estimated times.
 */
final class RideRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $req = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'category_id' => ['sometimes', 'integer', Rule::exists('activity_categories', 'id')->where('is_active', true)->where('kind', CategoryKind::Ride->value)],
            'title' => [$req, 'string', 'min:3', 'max:150'],
            'description' => [$req, 'string', 'min:10', 'max:5000'],
            'vehicle_type' => [$req, Rule::enum(VehicleType::class)],
            'passenger_seats' => [$req, 'integer', 'min:1', 'max:6'],
            'contribution_minor' => ['sometimes', 'integer', 'in:0'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:300'],
            'instant_booking' => ['sometimes', 'boolean'],
            'vehicle_model' => ['sometimes', 'nullable', 'string', 'max:60'],
            'vehicle_colour' => ['sometimes', 'nullable', 'string', 'max:30'],
            'plate_suffix' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9]{2,4}$/'],
            'smoking_allowed' => ['sometimes', 'boolean'],
            'pets_allowed' => ['sometimes', 'boolean'],
            'luggage' => ['sometimes', Rule::enum(Luggage::class)],
            'quiet_ride' => ['sometimes', 'boolean'],
            'stops' => [$req, 'array', 'min:2', 'max:10'],
            'stops.*.location_id' => ['required', 'integer', 'distinct', Rule::exists('locations', 'id')->where('is_active', true)],
            'stops.*.estimated_at' => ['required', 'date', 'after:now', 'before:+1 year'],
        ] + ($this->routeIs('user.rides.series.store') ? [
            // Repeating ride: the stops above are the first trip; weekdays + last date repeat it.
            'repeat' => ['required', 'array'],
            'repeat.weekdays' => ['required', 'array', 'min:1', 'max:7'],
            'repeat.weekdays.*' => ['integer', 'between:1,7', 'distinct'],
            'repeat.until' => ['required', 'date_format:Y-m-d'],
        ] : []);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'contribution_minor.in' => 'Rides are free planned carpools; cost sharing is not enabled.',
            'stops.*.location_id.distinct' => 'A route cannot visit the same stop twice.',
            'plate_suffix.regex' => 'Enter only the last 2–4 digits of the number plate.',
        ];
    }

    public function toDto(): RideData
    {
        return RideData::fromArray($this->validated());
    }
}

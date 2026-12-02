<?php

declare(strict_types=1);

namespace App\Http\Requests\Ride;

use App\DTOs\Ride\SeatRequestData;
use Illuminate\Foundation\Http\FormRequest;

final class SeatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'pickup_ride_stop_id' => ['required', 'integer'],
            'dropoff_ride_stop_id' => ['required', 'integer', 'different:pickup_ride_stop_id'],
            'requested_pickup_from' => ['required', 'date'],
            'requested_pickup_to' => ['required', 'date', 'after_or_equal:requested_pickup_from'],
            'message' => ['nullable', 'string', 'max:300'],
        ];
    }

    public function toDto(): SeatRequestData
    {
        return SeatRequestData::fromArray($this->validated());
    }
}

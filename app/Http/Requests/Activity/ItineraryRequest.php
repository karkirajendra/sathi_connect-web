<?php

declare(strict_types=1);

namespace App\Http\Requests\Activity;

use App\DTOs\Activity\ItineraryStopData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ItineraryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'stops' => ['present', 'array', 'max:10'],
            'stops.*.location_id' => ['required', 'integer', Rule::exists('locations', 'id')->where('is_active', true)],
            'stops.*.planned_at' => ['nullable', 'date'],
            'stops.*.notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return list<ItineraryStopData> */
    public function toDto(): array
    {
        return ItineraryStopData::listFromArray($this->validated('stops'));
    }
}

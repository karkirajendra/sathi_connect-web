<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use App\DTOs\User\AvailabilityIntervalData;
use Illuminate\Foundation\Http\FormRequest;

/**
 * PUT /profile/availability — up to 30 future windows, ISO 8601 with offset,
 * each 15 min–12 h, within 60 days. Overlap is checked by the service.
 */
final class ReplaceAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'intervals' => ['present', 'array', 'max:30'],
            'intervals.*.starts_at' => ['required', 'date', 'after:now', 'before:+60 days'],
            'intervals.*.ends_at' => ['required', 'date', 'after:intervals.*.starts_at'],
        ];
    }

    /** @return list<AvailabilityIntervalData> */
    public function toDto(): array
    {
        return AvailabilityIntervalData::listFromArray($this->validated('intervals'));
    }
}

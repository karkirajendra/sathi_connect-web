<?php

declare(strict_types=1);

namespace App\Http\Requests\Activity;

use App\DTOs\Activity\ActivityFilterData;
use App\Support\Http\Pagination;
use Illuminate\Foundation\Http\FormRequest;

final class ActivityFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'category_id' => ['nullable', 'integer'],
            'kind' => ['nullable', 'in:local,trip'],
            'location_id' => ['nullable', 'integer'],
            // "Near me": public meeting-point ids chosen on the device; raw coordinates never reach the server.
            'location_ids' => ['nullable', 'array', 'max:50'],
            'location_ids.*' => ['integer', 'min:1'],
            'sort' => ['nullable', 'in:soonest,newest,cost_low,cost_high'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'budget_max_minor' => ['nullable', 'integer', 'min:0'],
            'q' => ['nullable', 'string', 'min:2', 'max:80'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX],
        ];
    }

    public function toDto(): ActivityFilterData
    {
        return ActivityFilterData::fromArray($this->validated(), Pagination::perPage($this));
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\Activity;

use App\DTOs\Activity\ActivityData;
use App\Enums\Activity\ExperienceLevel;
use App\Enums\Catalog\CategoryKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /activities (create) and PATCH /activities/{id} (partial). Only
 * local/trip categories here; rides use /rides. Ownership, status and
 * lifecycle timestamps are never accepted from input.
 */
final class ActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $req = $creating ? 'required' : 'sometimes';
        $activeLocation = Rule::exists('locations', 'id')->where('is_active', true);

        return [
            'category_id' => [$req, 'integer', Rule::exists('activity_categories', 'id')->where('is_active', true)
                ->whereIn('kind', [CategoryKind::Local->value, CategoryKind::Trip->value])],
            'title' => [$req, 'string', 'min:3', 'max:150'],
            'description' => [$req, 'string', 'min:10', 'max:5000'],
            'meeting_location_id' => [$req, 'integer', $activeLocation],
            'destination_location_id' => ['sometimes', 'nullable', 'integer', $activeLocation],
            'starts_at' => [$req, 'date', 'after:now', 'before:+1 year'],
            'ends_at' => [$req, 'date', 'after:starts_at'],
            'capacity' => [$req, 'integer', 'min:2', 'max:30'],
            'estimated_cost_minor' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000'],
            'experience_required' => ['sometimes', 'nullable', Rule::enum(ExperienceLevel::class)],
            'interest_ids' => ['sometimes', 'array', 'max:10'],
            'interest_ids.*' => ['integer', 'distinct', Rule::exists('interests', 'id')->where('is_active', true)],
        ];
    }

    public function toDto(): ActivityData
    {
        return ActivityData::fromArray($this->validated());
    }
}

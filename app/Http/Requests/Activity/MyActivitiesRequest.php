<?php

declare(strict_types=1);

namespace App\Http\Requests\Activity;

use App\Enums\Activity\ActivityStatus;
use App\Support\Http\Pagination;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class MyActivitiesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'role' => ['nullable', 'in:host,participant'],
            'status' => ['nullable', Rule::enum(ActivityStatus::class)],
            'kind' => ['nullable', 'in:local,trip,ride'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX],
        ];
    }
}

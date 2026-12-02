<?php

declare(strict_types=1);

namespace App\Http\Requests\Matching;

use App\Support\Http\Pagination;
use Illuminate\Foundation\Http\FormRequest;

final class ActivityRecommendationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['nullable', 'in:local,trip'],
            'category_id' => ['nullable', 'integer'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX],
        ];
    }
}

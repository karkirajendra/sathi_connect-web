<?php

declare(strict_types=1);

namespace App\Http\Requests\Public;

use App\DTOs\Catalog\LocationFilterData;
use App\Support\Http\Pagination;
use Illuminate\Foundation\Http\FormRequest;

final class LocationSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:80'],
            'district' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX],
        ];
    }

    public function toDto(): LocationFilterData
    {
        return LocationFilterData::fromArray($this->validated(), Pagination::perPage($this));
    }
}

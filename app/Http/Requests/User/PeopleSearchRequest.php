<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use App\DTOs\User\PeopleFilterData;
use App\Support\Http\Pagination;
use Illuminate\Foundation\Http\FormRequest;

final class PeopleSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'min:2', 'max:50'],
            'location_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'],
            'interest_id' => ['nullable', 'integer'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX],
        ];
    }

    public function toDto(): PeopleFilterData
    {
        return PeopleFilterData::fromArray($this->validated(), Pagination::perPage($this));
    }
}

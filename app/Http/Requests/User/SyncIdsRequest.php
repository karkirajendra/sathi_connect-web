<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** PUT /profile/interests and /profile/categories: replace the full set with ACTIVE catalog IDs. */
final class SyncIdsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        [$field, $table, $max] = $this->target();

        return [
            $field => ['present', 'array', 'max:'.$max],
            $field.'.*' => ['integer', 'distinct', Rule::exists($table, 'id')->where('is_active', true)],
        ];
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_values(array_map('intval', $this->validated($this->target()[0])));
    }

    /** @return array{0: string, 1: string, 2: int} */
    private function target(): array
    {
        return $this->routeIs('*.profile.categories')
            ? ['category_ids', 'activity_categories', 10]
            : ['interest_ids', 'interests', 20];
    }
}

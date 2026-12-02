<?php

declare(strict_types=1);

namespace App\Http\Requests\Activity;

use App\Enums\Activity\JoinRequestStatus;
use App\Support\Http\Pagination;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class JoinRequestListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(JoinRequestStatus::class)],
            'direction' => ['nullable', 'in:incoming,outgoing'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX],
        ];
    }
}

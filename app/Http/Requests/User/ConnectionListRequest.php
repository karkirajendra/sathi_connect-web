<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use App\Enums\Social\ConnectionStatus;
use App\Support\Http\Pagination;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ConnectionListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(ConnectionStatus::class)],
            'direction' => ['nullable', 'in:incoming,outgoing'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX],
        ];
    }
}

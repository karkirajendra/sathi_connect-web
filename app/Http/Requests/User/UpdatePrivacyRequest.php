<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

final class UpdatePrivacyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'discovery_enabled' => ['sometimes', 'required', 'boolean'],
            'show_area' => ['sometimes', 'required', 'boolean'],
        ];
    }

    /** @return array{discovery_enabled?: bool, show_area?: bool} */
    public function settings(): array
    {
        return array_map(static fn (mixed $v): bool => (bool) $v, $this->validated());
    }
}

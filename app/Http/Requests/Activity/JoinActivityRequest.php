<?php

declare(strict_types=1);

namespace App\Http\Requests\Activity;

use Illuminate\Foundation\Http\FormRequest;

final class JoinActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['message' => ['nullable', 'string', 'max:300']];
    }

    public function message(): ?string
    {
        $m = $this->validated('message');

        return filled($m) ? (string) $m : null;
    }
}

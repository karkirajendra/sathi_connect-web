<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

final class ConfirmPasswordRequest extends AuthRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['password' => ['required', 'string', 'max:1024']];
    }

    public function password(): string
    {
        return (string) $this->validated('password');
    }
}

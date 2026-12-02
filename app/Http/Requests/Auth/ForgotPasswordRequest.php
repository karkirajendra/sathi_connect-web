<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

final class ForgotPasswordRequest extends AuthRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['email' => ['required', 'string', 'email:rfc', 'max:254']];
    }

    public function email(): string
    {
        return (string) $this->validated('email');
    }
}

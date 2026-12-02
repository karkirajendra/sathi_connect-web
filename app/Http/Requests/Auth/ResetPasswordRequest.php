<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\DTOs\Auth\ResetPasswordData;
use App\Support\Auth\PasswordRules;

final class ResetPasswordRequest extends AuthRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'password' => PasswordRules::new(),
        ];
    }

    public function toDto(): ResetPasswordData
    {
        return ResetPasswordData::fromArray($this->validated());
    }
}

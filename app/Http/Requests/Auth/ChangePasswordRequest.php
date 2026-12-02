<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\DTOs\Auth\ChangePasswordData;
use App\Support\Auth\PasswordRules;

final class ChangePasswordRequest extends AuthRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'max:1024'],
            'password' => [...PasswordRules::new(), 'different:current_password'],
        ];
    }

    public function toDto(): ChangePasswordData
    {
        return ChangePasswordData::fromArray($this->validated());
    }
}

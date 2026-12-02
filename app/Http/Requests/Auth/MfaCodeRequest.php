<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

/** A single fresh TOTP code (enrollment confirmation, step-up confirmation). */
final class MfaCodeRequest extends AuthRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['code' => ['required', 'string', 'digits:6']];
    }

    public function code(): string
    {
        return (string) $this->validated('code');
    }
}

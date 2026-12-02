<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\DTOs\Auth\ChangeEmailData;
use Illuminate\Validation\Rule;

final class ChangeEmailRequest extends AuthRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Unique within THIS portal's identity table only (same email may exist in the other).
            'email' => ['required', 'string', 'email:rfc', 'max:254', Rule::unique($this->identityTable(), 'email')],
            'password' => ['required', 'string', 'max:1024'],
        ];
    }

    public function toDto(): ChangeEmailData
    {
        return ChangeEmailData::fromArray($this->validated());
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\DTOs\Auth\RegisterUserData;
use App\Support\Auth\PasswordRules;
use App\Support\Validation\PhoneNumber;
use Illuminate\Validation\Rule;

/** Public-user registration only (there is no admin registration route). */
final class RegisterRequest extends AuthRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:80'],
            'middle_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9_.]+$/', Rule::unique('users', 'username')],
            'email' => ['required', 'string', 'email:rfc', 'max:254', Rule::unique('users', 'email')],
            'mobile' => PhoneNumber::rules(),
            'password' => PasswordRules::new(),
            'adult_confirmation' => ['accepted'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'adult_confirmation.accepted' => 'SathiConnect is for adults (18+) only.',
            'username.regex' => 'Use lowercase letters, numbers, dots and underscores only.',
            'mobile.regex' => 'Enter a Nepali mobile number, e.g. 98XXXXXXXX.',
        ];
    }

    public function toDto(): RegisterUserData
    {
        return RegisterUserData::fromArray($this->validated());
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Auth;

use Closure;
use Illuminate\Validation\Rules\Password;

/**
 * Password policy (blueprint §12.2 item 7): at least 12 characters, with
 * passphrases allowed, and at most 72 BYTES because bcrypt silently ignores
 * anything beyond that. No composition rules; paste allowed. The
 * HaveIBeenPwned `uncompromised()` check is not enabled by default because it
 * calls an external service (k-anonymity), which needs supervisor approval.
 */
final class PasswordRules
{
    /** @return list<mixed> */
    public static function new(): array
    {
        return [
            'required',
            'string',
            'confirmed',
            Password::min((int) config('sathi.auth.password_min_length')),
            static function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('The password may not be longer than 72 bytes.');
                }
            },
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Validation;

/**
 * Nepali mobile numbers (the platform starts in Kathmandu Valley): 10 digits
 * starting 97/98/96, optionally prefixed +977. Stored normalized as +977XXXXXXXXXX.
 * Format check only — no SMS ownership verification is configured.
 */
final class PhoneNumber
{
    public const string REGEX = '/^(\+?977[- ]?)?9[678]\d{8}$/';

    public static function normalize(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $digits = preg_replace('/\D/', '', $value) ?? '';

        return '+977'.substr($digits, -10);
    }

    /** @return list<string> */
    public static function rules(bool $required = true): array
    {
        return [$required ? 'required' : 'nullable', 'string', 'max:20', 'regex:'.self::REGEX];
    }
}

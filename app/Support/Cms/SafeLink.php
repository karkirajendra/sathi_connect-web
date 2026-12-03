<?php

declare(strict_types=1);

namespace App\Support\Cms;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A CMS button/menu link: either a same-site path ("/app/explore") or an
 * absolute https URL. Rejects javascript:/data: schemes, protocol-relative
 * "//host" links and whitespace.
 */
final class SafeLink implements ValidationRule
{
    public function __construct(private readonly bool $allowInternal = true, private readonly bool $allowExternal = true) {}

    public static function isInternal(string $value): bool
    {
        return (bool) preg_match('#^/(?!/)[^\s\\\\]*$#', $value);
    }

    public static function isExternal(string $value): bool
    {
        return str_starts_with(strtolower($value), 'https://')
            && filter_var($value, FILTER_VALIDATE_URL) !== false
            && ! preg_match('/\s/', $value);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || mb_strlen($value) > 500) {
            $fail('The :attribute must be a link of at most 500 characters.');

            return;
        }
        $ok = ($this->allowInternal && self::isInternal($value)) || ($this->allowExternal && self::isExternal($value));
        if (! $ok) {
            $fail(match (true) {
                $this->allowInternal && $this->allowExternal => 'The :attribute must be a site path starting with "/" or an https:// link.',
                $this->allowInternal => 'The :attribute must be a site path starting with "/".',
                default => 'The :attribute must be an https:// link.',
            });
        }
    }
}

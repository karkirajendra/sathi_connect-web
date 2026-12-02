<?php

declare(strict_types=1);

namespace App\Enums\Auth;

use App\Models\AdminUser\AdminUser;
use App\Models\User\User;
use Illuminate\Http\Request;
use LogicException;

/**
 * The two identity portals. Every auth decision is made against an explicit
 * portal: never `auth()->check()` on an implicit default guard.
 */
enum Portal: string
{
    case User = 'user';
    case Admin = 'admin';

    public const string REQUEST_ATTRIBUTE = 'sathi.portal';

    public function guard(): string
    {
        return match ($this) {
            self::User => 'web',
            self::Admin => 'admin',
        };
    }

    public function broker(): string
    {
        return match ($this) {
            self::User => 'users',
            self::Admin => 'admins',
        };
    }

    /** @return class-string<User|AdminUser> */
    public function model(): string
    {
        return match ($this) {
            self::User => User::class,
            self::Admin => AdminUser::class,
        };
    }

    public function other(): self
    {
        return $this === self::User ? self::Admin : self::User;
    }

    public function mfaMandatory(): bool
    {
        return $this === self::Admin;
    }

    public function baseUrl(): string
    {
        return rtrim((string) config("sathi.portals.{$this->value}.url"), '/');
    }

    public function host(): string
    {
        return (string) parse_url($this->baseUrl(), PHP_URL_HOST);
    }

    /** Absolute URL on this portal's own origin (email links never use the request host). */
    public function url(string $path): string
    {
        return $this->baseUrl().'/'.ltrim($path, '/');
    }

    public function owns(object $identity): bool
    {
        return $identity instanceof ($this->model());
    }

    public static function fromRequest(Request $request): self
    {
        $portal = $request->attributes->get(self::REQUEST_ATTRIBUTE);

        if (! $portal instanceof self) {
            throw new LogicException('Route is missing the `portal:{user|admin}` middleware.');
        }

        return $portal;
    }

    public static function forIdentity(object $identity): self
    {
        return $identity instanceof AdminUser ? self::Admin : self::User;
    }
}

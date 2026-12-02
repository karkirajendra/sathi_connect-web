<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * Identity/security column behaviour shared by the two SEPARATE identity
 * models (User\User and AdminUser\AdminUser). Sharing code does not merge the
 * identities: each model keeps its own table, guard, provider and broker.
 *
 * Adapted from the consultancy AdminUser (full-name accessor) with the audit
 * fixes recorded in docs/reuse-register.md: credentials/MFA columns are never
 * mass assignable, always hidden, encrypted at rest and hashed.
 */
trait HasAuthIdentity
{
    public function initializeHasAuthIdentity(): void
    {
        $this->hidden = array_values(array_unique([
            ...$this->hidden,
            'password',
            'remember_token',
            'mfa_secret_code',
            'mfa_recovery_codes',
            'last_mfa_counter',
            'auth_version',
        ]));

        $this->mergeCasts([
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_mfa_enabled' => 'boolean',
            'mfa_secret_code' => 'encrypted',
            'mfa_recovery_codes' => 'encrypted:array',
            'mfa_confirmed_at' => 'datetime',
            'last_mfa_counter' => 'integer',
            'password_changed_at' => 'datetime',
            'auth_version' => 'integer',
            'last_login_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ]);
    }

    /** Emails are trimmed and lower-cased before persistence (UQ per table). */
    protected function email(): Attribute
    {
        return Attribute::make(set: static fn (?string $value): ?string => $value === null ? null : mb_strtolower(trim($value)));
    }

    /** Usernames are trimmed and lower-cased before persistence (UQ per table). */
    protected function username(): Attribute
    {
        return Attribute::make(set: static fn (?string $value): ?string => $value === null ? null : mb_strtolower(trim($value)));
    }

    protected function fullName(): Attribute
    {
        return Attribute::make(get: fn (): string => implode(' ', array_filter(
            [$this->first_name, $this->middle_name, $this->last_name],
            static fn (?string $part): bool => filled($part),
        )));
    }

    public function isActiveAccount(): bool
    {
        return $this->is_active && ! $this->trashed();
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\Auth\Portal;
use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\User\User;
use Illuminate\Support\Facades\Hash;

/**
 * Step-up confirmation for sensitive operations: a short-lived "recent
 * password" and "recent MFA" marker in the session (blueprint §12.2).
 */
final class ReauthService
{
    public function __construct(
        private readonly AuthSessionService $sessions,
        private readonly MfaService $mfa,
    ) {}

    public function confirmPassword(Portal $portal, User|AdminUser $identity, #[\SensitiveParameter] string $password): void
    {
        $this->assertPassword($identity, $password);
        $this->sessions->markPasswordConfirmed($portal);
    }

    public function confirmMfa(Portal $portal, User|AdminUser $identity, #[\SensitiveParameter] string $code): void
    {
        if (! $identity->is_mfa_enabled) {
            throw ApiException::conflict('Two-factor authentication is not enabled.', 'MFA_NOT_ENABLED');
        }

        if (! $this->mfa->verifyTotp($identity, $code)) {
            throw ApiException::invalid('code', 'The code is invalid.', 'MFA_CODE_INVALID');
        }

        $this->sessions->markMfaConfirmed($portal);
    }

    public function assertPassword(User|AdminUser $identity, #[\SensitiveParameter] string $password, string $field = 'password'): void
    {
        if (! Hash::check($password, (string) $identity->password)) {
            throw ApiException::invalid($field, 'The password is incorrect.', 'PASSWORD_INCORRECT');
        }
    }

    public function requireRecentPassword(Portal $portal): void
    {
        if (! $this->sessions->hasRecentPassword($portal)) {
            throw ApiException::reauthRequired('password');
        }
    }

    /** Required only when the account has MFA (always true for admins). */
    public function requireRecentMfaIfEnabled(Portal $portal, User|AdminUser $identity): void
    {
        if ($identity->is_mfa_enabled && ! $this->sessions->hasRecentMfa($portal)) {
            throw ApiException::reauthRequired('two-factor');
        }
    }
}

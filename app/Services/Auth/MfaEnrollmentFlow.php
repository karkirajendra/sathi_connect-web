<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\Auth\NextAction;
use App\Enums\Auth\Portal;
use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\User\User;
use App\Notifications\Auth\SecurityAlertNotification;

/**
 * Who may enroll (blueprint §12.2 item 4):
 *  - a newly provisioned ADMIN in the pending `enroll` stage (first factor
 *    passed, no guard login yet) — enrollment then completes the login;
 *  - a fully authenticated USER with a recent password confirmation.
 */
final class MfaEnrollmentFlow
{
    public function __construct(
        private readonly AuthSessionService $sessions,
        private readonly ReauthService $reauth,
        private readonly MfaService $mfa,
    ) {}

    /** @return array{secret: string, otpauth_url: string, qr_svg: string} */
    public function start(Portal $portal): array
    {
        [$identity] = $this->resolve($portal);

        return $this->mfa->startEnrollment($portal, $identity);
    }

    /** @return array{0: NextAction, 1: User|AdminUser, 2: list<string>} */
    public function confirm(Portal $portal, string $code): array
    {
        [$identity, $pending] = $this->resolve($portal);

        $codes = $this->mfa->confirmEnrollment($portal, $identity, $code);
        $identity->notify(new SecurityAlertNotification('mfa_enabled'));

        if ($pending) {
            $this->sessions->completeLogin($portal, $identity);
            $this->sessions->markMfaConfirmed($portal);

            return [$identity->hasVerifiedEmail() ? NextAction::Authenticated : NextAction::VerifyEmail, $identity, $codes];
        }

        // Enabling MFA signs out every other session of this account.
        $this->sessions->revokeAllSessions($identity);
        $this->sessions->renewCurrent($portal, $identity);
        $this->sessions->markMfaConfirmed($portal);

        return [NextAction::Authenticated, $identity, $codes];
    }

    /** @return array{0: User|AdminUser, 1: bool} identity, is pending enrollment */
    private function resolve(Portal $portal): array
    {
        $pending = $this->sessions->pendingIdentity($portal, 'enroll');
        if ($pending !== null) {
            return [$pending, true];
        }

        if ($portal->mfaMandatory()) {
            // Admins without MFA can only be in the pending stage; enrolled admins cannot re-enroll.
            [$identity] = $this->sessions->authenticated($portal);
            throw $identity === null
                ? ApiException::unauthenticated('MFA_ENROLLMENT_EXPIRED', 'Sign in again.')
                : ApiException::conflict('Two-factor authentication is already enabled.', 'MFA_ALREADY_ENABLED');
        }

        [$identity, $failure] = $this->sessions->authenticated($portal);
        if ($identity === null) {
            throw ApiException::unauthenticated((string) $failure);
        }

        $this->reauth->requireRecentPassword($portal);

        return [$identity, false];
    }
}

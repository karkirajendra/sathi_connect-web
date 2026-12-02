<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\DTOs\Auth\LoginData;
use App\DTOs\Auth\MfaChallengeData;
use App\Enums\Auth\NextAction;
use App\Enums\Auth\Portal;
use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\User\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * First factor and second factor (blueprint §12.2 items 2–3, 6).
 *
 * Password success alone never logs in an MFA account: it creates a
 * short-lived, attempt-limited pending state. `last_login_at` is written only
 * on full authentication.
 */
final class LoginService
{
    /** Real hash of a random value: equalises timing when the account does not exist. */
    private static ?string $dummyHash = null;

    public function __construct(
        private readonly AuthSessionService $sessions,
        private readonly MfaService $mfa,
        private readonly AuditLogger $audit,
    ) {}

    public function attempt(Portal $portal, LoginData $data): NextAction
    {
        if ($this->sessions->otherPortalIsAuthenticated($portal)) {
            throw ApiException::conflict('Sign out of the other portal first.', 'OTHER_PORTAL_ACTIVE');
        }

        /** @var User|AdminUser|null $identity */
        $identity = $portal->model()::query()->where('email', $data->email)->first();

        if ($identity === null) {
            // Same hashing cost as a real check, so response time does not reveal registered emails.
            Hash::check($data->password, self::$dummyHash ??= Hash::make(bin2hex(random_bytes(16))));
        }

        $valid = $identity !== null && Hash::check($data->password, (string) $identity->password);

        $allowed = $valid
            && $identity->isActiveAccount()
            && ($portal !== Portal::Admin || $identity->hasVerifiedEmail());

        if (! $allowed) {
            $this->audit->record($portal->value.'.login_failed');

            throw ApiException::authFailed();
        }

        if (Hash::needsRehash((string) $identity->password)) {
            $identity->forceFill(['password' => $data->password])->saveQuietly();
        }

        if ($identity->is_mfa_enabled) {
            $this->sessions->beginPending($portal, $identity, 'challenge');

            return NextAction::MfaChallenge;
        }

        if ($portal->mfaMandatory()) {
            $this->sessions->beginPending($portal, $identity, 'enroll');

            return NextAction::MfaEnroll;
        }

        $this->sessions->completeLogin($portal, $identity);

        return $this->postLoginAction($identity);
    }

    public function completeChallenge(Portal $portal, MfaChallengeData $data): NextAction
    {
        $identity = $this->sessions->pendingIdentity($portal, 'challenge');

        if ($identity === null) {
            throw ApiException::unauthenticated('MFA_CHALLENGE_EXPIRED', 'Sign in again.');
        }

        $ok = $data->code !== null
            ? $this->mfa->verifyTotp($identity, $data->code)
            : $this->mfa->consumeRecoveryCode($identity, (string) $data->recoveryCode);

        if (! $ok) {
            $this->sessions->recordFailedPendingAttempt();
            $this->audit->record($portal->value.'.mfa_failed', $identity, $identity);

            throw ApiException::invalid($data->code !== null ? 'code' : 'recovery_code', 'The code is invalid.', 'MFA_CODE_INVALID');
        }

        $this->sessions->completeLogin($portal, $identity);

        return $this->postLoginAction($identity);
    }

    public function cancelPending(): void
    {
        $this->sessions->clearPending();
    }

    public function logout(Portal $portal): void
    {
        $identity = Auth::guard($portal->guard())->user();

        if ($identity instanceof User || $identity instanceof AdminUser) {
            $this->audit->record($portal->value.'.logout', $identity, $identity);
        }

        $this->sessions->logout();
    }

    private function postLoginAction(User|AdminUser $identity): NextAction
    {
        return $identity->hasVerifiedEmail() ? NextAction::Authenticated : NextAction::VerifyEmail;
    }
}

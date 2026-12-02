<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\DTOs\Auth\ChangeEmailData;
use App\Enums\Auth\Portal;
use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\User\User;
use App\Notifications\Auth\SecurityAlertNotification;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Email verification and email change (blueprint §12.2 items 1, 9).
 * Verification proves mailbox control only, never identity.
 */
final class EmailVerificationService
{
    public function __construct(
        private readonly AuthSessionService $sessions,
        private readonly ReauthService $reauth,
        private readonly AuditLogger $audit,
    ) {}

    public function resend(User|AdminUser $identity): void
    {
        if ($identity->hasVerifiedEmail()) {
            throw ApiException::conflict('Email address already verified.', 'EMAIL_ALREADY_VERIFIED');
        }

        $identity->sendEmailVerificationNotification();
    }

    /**
     * Link must belong to the signed-in identity of the same portal; an
     * arbitrary target ID is never accepted.
     */
    public function verify(User|AdminUser $identity, int $id, string $hash): void
    {
        if ((int) $identity->getKey() !== $id || ! hash_equals(sha1((string) $identity->getEmailForVerification()), $hash)) {
            throw ApiException::forbidden('This verification link is not valid for the signed-in account.');
        }

        if (! $identity->hasVerifiedEmail()) {
            $identity->markEmailAsVerified();
            $this->audit->record(Portal::forIdentity($identity)->value.'.email.verified', $identity, $identity);
        }
    }

    public function change(Portal $portal, User|AdminUser $identity, ChangeEmailData $data): void
    {
        $this->reauth->assertPassword($identity, $data->password);
        $this->reauth->requireRecentMfaIfEnabled($portal, $identity);

        $oldEmail = (string) $identity->email;

        DB::transaction(function () use ($portal, $identity, $data): void {
            $identity->forceFill(['email' => $data->newEmail, 'email_verified_at' => null])->save();
            $this->sessions->revokeAllSessions($identity);
            $this->audit->record($portal->value.'.email.changed', $identity, $identity);
        });

        $this->sessions->renewCurrent($portal, $identity);
        $identity->sendEmailVerificationNotification();
        Notification::route('mail', $oldEmail)->notify(new SecurityAlertNotification('email_changed'));
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\DTOs\Auth\ChangePasswordData;
use App\DTOs\Auth\ResetPasswordData;
use App\Enums\Auth\Portal;
use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\User\User;
use App\Notifications\Auth\SecurityAlertNotification;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

/**
 * Change / forgot / reset password on the portal's OWN broker and table
 * (blueprint §12.2 item 8). Every credential change revokes other sessions.
 */
final class PasswordService
{
    public function __construct(
        private readonly AuthSessionService $sessions,
        private readonly ReauthService $reauth,
        private readonly AuditLogger $audit,
    ) {}

    public function change(Portal $portal, User|AdminUser $identity, ChangePasswordData $data): void
    {
        $this->reauth->assertPassword($identity, $data->currentPassword, 'current_password');
        $this->reauth->requireRecentMfaIfEnabled($portal, $identity);

        DB::transaction(function () use ($identity, $data): void {
            $identity->forceFill(['password' => $data->newPassword, 'password_changed_at' => now()]
                + ($identity instanceof User ? ['password_must_change' => false] : []))->save();
            $this->sessions->revokeAllSessions($identity);
            $this->audit->record(Portal::forIdentity($identity)->value.'.password.changed', $identity, $identity);
            $identity->notify(new SecurityAlertNotification('password_changed'));
        });

        // This session re-authenticated just now; keep it, on a fresh ID.
        $this->sessions->renewCurrent($portal, $identity);
    }

    /** Always neutral to the caller: never reveals whether the email exists. */
    public function sendResetLink(Portal $portal, string $email): void
    {
        Password::broker($portal->broker())->sendResetLink(
            ['email' => $email],
            static function (User|AdminUser $identity, #[\SensitiveParameter] string $token): void {
                if ($identity->isActiveAccount()) {
                    $identity->sendPasswordResetNotification($token);
                }
            },
        );
    }

    public function reset(Portal $portal, ResetPasswordData $data): void
    {
        $status = Password::broker($portal->broker())->reset(
            $data->credentials(),
            function (User|AdminUser $identity, #[\SensitiveParameter] string $password) use ($portal): void {
                if (! $identity->isActiveAccount()) {
                    throw ApiException::invalid('email', 'This password reset link is invalid or has expired.', 'RESET_INVALID');
                }

                DB::transaction(function () use ($identity, $password, $portal): void {
                    $identity->forceFill([
                        'password' => $password,
                        'password_changed_at' => now(),
                        // Using an emailed one-time token proves mailbox control:
                        // trusted verification for invited administrators.
                        'email_verified_at' => $identity->email_verified_at ?? ($portal === Portal::Admin ? now() : null),
                    ] + ($identity instanceof User ? ['password_must_change' => false] : []))->save();

                    // Reset never disables MFA; it revokes every existing session.
                    $this->sessions->revokeAllSessions($identity);
                    $this->audit->record($portal->value.'.password.reset', $identity, $identity);
                    $identity->notify(new SecurityAlertNotification('password_reset'));
                });
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ApiException::invalid('email', 'This password reset link is invalid or has expired.', 'RESET_INVALID');
        }
    }
}

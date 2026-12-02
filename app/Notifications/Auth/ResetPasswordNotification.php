<?php

declare(strict_types=1);

namespace App\Notifications\Auth;

use App\Enums\Auth\Portal;
use App\Models\AdminUser\AdminUser;
use App\Models\User\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Password reset (or admin invitation) link for the correct portal and broker.
 * The token is single-use and expires per broker config (users 60 min,
 * admins 30 min).
 */
final class ResetPasswordNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        #[\SensitiveParameter] public readonly string $token,
        public readonly bool $invitation = false,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User|AdminUser $notifiable): MailMessage
    {
        $portal = Portal::forIdentity($notifiable);
        $minutes = (int) config("auth.passwords.{$portal->broker()}.expire");

        $mail = (new MailMessage)->subject($this->invitation ? 'Your SathiConnect staff account' : 'Reset your SathiConnect password');

        $mail = $this->invitation
            ? $mail->line('A SathiConnect administrator account was created for you. Set your password, then enrol two-factor authentication on first sign-in.')
            : $mail->line('We received a request to reset your password.');

        return $mail
            ->action($this->invitation ? 'Set password' : 'Reset password', self::urlFor($notifiable, $this->token))
            ->line("This link expires in {$minutes} minutes and can be used once.")
            ->line('If you did not request this, no action is needed.');
    }

    public static function urlFor(User|AdminUser $identity, #[\SensitiveParameter] string $token): string
    {
        $portal = Portal::forIdentity($identity);
        $prefix = $portal === Portal::Admin ? 'admin/' : '';

        return $portal->url($prefix.'reset-password/'.$token.'?'.http_build_query(['email' => $identity->getEmailForPasswordReset()]));
    }
}

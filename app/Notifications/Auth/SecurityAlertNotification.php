<?php

declare(strict_types=1);

namespace App\Notifications\Auth;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Account security notice (password changed/reset, email changed, MFA changes). */
final class SecurityAlertNotification extends Notification implements ShouldQueue
{
    use Queueable;

    private const array MESSAGES = [
        'password_changed' => 'Your SathiConnect password was changed and your other sessions were signed out.',
        'password_reset' => 'Your SathiConnect password was reset and all sessions were signed out.',
        'email_changed' => 'The email address on your SathiConnect account was changed. This address will no longer receive account messages.',
        'mfa_enabled' => 'Two-factor authentication was enabled on your SathiConnect account.',
        'mfa_disabled' => 'Two-factor authentication was disabled on your SathiConnect account.',
    ];

    public function __construct(public readonly string $event)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('SathiConnect security notice')
            ->line(self::MESSAGES[$this->event] ?? 'A security setting on your SathiConnect account changed.')
            ->line('If this was not you, reset your password immediately and contact support.');
    }
}

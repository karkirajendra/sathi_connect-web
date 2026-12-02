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
use Illuminate\Support\Facades\URL;

/**
 * Expiring signed verification link on the identity's OWN portal origin. The
 * signature covers the relative path; the host comes from configuration,
 * never from the request (no Host-header link poisoning).
 */
final class VerifyEmailNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User|AdminUser $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Verify your SathiConnect email address')
            ->line('Confirm this address to finish setting up your account.')
            ->action('Verify email address', self::urlFor($notifiable))
            ->line('Email verification confirms the mailbox only; it is not identity verification.')
            ->line('If you did not create this account, you can ignore this message.');
    }

    public static function urlFor(User|AdminUser $identity): string
    {
        $portal = Portal::forIdentity($identity);

        $path = URL::temporarySignedRoute(
            $portal->value.'.verification.verify',
            now()->addMinutes((int) config('sathi.auth.email_verification_ttl_minutes')),
            ['id' => $identity->getKey(), 'hash' => sha1((string) $identity->getEmailForVerification())],
            absolute: false,
        );

        return $portal->url($path);
    }
}

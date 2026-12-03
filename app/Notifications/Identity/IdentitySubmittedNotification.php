<?php

declare(strict_types=1);

namespace App\Notifications\Identity;

use App\Enums\Auth\Portal;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued to staff with `identity.review` after a submission commits. Carries
 * only the case id and the member's username — never document data.
 */
final class IdentitySubmittedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $verificationId, public readonly string $username)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Identity verification waiting for review')
            ->line("@{$this->username} submitted identity documents for verification.")
            ->action('Review in the admin portal', Portal::Admin->url('/identity-verifications/'.$this->verificationId))
            ->line('Documents are visible only inside the admin portal; every view is audited.');
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['type' => 'identity.submitted', 'verification_id' => $this->verificationId, 'username' => $this->username];
    }
}

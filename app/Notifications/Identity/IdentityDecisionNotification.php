<?php

declare(strict_types=1);

namespace App\Notifications\Identity;

use App\Enums\Auth\Portal;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a member the outcome of their identity review. No reviewer identity. */
final class IdentityDecisionNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly bool $approved, public readonly ?string $reason = null)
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
        $mail = (new MailMessage)->subject($this->approved ? 'Your SathiConnect account is verified' : 'Your identity verification needs attention');

        return $this->approved
            ? $mail->line('Your identity documents were approved. You can now host activities, offer rides, join plans and message people.')
                ->action('Open SathiConnect', Portal::User->url('/app/dashboard'))
            : $mail->line('We could not approve your identity verification.')
                ->line('Reason: '.$this->reason)
                ->action('Submit again', Portal::User->url('/app/verification'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return array_filter([
            'type' => $this->approved ? 'identity.approved' : 'identity.rejected',
            'reason' => $this->approved ? null : $this->reason,
        ], static fn ($v) => $v !== null);
    }
}

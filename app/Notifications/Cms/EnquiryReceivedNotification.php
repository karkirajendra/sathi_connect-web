<?php

declare(strict_types=1);

namespace App\Notifications\Cms;

use App\Enums\Auth\Portal;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Queued to `cms.manage` staff. Carries the id and subject only — the message is read in the admin portal. */
final class EnquiryReceivedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $enquiryId, public readonly string $subject)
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
            ->subject('New contact enquiry')
            ->line('A new enquiry arrived through the website contact form: “'.$this->subject.'”.')
            ->action('Open in the admin portal', Portal::Admin->url('/cms/enquiries?open='.$this->enquiryId));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['type' => 'cms.enquiry_received', 'enquiry_id' => $this->enquiryId, 'subject' => $this->subject];
    }
}

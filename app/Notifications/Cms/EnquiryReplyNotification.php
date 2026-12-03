<?php

declare(strict_types=1);

namespace App\Notifications\Cms;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Staff reply to a contact enquiry, mailed to the address the enquirer gave (on-demand notifiable). */
final class EnquiryReplyNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $name, public readonly string $subject, public readonly string $reply)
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
        $mail = (new MailMessage)
            ->subject('Re: '.$this->subject)
            ->greeting('Hello '.$this->name.',');
        foreach (preg_split('/\R{2,}/', $this->reply) ?: [] as $paragraph) {
            $mail->line($paragraph);
        }

        return $mail->salutation('— '.config('app.name').' team');
    }
}

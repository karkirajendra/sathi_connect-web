<?php

declare(strict_types=1);

namespace App\Notifications\Digest;

use App\Enums\Auth\Portal;
use App\Services\Notification\WeeklyDigest;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Symfony\Component\Mime\Email;

/** The opt-in weekly email. Content is built by WeeklyDigest; this only formats it. */
final class WeeklyDigestNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array<string, mixed> $digest */
    public function __construct(public readonly array $digest, public readonly string $unsubscribeUrl)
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
        $d = $this->digest;
        $mail = (new MailMessage)
            ->subject($d['upcoming'] !== [] ? 'Your week on SathiConnect: '.count($d['upcoming']).' coming up' : 'Your week on SathiConnect')
            ->greeting('Hello '.$notifiable->first_name.',');

        if ($d['upcoming'] !== []) {
            $mail->line('**Coming up in the next 7 days**');
            foreach ($d['upcoming'] as $u) {
                $mail->line('• ['.$this->esc($u['title']).']('.$u['url'].') — '.$this->when($u['starts_at']).($u['place'] !== '' ? ', '.$this->esc($u['place']) : '').($u['hosting'] ? ' (you\'re hosting)' : ''));
            }
        } else {
            $mail->line('Nothing on your calendar this week.');
        }

        if ($d['pending_requests'] > 0) {
            $n = $d['pending_requests'];
            $mail->line("**{$n} ".($n === 1 ? 'request is' : 'requests are').' waiting for your answer** on plans you host.');
        }
        if ($d['unread'] > 0) {
            $mail->line("You have {$d['unread']} unread ".($d['unread'] === 1 ? 'notification' : 'notifications').'.');
        }

        if ($d['suggestions'] !== []) {
            $mail->line('**You might like**');
            foreach ($d['suggestions'] as $s) {
                $mail->line('• ['.$this->esc($s['title']).']('.$s['url'].') — '.$this->when($s['starts_at']).($s['reason'] ? ' · '.$this->esc($s['reason']) : ''));
            }
        }

        return $mail
            ->action('Open SathiConnect', Portal::User->url('/app/dashboard'))
            ->line('You get this because you turned on the weekly email. [Turn it off]('.$this->unsubscribeUrl.') or change it in your notification settings.')
            ->salutation('— '.config('app.name'))
            // RFC 2369 header so mail apps can show their own "unsubscribe" button.
            ->withSymfonyMessage(function (Email $message): void {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$this->unsubscribeUrl.'>');
            });
    }

    private function when(string $iso): string
    {
        return CarbonImmutable::parse($iso)->setTimezone((string) config('app.display_timezone', 'Asia/Kathmandu'))->format('D j M, g:i A');
    }

    /** Titles are member-written: keep them from turning into Markdown links or formatting. */
    private function esc(string $text): string
    {
        return addcslashes(strip_tags($text), '[]()*_`#<>\\');
    }
}

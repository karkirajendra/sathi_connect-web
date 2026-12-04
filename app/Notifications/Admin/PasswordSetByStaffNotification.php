<?php

declare(strict_types=1);

namespace App\Notifications\Admin;

use App\Enums\Auth\Portal;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a member that staff set a new password for them, or created their
 * account (`$newAccount`), and gives them the temporary password. Deliberately NOT
 * queued: a queued notification would store the password in the jobs table.
 */
final class PasswordSetByStaffNotification extends Notification
{
    public function __construct(
        #[\SensitiveParameter] private readonly string $password,
        private readonly bool $newAccount = false,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = new MailMessage;
        if ($this->newAccount) {
            $mail->subject('Your SathiConnect account is ready')
                ->greeting('Hello '.$notifiable->first_name.',')
                ->line('Our team created a SathiConnect account for you with the username **'.$notifiable->username.'**.');
        } else {
            $mail->subject('Your SathiConnect password was changed by our team')
                ->greeting('Hello '.$notifiable->first_name.',')
                ->line('Our support team set a new password for your account. You have been signed out on every device.');
        }

        return $mail->line('Your temporary password is:')
            ->line('**'.$this->password.'**')
            ->line('Sign in with it, and you will be asked to choose your own password straight away.')
            ->action('Sign in', Portal::User->url('/login'))
            ->line('If you did not ask for this, reply to this email or contact us from the website.')
            ->salutation('— '.config('app.name').' team');
    }

    /** Keep the password out of any array/debug representation. */
    public function toArray(object $notifiable): array
    {
        return ['type' => $this->newAccount ? 'account_created_by_staff' : 'password_set_by_staff'];
    }
}

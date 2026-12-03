<?php

declare(strict_types=1);

namespace App\Notifications\Chat;

use App\Services\Notification\NotificationPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Minimal, after-commit in-app signal; message content is fetched via ChatAccess. */
final class NewMessageNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $conversationId, public readonly int $messageId)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        // Members choose per category (see NotificationPreferences); essential types always pass.
        return app(NotificationPreferences::class)->allowsInApp((int) $notifiable->getKey(), 'message.created') ? ['database'] : [];
    }

    /** @return array<string, int|string> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'message.created',
            'conversation_id' => $this->conversationId,
            'message_id' => $this->messageId,
        ];
    }
}

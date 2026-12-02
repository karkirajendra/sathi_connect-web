<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\Notification\NotificationCreated;
use App\Models\User\User;
use Illuminate\Notifications\Events\NotificationSent;

/** After a database notification is stored for a PUBLIC user, signal their private channel. */
final class BroadcastNewUserNotification
{
    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'database' || ! $event->notifiable instanceof User || $event->response === null) {
            return;
        }

        event(new NotificationCreated(
            (int) $event->notifiable->id,
            (string) $event->response->id,
            (string) ($event->response->data['type'] ?? 'notification'),
        ));
    }
}

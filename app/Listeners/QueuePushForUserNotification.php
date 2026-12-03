<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Jobs\SendPushNotification;
use App\Models\Push\PushSubscription;
use App\Models\User\User;
use Illuminate\Notifications\Events\NotificationSent;

/** After a database notification is stored for a member with push turned on, queue a browser push. */
final class QueuePushForUserNotification
{
    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'database' || ! $event->notifiable instanceof User || $event->response === null) {
            return;
        }
        if (! PushSubscription::query()->where('user_id', $event->notifiable->id)->exists()) {
            return; // most members: no job at all
        }

        SendPushNotification::dispatch((int) $event->notifiable->id, (string) $event->response->id);
    }
}

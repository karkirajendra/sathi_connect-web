<?php

declare(strict_types=1);

namespace App\Notifications\Social;

use App\Models\Social\Connection;
use App\Models\User\User;
use App\Services\Notification\NotificationPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * In-app notification with a minimal payload: event, connection ID and the
 * actor's public handle only (no email, no message text).
 */
final class ConnectionNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $event, // requested | accepted
        public readonly int $connectionId,
        public readonly int $actorId,
        public readonly string $actorUsername,
    ) {
        $this->afterCommit();
    }

    public static function make(string $event, Connection $connection, User $actor): self
    {
        return new self($event, (int) $connection->id, (int) $actor->id, (string) $actor->username);
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        // Members choose per category (see NotificationPreferences); essential types always pass.
        return app(NotificationPreferences::class)->allowsInApp((int) $notifiable->getKey(), 'connection.'.$this->event) ? ['database'] : [];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'connection.'.$this->event,
            'connection_id' => $this->connectionId,
            'actor' => ['id' => $this->actorId, 'username' => $this->actorUsername],
        ];
    }
}

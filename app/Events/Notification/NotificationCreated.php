<?php

declare(strict_types=1);

namespace App\Events\Notification;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** "You have a new notification" signal: ID + type only; content via GET /notifications. */
final class NotificationCreated implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly int $userId,
        public readonly string $notificationId,
        public readonly string $notificationType,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('user.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'notification.created';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['type' => 'notification.created', 'notification_id' => $this->notificationId, 'notification_type' => $this->notificationType];
    }
}

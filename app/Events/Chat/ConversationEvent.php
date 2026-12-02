<?php

declare(strict_types=1);

namespace App\Events\Chat;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Queue\SerializesModels;

/**
 * Minimal per-recipient chat signal (blueprint §20): type + IDs only, never
 * a message body. Dispatched after commit; recipients already filtered for
 * current membership and blocks by ChatService. Clients re-fetch over HTTP,
 * where authorisation is checked again.
 */
final class ConversationEvent implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use SerializesModels;

    /** @param list<int> $recipientIds */
    public function __construct(
        public readonly string $type, // message.created | message.deleted
        public readonly int $conversationId,
        public readonly int $messageId,
        public readonly array $recipientIds,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return array_map(static fn (int $id) => new PrivateChannel('user.'.$id), $this->recipientIds);
    }

    public function broadcastAs(): string
    {
        return $this->type;
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['type' => $this->type, 'conversation_id' => $this->conversationId, 'message_id' => $this->messageId];
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Chat;

use App\Enums\Chat\ConversationKind;
use App\Models\Chat\Conversation;
use App\Models\Chat\ConversationMember;
use App\Models\Social\Connection;

/**
 * Direct-chat membership follows the connection (blueprint §7): opened on
 * mutual acceptance, closed on disconnect/block. Reopening starts a NEW access
 * window (joined_at reset), so history from before the break stays hidden.
 * Callers must already hold the connection lock (transaction).
 */
final class DirectConversationService
{
    public function open(Connection $connection): Conversation
    {
        $conversation = Conversation::query()->where('connection_id', $connection->id)->lockForUpdate()->first()
            ?? Conversation::query()->forceCreate(['kind' => ConversationKind::Direct, 'connection_id' => $connection->id]);

        $conversation->forceFill(['closed_at' => null])->save();

        foreach ([$connection->user_low_id, $connection->user_high_id] as $userId) {
            $member = ConversationMember::query()
                ->where('conversation_id', $conversation->id)->where('user_id', $userId)->lockForUpdate()->first();

            if ($member === null) {
                ConversationMember::query()->forceCreate([
                    'conversation_id' => $conversation->id, 'user_id' => $userId, 'joined_at' => now(),
                ]);
            } elseif ($member->left_at !== null) {
                $member->forceFill(['joined_at' => now(), 'left_at' => null])->save();
            }
        }

        return $conversation;
    }

    public function close(Connection $connection): void
    {
        $conversation = Conversation::query()->where('connection_id', $connection->id)->lockForUpdate()->first();

        if ($conversation === null) {
            return;
        }

        $conversation->forceFill(['closed_at' => now()])->save();
        ConversationMember::query()->where('conversation_id', $conversation->id)->whereNull('left_at')->update(['left_at' => now()]);
    }
}

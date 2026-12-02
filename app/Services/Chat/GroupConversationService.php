<?php

declare(strict_types=1);

namespace App\Services\Chat;

use App\Enums\Chat\ConversationKind;
use App\Models\Activity\Activity;
use App\Models\Chat\Conversation;
use App\Models\Chat\ConversationMember;

/**
 * Activity group-chat membership mirrors accepted membership (blueprint §7):
 * created on publication with the host; accepted participants join with a
 * new access window; leaving/removal revokes access immediately; cancellation
 * closes the chat. Callers hold the activity lock (last in lock order).
 */
final class GroupConversationService
{
    public function ensureFor(Activity $activity): Conversation
    {
        $conversation = Conversation::query()->where('activity_id', $activity->id)->lockForUpdate()->first()
            ?? Conversation::query()->forceCreate(['kind' => ConversationKind::Activity, 'activity_id' => $activity->id]);

        $this->join($conversation, (int) $activity->host_user_id);

        return $conversation;
    }

    public function addMember(Activity $activity, int $userId): void
    {
        $this->join($this->ensureFor($activity), $userId);
    }

    public function removeMember(Activity $activity, int $userId): void
    {
        $conversation = Conversation::query()->where('activity_id', $activity->id)->lockForUpdate()->first();

        if ($conversation !== null) {
            ConversationMember::query()->where('conversation_id', $conversation->id)
                ->where('user_id', $userId)->whereNull('left_at')->update(['left_at' => now()]);
        }
    }

    public function close(Activity $activity): void
    {
        Conversation::query()->where('activity_id', $activity->id)->whereNull('closed_at')->update(['closed_at' => now()]);
    }

    private function join(Conversation $conversation, int $userId): void
    {
        $member = ConversationMember::query()->where('conversation_id', $conversation->id)->where('user_id', $userId)->lockForUpdate()->first();

        if ($member === null) {
            ConversationMember::query()->forceCreate(['conversation_id' => $conversation->id, 'user_id' => $userId, 'joined_at' => now()]);
        } elseif ($member->left_at !== null) {
            $member->forceFill(['joined_at' => now(), 'left_at' => null])->save();
        }
    }
}

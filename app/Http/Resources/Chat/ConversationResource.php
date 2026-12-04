<?php

declare(strict_types=1);

namespace App\Http\Resources\Chat;

use App\Http\Resources\User\UserSummaryResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/** Conversation summary row from ChatService::conversationsFor(). */
final class ConversationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $c = $this->resource['conversation'];
        $last = $this->resource['last_message'];

        return [
            'id' => $c->id,
            'kind' => $c->kind->value,
            'title' => $this->resource['title'],
            // Direct chats: who you are talking to (name, username, photo) so the
            // list can show their picture and link to their profile.
            'peer' => ($peer = $this->resource['peer'] ?? null) ? (new UserSummaryResource($peer))->toArray($request) : null,
            'activity_id' => $c->activity_id,
            'connection_id' => $c->connection_id,
            'writable' => $this->resource['writable'],
            'unread_count' => $this->resource['unread'],
            'joined_at' => $this->resource['member']->joined_at->toIso8601ZuluString(),
            'last_read_message_id' => $this->resource['member']->last_read_message_id,
            'last_message' => $last ? [
                'id' => $last->id,
                'preview' => Str::limit((string) $last->getAttribute('body'), 80),
                'is_own' => (int) $last->sender_user_id === (int) $request->user()->getKey(),
                'created_at' => $last->created_at->toIso8601ZuluString(),
            ] : null,
        ];
    }
}

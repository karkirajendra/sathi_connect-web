<?php

declare(strict_types=1);

namespace App\Services\Chat;

use App\DTOs\Chat\SendMessageData;
use App\Enums\Chat\ConversationKind;
use App\Events\Chat\ConversationEvent;
use App\Exceptions\ApiException;
use App\Models\Chat\Conversation;
use App\Models\Chat\ConversationMember;
use App\Models\Chat\Message;
use App\Models\User\User;
use App\Notifications\Chat\NewMessageNotification;
use App\Services\Social\UserEligibility;
use App\Support\Database\Tx;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Messaging (blueprint §20). Persist first, then signal recipients after
 * commit with IDs only. Retries with the same client UUID never duplicate.
 */
final class ChatService
{
    public function __construct(private readonly ChatAccess $access) {}

    /**
     * Own open conversations with a permitted preview and unread count.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function conversationsFor(User $user): Collection
    {
        $memberships = ConversationMember::query()->where('user_id', $user->id)->whereNull('left_at')
            ->whereHas('conversation', fn ($c) => $c->whereNull('closed_at'))
            ->with(['conversation.activity', 'conversation.connection.userLow', 'conversation.connection.userHigh'])
            ->get();

        $eligible = UserEligibility::canParticipate($user);

        // One aggregate per conversation (latest visible id + unread count, same
        // visibility rules as history), then all latest messages in one query.
        $stats = $memberships->mapWithKeys(fn (ConversationMember $m) => [$m->id => $this->access->visibleMessages($user, $m)
            ->selectRaw('max(messages.id) as last_id')
            ->selectRaw('coalesce(sum(case when messages.sender_user_id <> ? and messages.id > ? then 1 else 0 end), 0) as unread', [$user->id, (int) $m->last_read_message_id])
            ->toBase()->first()]);
        $lastIds = $stats->pluck('last_id')->filter()->map(fn ($id) => (int) $id)->values()->all();
        $latest = $lastIds === [] ? collect() : Message::query()->whereIn('id', $lastIds)->get()->keyBy('id');

        return $memberships->map(function (ConversationMember $m) use ($user, $eligible, $stats, $latest): array {
            $conversation = $m->conversation;
            $row = $stats->get($m->id);
            $last = $row?->last_id ? $latest->get((int) $row->last_id) : null;

            return [
                'conversation' => $conversation,
                'member' => $m,
                'last_message' => $last,
                'unread' => (int) ($row->unread ?? 0),
                'writable' => $this->access->writable($user, $conversation, $eligible),
                'title' => $this->title($user, $conversation),
                'peer' => $this->peer($user, $conversation),
                'sort' => $last?->id ?? 0,
            ];
        })->sortByDesc('sort')->values();
    }

    /** @return array{0: ConversationMember, 1: bool} */
    public function open(User $user, Conversation $conversation): array
    {
        return $this->access->forRead($user, $conversation);
    }

    /**
     * Cursor pagination INSIDE one conversation. A cursor id from another
     * conversation is rejected rather than silently crossing over.
     *
     * @return array{messages: Collection<int, Message>, next_before_id: int|null}
     */
    public function history(User $user, Conversation $conversation, ?int $beforeId, ?int $afterId, int $limit): array
    {
        [$member] = $this->access->forRead($user, $conversation);

        foreach (['before_id' => $beforeId, 'after_id' => $afterId] as $field => $cursor) {
            if ($cursor !== null && ! Message::withTrashed()->whereKey($cursor)->where('conversation_id', $conversation->id)->exists()) {
                throw ApiException::invalid($field, 'This cursor does not belong to this conversation.');
            }
        }

        $query = $this->access->visibleMessages($user, $member, withTrashed: true)->with('sender');

        if ($afterId !== null) {
            // Reconnect catch-up: everything newer than the last seen id, oldest first.
            $messages = $query->where('messages.id', '>', $afterId)->orderBy('messages.id')->limit($limit + 1)->get();
            $more = $messages->count() > $limit;

            return ['messages' => $messages->take($limit)->values(), 'next_before_id' => null, 'has_more_after' => $more];
        }

        $messages = $query->when($beforeId, fn ($q, int $id) => $q->where('messages.id', '<', $id))
            ->orderByDesc('messages.id')->limit($limit + 1)->get();
        $more = $messages->count() > $limit;
        $page = $messages->take($limit);

        return ['messages' => $page->reverse()->values(), 'next_before_id' => $more ? (int) $page->last()->id : null, 'has_more_after' => false];
    }

    /** @return array{0: Message, 1: bool} message, created (false = idempotent replay) */
    public function send(User $sender, Conversation $conversation, SendMessageData $data): array
    {
        $existing = Message::withTrashed()->where('sender_user_id', $sender->id)->where('client_message_id', $data->clientMessageId)->first();
        if ($existing !== null) {
            $existing = $this->assertSameConversation($existing, $conversation);
            // Idempotency must not become a way to read a stale message after
            // membership, account eligibility, or direct-connection access is revoked.
            $this->access->assertWritable($sender, $conversation);

            return [$existing, false];
        }

        try {
            $message = Tx::run(function () use ($sender, $conversation, $data): Message {
                $locked = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
                $this->access->assertWritable($sender, $locked);

                $message = Message::query()->forceCreate([
                    'conversation_id' => $locked->id,
                    'sender_user_id' => $sender->id,
                    'client_message_id' => $data->clientMessageId,
                    'body' => $data->body,
                ]);
                $locked->forceFill(['last_message_at' => $message->created_at])->save();

                // The sender has read their own message.
                ConversationMember::query()->where('conversation_id', $locked->id)->where('user_id', $sender->id)
                    ->update(['last_read_message_id' => $message->id]);

                $recipients = $this->access->recipients($locked, (int) $sender->id);
                event(new ConversationEvent('message.created', (int) $locked->id, (int) $message->id, $recipients));

                User::query()->whereKey($recipients)->get()->each(
                    fn (User $recipient) => $recipient->notify(new NewMessageNotification((int) $locked->id, (int) $message->id)),
                );

                return $message;
            });
        } catch (QueryException $e) {
            // Concurrent retry with the same UUID lost the unique race: return the winner.
            $winner = Message::withTrashed()->where('sender_user_id', $sender->id)->where('client_message_id', $data->clientMessageId)->first();
            if ($e->getCode() !== '23000' || $winner === null) {
                throw $e;
            }

            return [$this->assertSameConversation($winner, $conversation), false];
        }

        return [$message, true];
    }

    /** Monotonic read pointer; the message must be visible to this member. */
    public function markRead(User $user, Conversation $conversation, int $messageId): ConversationMember
    {
        [$member] = $this->access->forRead($user, $conversation);

        if (! $this->access->visibleMessages($user, $member)->whereKey($messageId)->exists()) {
            throw ApiException::invalid('message_id', 'This message is not in this conversation.');
        }

        ConversationMember::query()->whereKey($member->id)
            ->where(fn ($q) => $q->whereNull('last_read_message_id')->orWhere('last_read_message_id', '<', $messageId))
            ->update(['last_read_message_id' => $messageId]);

        return $member->refresh();
    }

    /** Own message, writable conversation: tombstone (row kept for moderation evidence). */
    public function deleteOwn(User $user, Conversation $conversation, Message $message): void
    {
        if ((int) $message->conversation_id !== (int) $conversation->id || (int) $message->sender_user_id !== (int) $user->id) {
            throw new ApiException('Resource not found.', 'NOT_FOUND', 404);
        }

        Tx::run(function () use ($user, $conversation, $message): void {
            $this->access->assertWritable($user, $conversation);
            $message->delete();
            event(new ConversationEvent('message.deleted', (int) $conversation->id, (int) $message->id, $this->access->recipients($conversation, (int) $user->id)));
        });
    }

    public function unreadCount(User $user, ConversationMember $member): int
    {
        return $this->access->visibleMessages($user, $member)
            ->where('messages.sender_user_id', '<>', $user->id)
            ->when($member->last_read_message_id, fn ($q, int $id) => $q->where('messages.id', '>', $id))
            ->count();
    }

    public function title(User $user, Conversation $conversation): string
    {
        if ($conversation->kind === ConversationKind::Activity) {
            return (string) $conversation->activity?->title;
        }

        $connection = $conversation->connection;
        $other = (int) $connection->user_low_id === (int) $user->id ? $connection->userHigh : $connection->userLow;

        return $other ? trim($other->first_name.' '.mb_substr((string) $other->last_name, 0, 1).'.') : 'Conversation';
    }

    /** The other person in a direct conversation (null for activity groups or a closed account). */
    public function peer(User $user, Conversation $conversation): ?User
    {
        if ($conversation->kind === ConversationKind::Activity || ! $conversation->connection) {
            return null;
        }
        $connection = $conversation->connection;

        return (int) $connection->user_low_id === (int) $user->id ? $connection->userHigh : $connection->userLow;
    }

    private function assertSameConversation(Message $message, Conversation $conversation): Message
    {
        if ((int) $message->conversation_id !== (int) $conversation->id) {
            throw ApiException::conflict('This client_message_id was already used for another conversation.', 'CLIENT_MESSAGE_ID_REUSED');
        }

        return $message;
    }

    public static function newClientId(): string
    {
        return (string) Str::uuid();
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Chat;

use App\Enums\Activity\ActivityStatus;
use App\Enums\Chat\ConversationKind;
use App\Enums\Social\ConnectionStatus;
use App\Exceptions\ApiException;
use App\Models\Chat\Conversation;
use App\Models\Chat\ConversationMember;
use App\Models\Chat\Message;
use App\Models\User\User;
use App\Services\Social\BlockGuard;
use App\Services\Social\UserEligibility;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\Response;

/**
 * Single authority for chat access (blueprint §7, §20), evaluated on EVERY
 * request from current database state — a stale WebSocket grants nothing.
 *
 *  - read:  current membership (left_at null) and conversation not closed
 *  - write: read + activity still published (completed = read-only) or the
 *           direct connection still accepted with no block, and the sender
 *           still eligible
 *  - visible messages: within the member's latest access window
 *           (created_at ≥ joined_at) and not from anyone blocked either way
 */
final class ChatAccess
{
    public function __construct(private readonly BlockGuard $blocks) {}

    /** @return array{0: ConversationMember, 1: bool} membership, writable */
    public function forRead(User $user, Conversation $conversation): array
    {
        $member = ConversationMember::query()->where('conversation_id', $conversation->id)
            ->where('user_id', $user->id)->whereNull('left_at')->first();

        if ($member === null) {
            throw new ApiException('Resource not found.', 'NOT_FOUND', Response::HTTP_NOT_FOUND);
        }
        if ($conversation->closed_at !== null) {
            throw ApiException::forbidden('This conversation is closed.', 'CONVERSATION_CLOSED');
        }

        return [$member, $this->writable($user, $conversation)];
    }

    public function assertWritable(User $user, Conversation $conversation): ConversationMember
    {
        [$member, $writable] = $this->forRead($user, $conversation);

        if (! $writable) {
            throw ApiException::forbidden('This conversation is read-only.', 'CONVERSATION_READ_ONLY');
        }

        return $member;
    }

    /**
     * @param  bool|null  $eligible  precomputed UserEligibility::canParticipate($user) when
     *                               checking many conversations for the same user in one request
     */
    public function writable(User $user, Conversation $conversation, ?bool $eligible = null): bool
    {
        if (! ($eligible ?? UserEligibility::canParticipate($user))) {
            return false;
        }

        if ($conversation->kind === ConversationKind::Activity) {
            // first() (not value()): value() returns the CAST enum in Laravel 13.
            // A relation eager-loaded in this request is reused instead of re-queried.
            $activity = $conversation->relationLoaded('activity') ? $conversation->activity : $conversation->activity()->first();

            return $activity?->status === ActivityStatus::Published;
        }

        $connection = $conversation->relationLoaded('connection') ? $conversation->connection : $conversation->connection()->first();

        return $connection !== null
            && $connection->status === ConnectionStatus::Accepted
            && ! $this->blocks->blockedEitherWay((int) $connection->user_low_id, (int) $connection->user_high_id);
    }

    /**
     * Messages the member may see.
     *
     * @return Builder<Message>
     */
    public function visibleMessages(User $user, ConversationMember $member, bool $withTrashed = false): Builder
    {
        $query = Message::query()->where('messages.conversation_id', $member->conversation_id)
            ->where('messages.created_at', '>=', $member->joined_at);

        if ($withTrashed) {
            $query->withTrashed();
        }

        return $query->whereNotExists(fn ($q) => $q->from('blocks')->where(fn ($w) => $w
            ->where(fn ($x) => $x->where('blocks.blocker_user_id', $user->id)->whereColumn('blocks.blocked_user_id', 'messages.sender_user_id'))
            ->orWhere(fn ($x) => $x->where('blocks.blocked_user_id', $user->id)->whereColumn('blocks.blocker_user_id', 'messages.sender_user_id'))));
    }

    /**
     * Current members who should receive a live signal about $senderId's
     * message: everyone else, minus anyone with a block either way.
     *
     * @return list<int>
     */
    public function recipients(Conversation $conversation, int $senderId): array
    {
        return ConversationMember::query()->where('conversation_id', $conversation->id)
            ->whereNull('left_at')->where('user_id', '<>', $senderId)->pluck('user_id')
            ->reject(fn (int $id) => $this->blocks->blockedEitherWay($id, $senderId))
            ->map(fn ($id) => (int) $id)->values()->all();
    }
}

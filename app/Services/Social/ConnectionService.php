<?php

declare(strict_types=1);

namespace App\Services\Social;

use App\Enums\Social\ConnectionStatus;
use App\Exceptions\ApiException;
use App\Models\Social\Block;
use App\Models\Social\Connection;
use App\Models\User\User;
use App\Notifications\Social\ConnectionNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Chat\DirectConversationService;
use App\Support\Database\Tx;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mutual connections (blueprint §15): canonical pair, explicit acceptance,
 * locked transitions in the global order (users asc → connection →
 * conversation), notifications after commit. A reciprocal request is never
 * treated as consent: the second person gets a 409 telling them to accept.
 */
final class ConnectionService
{
    public function __construct(
        private readonly BlockGuard $blocks,
        private readonly DirectConversationService $conversations,
        private readonly UserLocks $locks,
        private readonly AuditLogger $audit,
    ) {}

    /** @return LengthAwarePaginator<int, Connection> */
    public function listFor(User $user, ?string $status, ?string $direction, int $perPage): LengthAwarePaginator
    {
        return Connection::query()
            ->involving((int) $user->id)
            ->when($status, fn ($q, string $s) => $q->where('status', $s))
            ->when($direction === 'incoming', fn ($q) => $q->where('requested_by_user_id', '<>', $user->id))
            ->when($direction === 'outgoing', fn ($q) => $q->where('requested_by_user_id', $user->id))
            ->with(['userLow.profile.location', 'userHigh.profile.location'])
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->paginate($perPage)->withQueryString();
    }

    public function request(User $me, int $targetId): Connection
    {
        if ($targetId === (int) $me->id) {
            throw ApiException::invalid('target_user_id', 'You cannot connect with yourself.');
        }

        $connection = Tx::run(function () use ($me, $targetId): Connection {
            [$meLocked, $target] = $this->locks->lockPair((int) $me->id, $targetId);

            if ($target === null || ! UserEligibility::canParticipate($target)) {
                throw $this->hidden();
            }
            if ($this->blocks->blockedEitherWay((int) $me->id, $targetId)) {
                // Never reveal that the other person blocked you.
                throw Block::query()->where('blocker_user_id', $me->id)->where('blocked_user_id', $targetId)->exists()
                    ? ApiException::conflict('Unblock this person before connecting.', 'USER_BLOCKED')
                    : $this->hidden();
            }

            [$low, $high] = Connection::canonicalPair((int) $me->id, $targetId);
            $connection = Connection::query()->where('user_low_id', $low)->where('user_high_id', $high)->lockForUpdate()->first();

            if ($connection === null) {
                return Connection::query()->forceCreate([
                    'user_low_id' => $low, 'user_high_id' => $high,
                    'requested_by_user_id' => $me->id, 'status' => ConnectionStatus::Pending,
                ]);
            }

            match ($connection->status) {
                ConnectionStatus::Pending => throw (int) $connection->requested_by_user_id === (int) $me->id
                    ? ApiException::conflict('Your request is already pending.', 'CONNECTION_PENDING')
                    : ApiException::conflict('This person already sent you a request. Accept it instead.', 'CONNECTION_REQUEST_INCOMING'),
                ConnectionStatus::Accepted => throw ApiException::conflict('You are already connected.', 'ALREADY_CONNECTED'),
                default => null,
            };

            // Resubmission after rejected/cancelled/disconnected resets the same row.
            $connection->forceFill([
                'status' => ConnectionStatus::Pending, 'requested_by_user_id' => $me->id, 'responded_at' => null,
            ])->save();

            return $connection;
        });

        User::query()->find($targetId)?->notify(ConnectionNotification::make('requested', $connection, $me));

        return $connection;
    }

    public function accept(User $me, Connection $connection): Connection
    {
        $connection = $this->transition($me, $connection, function (Connection $c) use ($me): void {
            $this->assertRecipient($me, $c);
            $this->assertPending($c);

            $requester = User::query()->find($c->requested_by_user_id);
            if ($requester === null || ! UserEligibility::canParticipate($requester)) {
                throw ApiException::conflict('This request is no longer available.', 'CONNECTION_UNAVAILABLE');
            }
            if ($this->blocks->blockedEitherWay((int) $c->user_low_id, (int) $c->user_high_id)) {
                throw ApiException::conflict('This request is no longer available.', 'CONNECTION_UNAVAILABLE');
            }

            $c->forceFill(['status' => ConnectionStatus::Accepted, 'responded_at' => now()])->save();
            $this->conversations->open($c);
        });

        User::query()->find($connection->requested_by_user_id)?->notify(ConnectionNotification::make('accepted', $connection, $me));

        return $connection;
    }

    public function reject(User $me, Connection $connection): Connection
    {
        return $this->transition($me, $connection, function (Connection $c) use ($me): void {
            $this->assertRecipient($me, $c);
            $this->assertPending($c);
            $c->forceFill(['status' => ConnectionStatus::Rejected, 'responded_at' => now()])->save();
        });
    }

    public function cancel(User $me, Connection $connection): Connection
    {
        return $this->transition($me, $connection, function (Connection $c) use ($me): void {
            if ((int) $c->requested_by_user_id !== (int) $me->id) {
                throw ApiException::forbidden('Only the requester can cancel this request.');
            }
            $this->assertPending($c);
            $c->forceFill(['status' => ConnectionStatus::Cancelled, 'responded_at' => now()])->save();
        });
    }

    public function disconnect(User $me, Connection $connection): Connection
    {
        return $this->transition($me, $connection, function (Connection $c): void {
            if ($c->status !== ConnectionStatus::Accepted) {
                throw ApiException::conflict('You are not connected.', 'NOT_CONNECTED');
            }
            $c->forceFill(['status' => ConnectionStatus::Disconnected, 'responded_at' => now()])->save();
            $this->conversations->close($c);
        });
    }

    /**
     * Ends the relationship between two users (block, suspension, closure).
     * Caller holds both user locks inside a transaction.
     */
    public function endBetween(int $a, int $b): void
    {
        [$low, $high] = Connection::canonicalPair($a, $b);
        $connection = Connection::query()->where('user_low_id', $low)->where('user_high_id', $high)->lockForUpdate()->first();

        $this->end($connection);
    }

    /** Ends every pending/accepted connection of a user. Caller holds the user's lock. */
    public function endAllFor(User $user): void
    {
        Connection::query()->involving((int) $user->id)
            ->whereIn('status', [ConnectionStatus::Pending->value, ConnectionStatus::Accepted->value])
            ->lockForUpdate()->get()
            ->each(fn (Connection $c) => $this->end($c));
    }

    private function end(?Connection $connection): void
    {
        if ($connection === null) {
            return;
        }

        if ($connection->status === ConnectionStatus::Pending) {
            $connection->forceFill(['status' => ConnectionStatus::Cancelled, 'responded_at' => now()])->save();
        } elseif ($connection->status === ConnectionStatus::Accepted) {
            $connection->forceFill(['status' => ConnectionStatus::Disconnected, 'responded_at' => now()])->save();
            $this->conversations->close($connection);
        }
    }

    /** Locks users (asc) then the connection, re-reads state, applies $change. */
    private function transition(User $me, Connection $connection, \Closure $change): Connection
    {
        return Tx::run(function () use ($me, $connection, $change): Connection {
            $this->locks->lockPair((int) $connection->user_low_id, (int) $connection->user_high_id);
            $locked = Connection::query()->lockForUpdate()->findOrFail($connection->id);

            if (! in_array((int) $me->id, [(int) $locked->user_low_id, (int) $locked->user_high_id], true)) {
                throw $this->hidden();
            }

            $change($locked);
            $this->audit->record('user.connection.'.$locked->status->value, $me, $locked);

            return $locked;
        });
    }

    private function assertRecipient(User $me, Connection $c): void
    {
        if ((int) $c->requested_by_user_id === (int) $me->id) {
            throw ApiException::forbidden('Only the recipient can respond to this request.');
        }
    }

    private function assertPending(Connection $c): void
    {
        if ($c->status !== ConnectionStatus::Pending) {
            throw ApiException::conflict('This request is no longer pending.', 'CONNECTION_NOT_PENDING');
        }
    }

    private function hidden(): ApiException
    {
        return new ApiException('Resource not found.', 'NOT_FOUND', Response::HTTP_NOT_FOUND);
    }
}

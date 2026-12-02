<?php

declare(strict_types=1);

namespace App\Services\Social;

use App\Exceptions\ApiException;
use App\Models\Social\Block;
use App\Models\User\User;
use App\Services\Audit\AuditLogger;
use App\Support\Database\Tx;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocking (blueprint §7): server-side exclusion in both directions, ends any
 * pending/accepted connection and closes the direct chat. Unblocking deletes
 * the row but never restores the connection. History stays in audit_logs.
 * (Shared activity-group effects are applied by Phase 4/6 services.)
 */
final class BlockService
{
    public function __construct(
        private readonly UserLocks $locks,
        private readonly ConnectionService $connections,
        private readonly AuditLogger $audit,
    ) {}

    /** @return LengthAwarePaginator<int, Block> */
    public function listFor(User $user, int $perPage): LengthAwarePaginator
    {
        return Block::query()->where('blocker_user_id', $user->id)
            ->with('blocked')->orderByDesc('id')->paginate($perPage);
    }

    /** Idempotent: blocking an already blocked user returns the existing block. */
    public function block(User $me, int $targetId): Block
    {
        if ($targetId === (int) $me->id) {
            throw ApiException::invalid('target_user_id', 'You cannot block yourself.');
        }

        return Tx::run(function () use ($me, $targetId): Block {
            [, $target] = $this->locks->lockPair((int) $me->id, $targetId);

            if ($target === null) {
                throw new ApiException('Resource not found.', 'NOT_FOUND', Response::HTTP_NOT_FOUND);
            }

            $existing = Block::query()->where('blocker_user_id', $me->id)->where('blocked_user_id', $targetId)->first();
            if ($existing !== null) {
                return $existing;
            }

            $block = Block::query()->forceCreate(['blocker_user_id' => $me->id, 'blocked_user_id' => $targetId]);
            $this->connections->endBetween((int) $me->id, $targetId);
            $this->audit->record('user.blocked', $me, $target);

            return $block;
        });
    }

    public function unblock(User $me, int $targetId): void
    {
        Tx::run(function () use ($me, $targetId): void {
            $this->locks->lockPair((int) $me->id, $targetId);

            $deleted = Block::query()->where('blocker_user_id', $me->id)->where('blocked_user_id', $targetId)->delete();
            if ($deleted === 0) {
                throw new ApiException('Resource not found.', 'NOT_FOUND', Response::HTTP_NOT_FOUND);
            }

            $this->audit->record('user.unblocked', $me, User::query()->find($targetId));
        });
    }
}

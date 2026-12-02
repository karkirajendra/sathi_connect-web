<?php

declare(strict_types=1);

namespace App\Services\Social;

use App\Models\Social\Block;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Single source for "is there a block in either direction" (blueprint §7):
 * both directions exclude each other from discovery, requests and contact.
 */
final class BlockGuard
{
    public function blockedEitherWay(int $a, int $b): bool
    {
        return Block::query()->between($a, $b)->exists();
    }

    /**
     * Constrains a users query to people with no block either way with $viewerId.
     *
     * @param  Builder<User>  $query
     */
    public function excludeBlocked(Builder $query, int $viewerId, string $userIdColumn = 'users.id'): void
    {
        $query->whereNotExists(fn (QueryBuilder $q) => $q->from('blocks')
            ->where(fn (QueryBuilder $w) => $w
                ->where(fn (QueryBuilder $x) => $x->where('blocks.blocker_user_id', $viewerId)->whereColumn('blocks.blocked_user_id', $userIdColumn))
                ->orWhere(fn (QueryBuilder $x) => $x->where('blocks.blocked_user_id', $viewerId)->whereColumn('blocks.blocker_user_id', $userIdColumn))));
    }
}

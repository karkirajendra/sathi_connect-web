<?php

declare(strict_types=1);

namespace App\Services\Social;

use App\Models\User\User;
use Illuminate\Support\Collection;

/**
 * Global lock order, step 1 (blueprint §16.2): participating user rows in
 * ascending ID order. Must be called inside a transaction.
 */
final class UserLocks
{
    /**
     * @return array{0: User|null, 1: User|null} in the CALLER's order ($first, $second)
     */
    public function lockPair(int $first, int $second): array
    {
        $rows = User::query()->whereIn('id', [$first, $second])->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        return [$rows->get($first), $rows->get($second)];
    }

    /**
     * Locks any number of user rows in ascending ID order.
     *
     * @param  list<int>  $ids
     * @return Collection<int, User> keyed by id
     */
    public function lockMany(array $ids): Collection
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);

        return User::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    public function lock(int $id): ?User
    {
        return User::query()->whereKey($id)->lockForUpdate()->first();
    }
}

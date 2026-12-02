<?php

declare(strict_types=1);

namespace App\Services\User;

use App\DTOs\User\AvailabilityIntervalData;
use App\Exceptions\ApiException;
use App\Models\User\Availability;
use App\Models\User\User;
use App\Support\Database\Tx;
use Illuminate\Support\Collection;

/**
 * Private availability (blueprint §5): absolute UTC windows; the request
 * replaces all current/future windows atomically under a lock on the owning
 * user row, and windows may not overlap. Never exposed to other users.
 */
final class AvailabilityService
{
    private const int MIN_MINUTES = 15;

    private const int MAX_HOURS = 12;

    /** @return Collection<int, Availability> */
    public function upcoming(User $user): Collection
    {
        return $user->availabilities()->where('ends_at', '>', now())->orderBy('starts_at')->get();
    }

    /**
     * @param  list<AvailabilityIntervalData>  $intervals  sorted by start
     * @return Collection<int, Availability>
     */
    public function replace(User $user, array $intervals): Collection
    {
        $previousEnd = null;
        foreach ($intervals as $i => $interval) {
            $minutes = $interval->startsAt->diffInMinutes($interval->endsAt);
            if ($minutes < self::MIN_MINUTES || $minutes > self::MAX_HOURS * 60) {
                throw ApiException::invalid("intervals.{$i}", 'Each window must be between 15 minutes and 12 hours.');
            }
            if ($previousEnd !== null && $interval->startsAt < $previousEnd) {
                throw ApiException::invalid('intervals', 'Availability windows must not overlap.', 'AVAILABILITY_OVERLAP');
            }
            $previousEnd = $interval->endsAt;
        }

        Tx::run(function () use ($user, $intervals): void {
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            $user->availabilities()->where('ends_at', '>', now())->delete();

            foreach ($intervals as $interval) {
                $row = new Availability;
                $row->forceFill([
                    'user_id' => $user->getKey(),
                    'starts_at' => $interval->startsAt,
                    'ends_at' => $interval->endsAt,
                ])->save();
            }
        });

        return $this->upcoming($user);
    }
}

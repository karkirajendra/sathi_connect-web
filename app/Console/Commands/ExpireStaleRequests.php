<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\Activity\JoinRequestStatus;
use App\Enums\Ride\ReservationStatus;
use App\Models\Activity\JoinRequest;
use App\Models\Ride\RideReservation;
use App\Support\Database\Tx;
use Illuminate\Console\Command;

/**
 * Scheduled cleanup (blueprint §16.2): pending join/seat requests for
 * activities that have already started can never be accepted, so they are
 * cancelled. Nothing is deleted and no activity is marked completed.
 */
final class ExpireStaleRequests extends Command
{
    protected $signature = 'sathi:requests:expire-stale';

    protected $description = 'Cancel pending join and seat requests whose activity has already started';

    public function handle(): int
    {
        $count = Tx::run(function (): int {
            $stale = JoinRequest::query()->where('status', JoinRequestStatus::Pending->value)
                ->whereHas('activity', fn ($a) => $a->where('starts_at', '<=', now()));

            RideReservation::query()->whereIn('join_request_id', (clone $stale)->select('id'))
                ->where('status', ReservationStatus::Pending->value)
                ->update(['status' => ReservationStatus::Cancelled->value, 'cancelled_at' => now()]);

            return $stale->update(['status' => JoinRequestStatus::Cancelled->value, 'decided_at' => now()]);
        });

        $this->info("Cancelled {$count} stale pending request(s).");

        return self::SUCCESS;
    }
}

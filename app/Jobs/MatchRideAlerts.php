<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Ride\RideAlertService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Runs after a ride is published (and committed): notify matching saved routes. */
final class MatchRideAlerts implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(public readonly int $activityId)
    {
        $this->afterCommit();
    }

    public function handle(RideAlertService $alerts): void
    {
        $alerts->notifyMatches($this->activityId);
    }
}

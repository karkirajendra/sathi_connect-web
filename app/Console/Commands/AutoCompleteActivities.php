<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\Activity\ActivityStatus;
use App\Models\Activity\Activity;
use App\Services\Activity\ActivityLifecycleService;
use Illuminate\Console\Command;

/**
 * Completes published plans and rides that ended more than
 * ActivityLifecycleService::AUTO_COMPLETE_AFTER_HOURS ago and the host never
 * marked completed (deviation D8), so members can leave reviews.
 */
final class AutoCompleteActivities extends Command
{
    protected $signature = 'sathi:activities:auto-complete';

    protected $description = 'Mark plans completed when their host has not done so within 24 hours of the end time';

    public function handle(ActivityLifecycleService $lifecycle): int
    {
        $count = 0;
        Activity::query()->where('status', ActivityStatus::Published->value)
            ->where('ends_at', '<=', now()->subHours(ActivityLifecycleService::AUTO_COMPLETE_AFTER_HOURS))
            ->orderBy('id')->chunkById(100, function ($activities) use ($lifecycle, &$count): void {
                foreach ($activities as $activity) {
                    $count += $lifecycle->autoComplete($activity) ? 1 : 0;
                }
            });

        $this->info("Auto-completed {$count} activity(ies).");

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\Activity\ActivityStatus;
use App\Enums\Activity\MemberStatus;
use App\Models\Activity\Activity;
use App\Models\Activity\ActivityMember;
use App\Models\User\User;
use App\Notifications\Activity\ActivityNotification;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Scheduled every five minutes:
 *  - "Tomorrow / later today" reminder up to 24 h before a plan or ride,
 *  - "Starting soon" reminder within the last hour,
 *  - after it ends, a nudge to the host to mark it complete (completion stays
 *    a host decision: it unlocks reviews, so it is never automatic).
 * Each marker is claimed with a conditional UPDATE, so overlapping runs or
 * retries can never send the same reminder twice.
 */
final class SendActivityReminders extends Command
{
    protected $signature = 'sathi:activities:remind';

    protected $description = 'Send upcoming-plan reminders and ask hosts to complete finished plans';

    public function handle(): int
    {
        $now = now();
        $sent = 0;

        // Within the hour: "starting soon" (also covers the day reminder if it was never sent).
        $soon = $this->published()->where('starts_at', '>', $now)->where('starts_at', '<=', $now->copy()->addHour())->whereNull('reminded_hour_at');
        foreach ($soon->with('meetingLocation')->get() as $activity) {
            if ($this->claim($activity, ['reminded_hour_at' => $now, 'reminded_day_at' => $activity->reminded_day_at ?? $now], 'reminded_hour_at')) {
                $sent += $this->notifyMembers($activity, 'reminder_soon', $this->meetAt($activity));
            }
        }

        // Up to a day ahead, but not inside the last two hours (the soon reminder handles those).
        $day = $this->published()->where('starts_at', '>', $now->copy()->addHours(2))->where('starts_at', '<=', $now->copy()->addDay())->whereNull('reminded_day_at');
        foreach ($day->with('meetingLocation')->get() as $activity) {
            if ($this->claim($activity, ['reminded_day_at' => $now], 'reminded_day_at')) {
                $sent += $this->notifyMembers($activity, 'reminder_day', $this->meetAt($activity));
            }
        }

        // Ended at least 30 minutes ago (within the last week): ask the host to wrap it up.
        $ended = $this->published()->where('ends_at', '<=', $now->copy()->subMinutes(30))->where('ends_at', '>', $now->copy()->subWeek())->whereNull('completion_nudged_at');
        foreach ($ended->get() as $activity) {
            if ($this->claim($activity, ['completion_nudged_at' => $now], 'completion_nudged_at')) {
                User::query()->whereKey($activity->host_user_id)->where('is_active', true)->first()
                    ?->notify(ActivityNotification::make('complete_nudge', $activity));
                $sent++;
            }
        }

        $this->info("Sent {$sent} reminder(s).");

        return self::SUCCESS;
    }

    /** @return Builder<Activity> */
    private function published()
    {
        return Activity::query()->where('status', ActivityStatus::Published->value)->orderBy('id');
    }

    /** @param array<string, mixed> $values */
    private function claim(Activity $activity, array $values, string $marker): bool
    {
        return Activity::query()->whereKey($activity->id)->whereNull($marker)
            ->where('status', ActivityStatus::Published->value)->update($values) === 1;
    }

    private function notifyMembers(Activity $activity, string $event, ?string $detail): int
    {
        $users = User::query()->where('is_active', true)->whereIn('id', ActivityMember::query()->where('activity_id', $activity->id)
            ->where('status', MemberStatus::Active->value)->select('user_id'))->get();
        $users->each(fn (User $u) => $u->notify(ActivityNotification::make($event, $activity, $detail)));

        return $users->count();
    }

    private function meetAt(Activity $activity): ?string
    {
        $place = $activity->meetingLocation?->name;

        return $place ? "Meet at {$place}" : null;
    }
}

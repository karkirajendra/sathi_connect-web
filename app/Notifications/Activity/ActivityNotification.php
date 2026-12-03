<?php

declare(strict_types=1);

namespace App\Notifications\Activity;

use App\Models\Activity\Activity;
use App\Services\Notification\NotificationPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * In-app activity event with a minimal payload (blueprint §21): event type,
 * activity id/title and, for cancellation/removal, the host's stated reason.
 */
final class ActivityNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $event,
        public readonly int $activityId,
        public readonly string $activityTitle,
        public readonly ?string $reason = null,
    ) {
        $this->afterCommit();
    }

    public static function make(string $event, Activity $activity, ?string $reason = null): self
    {
        return new self($event, (int) $activity->id, (string) $activity->title, $reason);
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        // Members choose per category (see NotificationPreferences); essential types always pass.
        return app(NotificationPreferences::class)->allowsInApp((int) $notifiable->getKey(), 'activity.'.$this->event) ? ['database'] : [];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return array_filter([
            'type' => 'activity.'.$this->event,
            'activity_id' => $this->activityId,
            'activity_title' => $this->activityTitle,
            'reason' => $this->reason,
        ], static fn ($v) => $v !== null);
    }
}

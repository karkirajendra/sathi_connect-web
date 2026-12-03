<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\User\User;
use App\Services\Push\PushNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Sends one stored member notification to that member's browsers. Holds only
 * ids; the notification is re-read when the job runs, and skipped if the
 * member already read it (e.g. the chat was open) or it no longer exists.
 */
final class SendPushNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 30;

    public function __construct(public readonly int $userId, public readonly string $notificationId)
    {
        $this->afterCommit();
    }

    public function handle(PushNotificationService $push): void
    {
        $user = User::query()->find($this->userId);
        $notification = $user?->notifications()->whereKey($this->notificationId)->first();
        if ($user === null || $notification === null || $notification->read_at !== null) {
            return;
        }

        $push->deliver($user, (string) $notification->id, (array) $notification->data);
    }
}

<?php

declare(strict_types=1);

namespace App\Notifications\Safety;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Tells a reporter their case status changed. No staff notes, no other identities. */
final class ReportStatusNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $reportId, public readonly string $status)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['type' => 'report.'.$this->status, 'report_id' => $this->reportId];
    }
}

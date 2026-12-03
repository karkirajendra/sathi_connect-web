<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Notification\NotificationPreference;
use App\Models\User\User;
use App\Notifications\Digest\WeeklyDigestNotification;
use App\Services\Notification\WeeklyDigest;
use Illuminate\Console\Command;

/**
 * Weekly (Sunday morning, Nepal time): one email to each member who opted in.
 * `digest_sent_at` is claimed with a conditional UPDATE first, so a rerun or
 * an overlapping run in the same week never sends a second copy. Members with
 * nothing to report get no email.
 */
final class SendWeeklyDigest extends Command
{
    protected $signature = 'sathi:digest:weekly';

    protected $description = 'Email the weekly digest to members who turned it on';

    public function handle(WeeklyDigest $digests): int
    {
        $cutoff = now()->subDays(6);
        $sent = 0;
        $skipped = 0;

        NotificationPreference::query()
            ->where('weekly_digest', true)
            ->where(fn ($q) => $q->whereNull('digest_sent_at')->orWhere('digest_sent_at', '<', $cutoff))
            ->orderBy('user_id')
            ->chunkById(200, function ($rows) use ($digests, $cutoff, &$sent, &$skipped): void {
                $users = User::query()->whereIn('id', $rows->pluck('user_id'))
                    ->where('is_active', true)->whereNotNull('email_verified_at')->get()->keyBy('id');
                foreach ($rows as $row) {
                    $user = $users->get($row->user_id);
                    if ($user === null) {
                        continue;
                    }
                    $claimed = NotificationPreference::query()->whereKey($row->user_id)
                        ->where(fn ($q) => $q->whereNull('digest_sent_at')->orWhere('digest_sent_at', '<', $cutoff))
                        ->update(['digest_sent_at' => now()]);
                    if ($claimed === 0) {
                        continue;
                    }
                    $digest = $digests->build($user);
                    if (WeeklyDigest::isEmpty($digest)) {
                        $skipped++;

                        continue;
                    }
                    $user->notify(new WeeklyDigestNotification($digest, WeeklyDigest::unsubscribeUrl($user)));
                    $sent++;
                }
            }, 'user_id');

        $this->info("Weekly digest: {$sent} sent, {$skipped} with nothing to report.");

        return self::SUCCESS;
    }
}

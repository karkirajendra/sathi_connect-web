<?php

declare(strict_types=1);

namespace App\Services\Push;

use App\Models\Push\PushSubscription;
use App\Models\User\User;
use Illuminate\Support\Str;

/**
 * Browser push for member notifications.
 *
 * Privacy: a push carries only a short title, one line and a portal link,
 * mirroring the in-app list (resources/js/utils/notifications.ts). Message
 * text, report details and moderation reasons are never included; the
 * member opens the portal to read them.
 */
final class PushNotificationService
{
    /** A member keeps at most this many browsers/devices; the oldest is replaced. */
    public const int MAX_DEVICES = 10;

    public function __construct(private readonly PushSender $sender) {}

    public function enabled(): bool
    {
        return $this->sender->enabled();
    }

    /** @param array{endpoint: string, public_key: string, auth_token: string, content_encoding?: string|null} $data */
    public function subscribe(User $user, array $data, ?string $userAgent): PushSubscription
    {
        $hash = PushSubscription::hashEndpoint($data['endpoint']);

        // The same browser re-subscribing (or switching account) moves to this member.
        $subscription = PushSubscription::query()->firstOrNew(['endpoint_hash' => $hash]);
        $subscription->forceFill([
            'user_id' => $user->id,
            'endpoint' => $data['endpoint'],
            'public_key' => $data['public_key'],
            'auth_token' => $data['auth_token'],
            'content_encoding' => $data['content_encoding'] ?? 'aes128gcm',
            'device_label' => $this->deviceLabel($userAgent),
        ])->save();

        $keep = PushSubscription::query()->where('user_id', $user->id)->latest('updated_at')->latest('id')->limit(self::MAX_DEVICES)->pluck('id');
        PushSubscription::query()->where('user_id', $user->id)->whereNotIn('id', $keep)->delete();

        return $subscription;
    }

    public function unsubscribe(User $user, string $endpoint): bool
    {
        return PushSubscription::query()->where('user_id', $user->id)
            ->where('endpoint_hash', PushSubscription::hashEndpoint($endpoint))->delete() > 0;
    }

    /** @param array<string, mixed> $data stored notification data (must contain "type") */
    public function deliver(User $user, string $notificationId, array $data): int
    {
        if (! $this->enabled() || ! $user->is_active) {
            return 0;
        }

        $subscriptions = PushSubscription::query()->where('user_id', $user->id)->get();
        if ($subscriptions->isEmpty()) {
            return 0;
        }

        $gone = $this->sender->send($subscriptions, $this->payload($notificationId, $data));
        if ($gone !== []) {
            PushSubscription::query()->whereIn('id', $gone)->delete();
        }
        PushSubscription::query()->whereIn('id', $subscriptions->pluck('id')->diff($gone))->update(['last_used_at' => now()]);

        return $subscriptions->count() - count($gone);
    }

    /** "Send a test notification" from settings, to every device the member turned on. */
    public function deliverTest(User $user): int
    {
        $subscriptions = PushSubscription::query()->where('user_id', $user->id)->get();
        if (! $this->enabled() || $subscriptions->isEmpty()) {
            return 0;
        }
        $gone = $this->sender->send($subscriptions, [
            'title' => 'Notifications are on',
            'body' => "You'll hear about requests, messages and plan changes here.",
            'url' => '/app/notifications',
            'tag' => 'push-test',
            'notification_id' => 'test',
        ]);
        PushSubscription::query()->whereIn('id', $gone)->delete();

        return $subscriptions->count() - count($gone);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, body: string, url: string, tag: string, notification_id: string}
     */
    public function payload(string $notificationId, array $data): array
    {
        $type = (string) ($data['type'] ?? 'notification');
        [$group, $event] = array_pad(explode('.', $type, 2), 2, '');
        $activity = Str::limit((string) ($data['activity_title'] ?? ''), 60);
        $actor = isset($data['actor']['username']) ? '@'.$data['actor']['username'] : 'Someone';
        $id = static fn (string $key): ?int => is_numeric($data[$key] ?? null) ? (int) $data[$key] : null;

        [$title, $body, $url] = match (true) {
            $type === 'message.created' => ['New message', 'Open SathiConnect to read it.', $id('conversation_id') ? '/app/messages?conversation='.$id('conversation_id') : '/app/messages'],
            $type === 'activity.join_requested' => ['New request to join', $activity, '/app/requests'],
            $type === 'activity.seat_requested' => ['New seat request', $activity, '/app/requests'],
            $type === 'activity.seat_booked' => ['Seat booked', $activity, $this->activityUrl($id('activity_id'))],
            // Generated status text only (never free text typed by a member).
            $type === 'activity.ride_status' => ['Trip update', Str::limit((string) ($data['reason'] ?? $activity), 100), $this->activityUrl($id('activity_id'))],
            $type === 'activity.poll_created' => ['New poll', $activity, $this->activityUrl($id('activity_id'))],
            $type === 'activity.photos_added' => ['New photos', $activity, $this->activityUrl($id('activity_id'))],
            $type === 'activity.repeat_published' => ['New date for a plan you joined', $activity, $this->activityUrl($id('activity_id'))],
            $type === 'activity.ride_alert_matched' => ['A ride matches your route', $activity, $this->activityUrl($id('activity_id'))],
            $type === 'activity.waitlist_spot_open' => ['A spot just opened', $activity.' — request it before someone else does.', $this->activityUrl($id('activity_id'))],
            $type === 'activity.reminder_day' => ['Coming up', $activity, $this->activityUrl($id('activity_id'))],
            $type === 'activity.reminder_soon' => ['Starting within the hour', $activity, $this->activityUrl($id('activity_id'))],
            $type === 'activity.complete_nudge' => ['How did it go?', 'Mark "'.$activity.'" complete so members can leave reviews (it completes by itself after 24 hours).', $this->activityUrl($id('activity_id'))],
            $type === 'activity.auto_completed' => ['Plan completed', '"'.$activity.'" is now complete. You can leave reviews.', $this->activityUrl($id('activity_id'))],
            $type === 'activity.request_accepted' => ["You're in!", $activity, $this->activityUrl($id('activity_id'))],
            $type === 'activity.request_rejected' => ['Request declined', $activity, $this->activityUrl($id('activity_id'))],
            $type === 'activity.member_left' => ['A member left', $activity, $this->activityUrl($id('activity_id'))],
            $type === 'activity.member_removed' => ['Removed from a plan', $activity, $this->activityUrl($id('activity_id'))],
            in_array($type, ['activity.cancelled', 'activity.cancelled_by_moderator'], true) => ['Plan cancelled', $activity, $this->activityUrl($id('activity_id'))],
            $group === 'activity' => ['Plan update', $activity, $this->activityUrl($id('activity_id'))],
            $type === 'connection.requested' => ['New connection request', "{$actor} wants to connect.", '/app/connections'],
            $type === 'connection.accepted' => ['Connection accepted', "{$actor} accepted your request.", isset($data['actor']['id']) ? '/app/people/'.(int) $data['actor']['id'] : '/app/connections'],
            $type === 'identity.approved' => ['You are verified', 'Hosting, joining, rides and messages are unlocked.', '/app/verification'],
            $type === 'identity.rejected' => ['Verification needs attention', 'Open SathiConnect to see what to fix.', '/app/verification'],
            $group === 'report' => ['Report update', 'Your report is '.str_replace('_', ' ', $event).'.', '/app/reports'],
            default => ['SathiConnect', 'You have a new notification.', '/app/notifications'],
        };

        return [
            'title' => $title,
            'body' => $body !== '' ? $body : 'Open SathiConnect for details.',
            'url' => $url,
            // Same tag replaces the previous push for that thing (one per chat / plan) instead of stacking.
            'tag' => match (true) {
                $id('conversation_id') !== null => 'chat-'.$id('conversation_id'),
                $id('activity_id') !== null => 'plan-'.$id('activity_id'),
                default => 'n-'.substr($notificationId, 0, 24),
            },
            'notification_id' => $notificationId,
        ];
    }

    private function activityUrl(?int $id): string
    {
        return $id !== null ? "/app/activities/{$id}" : '/app/my-activities';
    }

    /** "Chrome on Android" — a coarse label so members can recognise their devices; never the raw user agent. */
    private function deviceLabel(?string $userAgent): ?string
    {
        if ($userAgent === null || $userAgent === '') {
            return null;
        }
        $browser = match (true) {
            str_contains($userAgent, 'Edg/') => 'Edge',
            str_contains($userAgent, 'Firefox/') => 'Firefox',
            str_contains($userAgent, 'Chrome/') => 'Chrome',
            str_contains($userAgent, 'Safari/') => 'Safari',
            default => 'Browser',
        };
        $os = match (true) {
            str_contains($userAgent, 'Android') => 'Android',
            (bool) preg_match('/iPhone|iPad|iPod/', $userAgent) => 'iOS',
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'Mac OS') => 'macOS',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => 'device',
        };

        return "{$browser} on {$os}";
    }
}

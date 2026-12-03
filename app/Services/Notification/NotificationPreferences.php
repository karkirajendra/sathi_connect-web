<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Models\Notification\NotificationPreference;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Which notifications a member gets, and where.
 *
 * Every notification type belongs to a category; each category is `off`
 * (nothing), `app` (bell only) or `push` (bell + phone/browser). Essential
 * notices — cancellations, removals, identity and report decisions — have no
 * category: they always reach the bell and the phone, because missing them
 * has real consequences. Quiet hours silence phone notifications only; the
 * bell still records everything.
 */
final class NotificationPreferences
{
    public const array CATEGORIES = [
        'requests' => ['label' => 'Requests and bookings', 'hint' => 'Join and seat requests, instant bookings, accepted or declined, a spot opened on a waitlist.'],
        'messages' => ['label' => 'Messages', 'hint' => 'New messages in your conversations and group chats. The text itself is never in the notice.'],
        'rides' => ['label' => 'Ride updates', 'hint' => 'Rides on your saved routes, and trip updates like "leaving now" or "running late".'],
        'reminders' => ['label' => 'Reminders', 'hint' => 'A day before and an hour before your plans, and a nudge to wrap up plans you hosted.'],
        'plan_updates' => ['label' => 'Plan changes', 'hint' => 'Someone left a plan you host, and other changes to your plans.'],
        'connections' => ['label' => 'Connections', 'hint' => 'Connection requests and accepted connections.'],
    ];

    public const array CHANNELS = ['off', 'app', 'push'];

    /** Always delivered (bell + phone), whatever the settings. */
    private const array ESSENTIAL = [
        'activity.cancelled', 'activity.cancelled_by_moderator', 'activity.member_removed',
    ];

    private const array ESSENTIAL_GROUPS = ['identity', 'report', 'push'];

    private const array EVENT_CATEGORY = [
        'join_requested' => 'requests', 'seat_requested' => 'requests', 'seat_booked' => 'requests',
        'request_accepted' => 'requests', 'request_rejected' => 'requests', 'waitlist_spot_open' => 'requests',
        'ride_alert_matched' => 'rides', 'ride_status' => 'rides',
        'reminder_day' => 'reminders', 'reminder_soon' => 'reminders', 'complete_nudge' => 'reminders',
    ];

    /** Category of a stored notification type; null = essential. */
    public static function categoryFor(string $type): ?string
    {
        [$group, $event] = array_pad(explode('.', $type, 2), 2, '');
        if (in_array($type, self::ESSENTIAL, true) || in_array($group, self::ESSENTIAL_GROUPS, true)) {
            return null;
        }

        return match ($group) {
            'message' => 'messages',
            'connection' => 'connections',
            'activity' => self::EVENT_CATEGORY[$event] ?? 'plan_updates',
            default => null,
        };
    }

    /** @return array{channels: array<string, string>, quiet_start: ?string, quiet_end: ?string, weekly_digest: bool} */
    public function for(int $userId): array
    {
        $row = NotificationPreference::query()->find($userId);
        $saved = is_array($row?->channels) ? $row->channels : [];
        $channels = [];
        foreach (array_keys(self::CATEGORIES) as $category) {
            $value = $saved[$category] ?? 'push';
            $channels[$category] = in_array($value, self::CHANNELS, true) ? $value : 'push';
        }

        return [
            'channels' => $channels,
            'quiet_start' => $row?->quiet_start ? substr((string) $row->quiet_start, 0, 5) : null,
            'quiet_end' => $row?->quiet_end ? substr((string) $row->quiet_end, 0, 5) : null,
            'weekly_digest' => (bool) ($row?->weekly_digest ?? false),
        ];
    }

    /** @param array<string, string> $channels */
    public function save(int $userId, array $channels, ?string $quietStart, ?string $quietEnd, ?bool $weeklyDigest = null): array
    {
        $clean = [];
        foreach (array_keys(self::CATEGORIES) as $category) {
            $clean[$category] = in_array($channels[$category] ?? 'push', self::CHANNELS, true) ? $channels[$category] ?? 'push' : 'push';
        }
        $quiet = $quietStart !== null && $quietEnd !== null && $quietStart !== $quietEnd;
        NotificationPreference::query()->updateOrCreate(['user_id' => $userId], [
            'channels' => $clean,
            'quiet_start' => $quiet ? $quietStart : null,
            'quiet_end' => $quiet ? $quietEnd : null,
        ] + ($weeklyDigest === null ? [] : ['weekly_digest' => $weeklyDigest]));

        return $this->for($userId);
    }

    /** Should this notification be stored for the bell at all? */
    public function allowsInApp(int $userId, string $type): bool
    {
        $category = self::categoryFor($type);

        return $category === null || $this->for($userId)['channels'][$category] !== 'off';
    }

    /** Should it also go to the member's phones/browsers right now? */
    public function allowsPush(int $userId, string $type, ?CarbonInterface $at = null): bool
    {
        $category = self::categoryFor($type);
        $prefs = $this->for($userId);
        if ($category === null) {
            return true;
        }
        if ($prefs['channels'][$category] !== 'push') {
            return false;
        }

        return ! $this->inQuietHours($prefs['quiet_start'], $prefs['quiet_end'], $at);
    }

    /** Quiet hours are local (display timezone) and may span midnight, e.g. 22:00–07:00. */
    public function inQuietHours(?string $start, ?string $end, ?CarbonInterface $at = null): bool
    {
        if ($start === null || $end === null) {
            return false;
        }
        $now = CarbonImmutable::instance($at ?? now())->setTimezone((string) config('app.display_timezone', 'Asia/Kathmandu'))->format('H:i');

        return $start < $end ? ($now >= $start && $now < $end) : ($now >= $start || $now < $end);
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Enums\Activity\ActivityStatus;
use App\Enums\Activity\JoinRequestStatus;
use App\Enums\Activity\MemberStatus;
use App\Enums\Auth\Portal;
use App\Models\Activity\Activity;
use App\Models\Activity\JoinRequest;
use App\Models\User\User;
use App\Services\Matching\RecommendationService;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * What goes into a member's weekly email: their plans and rides in the next
 * seven days, requests waiting for their decision, unread notices, and a few
 * suggested plans from the recommender. Never message text, never anyone's
 * contact details — only titles, times and public meeting points.
 */
final class WeeklyDigest
{
    public const int SUGGESTIONS = 3;

    public function __construct(private readonly RecommendationService $recommendations) {}

    /**
     * @return array{upcoming: list<array{title: string, starts_at: string, place: string, url: string, hosting: bool}>,
     *               pending_requests: int, unread: int,
     *               suggestions: list<array{title: string, starts_at: string, place: string, url: string, reason: ?string}>}
     */
    public function build(User $user): array
    {
        $now = now();
        $upcoming = Activity::query()
            ->where('status', ActivityStatus::Published->value)
            ->whereBetween('starts_at', [$now, $now->copy()->addDays(7)])
            ->whereHas('members', fn ($m) => $m->where('user_id', $user->id)->where('status', MemberStatus::Active->value))
            ->with(['meetingLocation', 'ride'])
            ->orderBy('starts_at')->limit(10)->get()
            ->map(fn (Activity $a): array => [
                'title' => $a->title,
                'starts_at' => $a->starts_at->toIso8601ZuluString(),
                'place' => (string) $a->meetingLocation?->name,
                'url' => $this->link($a),
                'hosting' => $a->isHostedBy($user),
            ])->values()->all();

        $pending = JoinRequest::query()
            ->where('status', JoinRequestStatus::Pending->value)
            ->whereHas('activity', fn ($a) => $a->where('host_user_id', $user->id)->where('status', ActivityStatus::Published->value))
            ->count();

        // Suggestions reuse the recommender; a failure there must not stop the digest.
        $suggestions = [];
        try {
            $result = $this->recommendations->activities($user);
            foreach (array_slice($result['items'], 0, self::SUGGESTIONS) as $item) {
                /** @var Activity $a */
                $a = $item['model'];
                $match = $item['match']->toArray();
                $suggestions[] = [
                    'title' => $a->title,
                    'starts_at' => $a->starts_at->toIso8601ZuluString(),
                    'place' => (string) $a->meetingLocation?->name,
                    'url' => $this->link($a),
                    'reason' => $match['reasons'][0] ?? null,
                ];
            }
        } catch (Throwable $e) {
            report($e);
        }

        return [
            'upcoming' => $upcoming,
            'pending_requests' => $pending,
            'unread' => $user->unreadNotifications()->count(),
            'suggestions' => $suggestions,
        ];
    }

    /** Nothing worth an email? Then none is sent. */
    public static function isEmpty(array $digest): bool
    {
        return $digest['upcoming'] === [] && $digest['pending_requests'] === 0 && $digest['unread'] === 0 && $digest['suggestions'] === [];
    }

    /** One-click opt-out, signed so nobody can switch off someone else's email; valid 30 days. */
    public static function unsubscribeUrl(User $user): string
    {
        return Portal::User->url(URL::temporarySignedRoute('user.digest.unsubscribe', now()->addDays(30), ['user' => $user->id], absolute: false));
    }

    private function link(Activity $a): string
    {
        return Portal::User->url($a->ride ? "/app/rides/{$a->ride->id}" : "/app/activities/{$a->id}");
    }
}

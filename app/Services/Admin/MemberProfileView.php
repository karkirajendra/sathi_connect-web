<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\Activity\MemberStatus;
use App\Enums\Safety\ReviewStatus;
use App\Models\Activity\Activity;
use App\Models\Notification\NotificationPreference;
use App\Models\Safety\Review;
use App\Models\User\User;
use App\Services\User\ProfileService;
use Illuminate\Support\Facades\DB;

/**
 * Everything staff need on the member page, in one explicit allowlist:
 * the public profile, preferences, participation and trust figures.
 * Never credentials, MFA material, push keys or message content.
 */
final class MemberProfileView
{
    /** @return array<string, mixed> */
    public function build(User $u): array
    {
        $u->loadMissing(['profile.location', 'interests:id,name', 'preferredCategories:id,name']);
        $p = $u->profile;

        return [
            'first_name' => $u->first_name,
            'middle_name' => $u->middle_name,
            'last_name' => $u->last_name,
            'avatar_url' => ProfileService::avatarUrl($u->image),
            'last_seen_at' => $u->last_seen_at?->toIso8601ZuluString(),
            'password_changed_at' => $u->password_changed_at?->toIso8601ZuluString(),
            'password_must_change' => (bool) $u->password_must_change,
            'profile' => [
                'bio' => $p?->bio,
                'experience_level' => $p?->experience_level?->value,
                'area' => $p?->location?->name,
                'district' => $p?->location?->district,
                'show_area' => (bool) $p?->show_area,
                'radius_km' => $p?->preferred_radius_km,
                'budget_max_minor' => $p?->budget_max_minor,
                'currency' => $p?->currency ?? 'NPR',
                'interests' => $u->interests->pluck('name')->values()->all(),
                'categories' => $u->preferredCategories->pluck('name')->values()->all(),
                'availability' => $u->availabilities()->where('ends_at', '>', now())->orderBy('starts_at')->limit(6)->get(['starts_at', 'ends_at'])
                    ->map(fn ($a) => ['starts_at' => $a->starts_at?->toIso8601ZuluString(), 'ends_at' => $a->ends_at?->toIso8601ZuluString()])->all(),
            ],
            'stats' => $this->stats($u),
            'recent_plans' => Activity::query()
                ->where(fn ($q) => $q->where('host_user_id', $u->id)
                    ->orWhereHas('members', fn ($m) => $m->where('user_id', $u->id)->where('status', MemberStatus::Active->value)))
                ->with(['category:id,name,kind', 'ride:id,activity_id'])
                ->orderByDesc('starts_at')->limit(8)->get()
                ->map(fn (Activity $a) => [
                    'id' => $a->id,
                    'title' => $a->title,
                    'kind' => $a->ride ? 'ride' : 'activity',
                    'category' => $a->category?->name,
                    'status' => $a->status->value,
                    'starts_at' => $a->starts_at?->toIso8601ZuluString(),
                    'role' => (int) $a->host_user_id === (int) $u->id ? 'host' : 'participant',
                ])->all(),
            'recent_reviews' => Review::query()->where('reviewee_user_id', $u->id)->with('reviewer:id,username')
                ->orderByDesc('id')->limit(5)->get()
                ->map(fn (Review $r) => [
                    'id' => $r->id,
                    'rating' => (int) $r->rating,
                    'comment' => $r->comment,
                    'status' => $r->status->value,
                    'reviewer' => $r->reviewer?->username,
                    'created_at' => $r->created_at?->toIso8601ZuluString(),
                ])->all(),
        ];
    }

    /**
     * Participation and trust figures in a single round trip (one scalar
     * subquery per figure) so the member page stays within its query budget.
     *
     * @return array<string, int|float|bool|null>
     */
    private function stats(User $u): array
    {
        $visibleReviews = fn () => Review::query()->where('reviewee_user_id', $u->id)->where('status', ReviewStatus::Visible->value);
        $parts = [
            'hosted' => $u->hostedActivities()->getQuery()->selectRaw('COUNT(*)'),
            'hosted_completed' => $u->hostedActivities()->getQuery()->where('status', 'completed')->selectRaw('COUNT(*)'),
            'rides_offered' => DB::table('rides')->join('activities', 'activities.id', '=', 'rides.activity_id')
                ->where('activities.host_user_id', $u->id)->selectRaw('COUNT(*)'),
            'joined' => $u->activityMemberships()->getQuery()->where('role', 'participant')->selectRaw('COUNT(*)'),
            'seats_booked' => $u->rideReservations()->getQuery()->where('status', 'confirmed')->selectRaw('COUNT(*)'),
            'connections' => DB::table('connections')->where('status', 'accepted')
                ->where(fn ($q) => $q->where('user_low_id', $u->id)->orWhere('user_high_id', $u->id))->selectRaw('COUNT(*)'),
            'blocks_made' => DB::table('blocks')->where('blocker_user_id', $u->id)->selectRaw('COUNT(*)'),
            'blocked_by' => DB::table('blocks')->where('blocked_user_id', $u->id)->selectRaw('COUNT(*)'),
            'reviews' => $visibleReviews()->selectRaw('COUNT(*)'),
            'rating' => $visibleReviews()->selectRaw('AVG(rating)'),
            'devices' => DB::table('push_subscriptions')->where('user_id', $u->id)->selectRaw('COUNT(*)'),
            'weekly_digest' => NotificationPreference::query()->whereKey($u->id)->select('weekly_digest'),
        ];
        $select = DB::query();
        foreach ($parts as $key => $q) {
            $select->selectSub($q, $key);
        }
        $row = (array) $select->first();

        $stats = array_map('intval', array_diff_key($row, ['rating' => 1, 'weekly_digest' => 1]));
        $stats['rating'] = $row['rating'] !== null ? round((float) $row['rating'], 1) : null;
        $stats['weekly_digest'] = (bool) $row['weekly_digest'];

        return $stats;
    }
}

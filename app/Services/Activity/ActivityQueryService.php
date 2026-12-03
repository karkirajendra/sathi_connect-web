<?php

declare(strict_types=1);

namespace App\Services\Activity;

use App\DTOs\Activity\ActivityFilterData;
use App\Enums\Activity\ActivityStatus;
use App\Enums\Activity\JoinRequestStatus;
use App\Enums\Activity\MemberStatus;
use App\Enums\Catalog\CategoryKind;
use App\Models\Activity\Activity;
use App\Models\Activity\ActivityMember;
use App\Models\Activity\JoinRequest;
use App\Models\User\User;
use App\Services\Social\BlockGuard;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/** Read side for activities, with visibility enforced server-side. */
final class ActivityQueryService
{
    /** Relations every activity response needs (no N+1). */
    public const array WITH = [
        'category', 'meetingLocation', 'destinationLocation', 'interests', 'host.profile',
        'itineraryStops.location', 'ride.stops.location',
    ];

    public function __construct(
        private readonly ActivityRules $rules,
        private readonly BlockGuard $blocks,
    ) {}

    /** Published, upcoming, non-ride activities whose host is active and not blocked either way. */
    public function discover(User $viewer, ActivityFilterData $f): LengthAwarePaginator
    {
        $kinds = $f->kind !== null ? [$f->kind] : [CategoryKind::Local->value, CategoryKind::Trip->value];

        $query = Activity::query()
            ->where('activities.status', ActivityStatus::Published->value)
            ->where('starts_at', '>', now())
            ->whereHas('category', fn ($c) => $c->whereIn('kind', $kinds))
            ->whereHas('host', fn ($h) => $h->where('is_active', true));
        $this->excludeBlockedHosts($query, $viewer);

        return $this->withCounts($query)
            ->when($f->categoryId, fn ($q, int $id) => $q->where('activity_category_id', $id))
            ->when($f->locationId, fn ($q, int $id) => $q->where('meeting_location_id', $id))
            ->when($f->locationIds !== [], fn ($q) => $q->whereIn('meeting_location_id', $f->locationIds))
            ->when($f->from, fn ($q, $from) => $q->where('starts_at', '>=', $from))
            ->when($f->to, fn ($q, $to) => $q->where('starts_at', '<=', $to))
            ->when($f->budgetMaxMinor !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('estimated_cost_minor')->orWhere('estimated_cost_minor', '<=', $f->budgetMaxMinor)))
            ->when($f->search, fn ($q, string $s) => $q->where('title', 'like', '%'.addcslashes($s, '%_\\').'%'))
            ->tap(fn ($q) => match ($f->sort) {
                'newest' => $q->orderByDesc('published_at')->orderByDesc('activities.id'),
                // Unknown cost sorts last in both directions.
                'cost_low' => $q->orderByRaw('estimated_cost_minor IS NULL')->orderBy('estimated_cost_minor'),
                'cost_high' => $q->orderByRaw('estimated_cost_minor IS NULL')->orderByDesc('estimated_cost_minor'),
                default => $q,
            })
            ->orderBy('starts_at')->orderBy('activities.id')
            ->paginate($f->perPage)->withQueryString();
    }

    /** Own hosted and joined activities, including history. */
    public function mine(User $viewer, ?string $role, ?string $status, ?string $kind, int $perPage): LengthAwarePaginator
    {
        $query = Activity::query()->whereHas('members', function ($m) use ($viewer, $role): void {
            $m->where('user_id', $viewer->id);
            if ($role !== null) {
                $m->where('role', $role);
            }
        });

        return $this->withCounts($query)
            ->when($status, fn ($q, string $s) => $q->where('activities.status', $s))
            ->when($kind, fn ($q, string $k) => $q->whereHas('category', fn ($c) => $c->where('kind', $k)))
            ->orderByDesc('starts_at')->orderByDesc('activities.id')
            ->paginate($perPage)->withQueryString();
    }

    /**
     * Drafts: host only. Others: visible unless blocked either way with the
     * host — but existing members always keep access to their own activity.
     */
    public function show(User $viewer, int $activityId): Activity
    {
        $activity = $this->withCounts(Activity::query())->find($activityId);

        if ($activity === null || ! $this->canView($viewer, $activity)) {
            throw $this->rules->notFound();
        }

        return $activity;
    }

    public function canView(User $viewer, Activity $activity): bool
    {
        if ($activity->isHostedBy($viewer)) {
            return true;
        }
        if ($activity->status === ActivityStatus::Draft) {
            return false;
        }
        if ($this->isMember($viewer, $activity)) {
            return true;
        }

        return ! $this->blocks->blockedEitherWay((int) $viewer->id, (int) $activity->host_user_id);
    }

    /** Roster: host sees everyone; active members see active members; others nothing. */
    public function members(User $viewer, Activity $activity)
    {
        $isHost = $activity->isHostedBy($viewer);
        if (! $isHost && ! $this->isActiveMember($viewer, $activity)) {
            throw $this->rules->notFound();
        }

        return ActivityMember::query()->where('activity_id', $activity->id)
            ->when(! $isHost, fn ($q) => $q->where('status', MemberStatus::Active->value))
            ->with('user')->orderByRaw("role = 'host' desc")->orderBy('joined_at')->get();
    }

    public function requestsForHost(User $host, Activity $activity, ?string $status, int $perPage): LengthAwarePaginator
    {
        $this->rules->assertHost($host, $activity);

        return JoinRequest::query()->where('activity_id', $activity->id)
            ->when($status, fn ($q, string $s) => $q->where('status', $s))
            ->with(['requester.profile', 'rideReservation.pickupStop.location', 'rideReservation.dropoffStop.location', 'activity.category'])
            ->orderByRaw("status = 'pending' desc")->orderBy('created_at')
            ->paginate($perPage)->withQueryString();
    }

    /** GET /join-requests: incoming (on my hosted activities) and/or outgoing (mine). */
    public function requestsFor(User $user, ?string $direction, ?string $status, int $perPage): LengthAwarePaginator
    {
        return JoinRequest::query()
            ->where(function (Builder $q) use ($user, $direction): void {
                if ($direction !== 'outgoing') {
                    $q->orWhereHas('activity', fn ($a) => $a->where('host_user_id', $user->id));
                }
                if ($direction !== 'incoming') {
                    $q->orWhere('requester_user_id', $user->id);
                }
            })
            ->when($status, fn ($q, string $s) => $q->where('status', $s))
            ->with(['requester.profile', 'activity.category', 'rideReservation.pickupStop.location', 'rideReservation.dropoffStop.location'])
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->paginate($perPage)->withQueryString();
    }

    /**
     * Viewer-relative state for a page of activities (2 queries).
     *
     * @param  iterable<Activity>  $activities
     * @return array<int, array{role: string|null, membership: string|null, request: array{id: int, status: string}|null}>
     */
    public function viewerStates(User $viewer, iterable $activities): array
    {
        $ids = collect($activities)->pluck('id')->all();
        $members = ActivityMember::query()->where('user_id', $viewer->id)->whereIn('activity_id', $ids)->get()->keyBy('activity_id');
        $requests = JoinRequest::query()->where('requester_user_id', $viewer->id)->whereIn('activity_id', $ids)->get()->keyBy('activity_id');
        $waitlist = $ids === [] ? [] : app(WaitlistService::class)->positions($viewer, array_map('intval', $ids));

        $states = [];
        foreach ($ids as $id) {
            $member = $members->get($id);
            $request = $requests->get($id);
            $states[$id] = [
                'role' => $member?->role->value,
                'membership' => $member?->status->value,
                'request' => $request ? ['id' => (int) $request->id, 'status' => $request->status->value] : null,
                'waitlist' => $waitlist[(int) $id] ?? null,
            ];
        }

        return $states;
    }

    /** @param Builder<Activity> $query */
    private function withCounts(Builder $query): Builder
    {
        return $query->with(self::WITH)
            ->with(['ride' => fn ($r) => $r->withCount('confirmedReservations')])
            ->withCount('activeMembers');
    }

    /** @param Builder<Activity> $query */
    private function excludeBlockedHosts(Builder $query, User $viewer): void
    {
        $query->whereNotExists(fn ($q) => $q->from('blocks')
            ->where(fn ($w) => $w
                ->where(fn ($x) => $x->where('blocks.blocker_user_id', $viewer->id)->whereColumn('blocks.blocked_user_id', 'activities.host_user_id'))
                ->orWhere(fn ($x) => $x->where('blocks.blocked_user_id', $viewer->id)->whereColumn('blocks.blocker_user_id', 'activities.host_user_id'))));
    }

    private function isMember(User $viewer, Activity $activity): bool
    {
        return ActivityMember::query()->where('activity_id', $activity->id)->where('user_id', $viewer->id)->exists()
            || JoinRequest::query()->where('activity_id', $activity->id)->where('requester_user_id', $viewer->id)
                ->whereIn('status', [JoinRequestStatus::Pending->value, JoinRequestStatus::Accepted->value])->exists();
    }

    private function isActiveMember(User $viewer, Activity $activity): bool
    {
        return ActivityMember::query()->where('activity_id', $activity->id)->where('user_id', $viewer->id)
            ->where('status', MemberStatus::Active->value)->exists();
    }
}

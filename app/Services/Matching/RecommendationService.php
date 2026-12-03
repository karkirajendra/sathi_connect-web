<?php

declare(strict_types=1);

namespace App\Services\Matching;

use App\DTOs\Matching\MatchResult;
use App\DTOs\Matching\ViewerContext;
use App\DTOs\Ride\RideSearchData;
use App\Enums\Activity\ActivityStatus;
use App\Enums\Activity\ExperienceLevel;
use App\Enums\Activity\JoinRequestStatus;
use App\Enums\Activity\MemberStatus;
use App\Enums\Catalog\CategoryKind;
use App\Enums\Matching\MatchingMode;
use App\Enums\Social\ConnectionStatus;
use App\Models\Activity\Activity;
use App\Models\Matching\MatchingSetting;
use App\Models\Ride\Ride;
use App\Models\User\User;
use App\Services\Activity\ActivityQueryService;
use App\Services\Ride\RideQueryService;
use App\Services\Social\BlockGuard;
use App\Services\Social\UserEligibility;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Ranked recommendations (blueprint §18). Pipeline per mode:
 *   1. bounded SQL candidate pool with STRICT eligibility (limit + 1 → truncated flag)
 *   2. hard conditions that need computation (e.g. local-walk radius)
 *   3. features in [0,1] (A1–A4), unknown = null
 *   4. A5 weighted score with the ACTIVE configuration version
 *   5. deterministic ranking: score ↓, known coverage ↓, then a stable key
 * No personal scores are cached. Explanations are coarse and privacy-safe.
 */
final class RecommendationService
{
    private const int AVAILABILITY_HORIZON_DAYS = 14;

    public function __construct(
        private readonly InterestSimilarity $interests,
        private readonly GeoDistance $geo,
        private readonly TimeOverlap $time,
        private readonly CompatibilityScorer $scorer,
        private readonly MatchingConfigService $configs,
        private readonly BlockGuard $blocks,
        private readonly RideQueryService $rides,
    ) {}

    // =============================================================== people

    /** @return array{items: list<array{model: User, match: MatchResult}>, meta: array<string, mixed>} */
    public function people(User $viewer): array
    {
        $config = $this->configs->active(MatchingMode::Friend);
        $limit = $this->candidateLimit($config->thresholds);
        $ctx = $this->context($viewer);

        $query = User::query()->whereKeyNot($viewer->id);
        UserEligibility::scope($query);
        $query->whereHas('profile', fn ($p) => $p->where('discovery_enabled', true));
        $this->blocks->excludeBlocked($query, (int) $viewer->id);
        // Already connected or a pending request in either direction → not a recommendation.
        $query->whereNotExists(fn ($q) => $q->from('connections')
            ->whereIn('connections.status', [ConnectionStatus::Pending->value, ConnectionStatus::Accepted->value])
            ->where(fn ($w) => $w
                ->where(fn ($x) => $x->where('connections.user_low_id', $viewer->id)->whereColumn('connections.user_high_id', 'users.id'))
                ->orWhere(fn ($x) => $x->where('connections.user_high_id', $viewer->id)->whereColumn('connections.user_low_id', 'users.id'))));

        $candidates = $query->with([
            'profile.location', 'interests', 'preferredCategories',
            'availabilities' => fn ($a) => $a->where('ends_at', '>', now())->where('starts_at', '<', now()->addDays(self::AVAILABILITY_HORIZON_DAYS)),
        ])->orderBy('users.id')->limit($limit + 1)->get();

        $truncated = $candidates->count() > $limit;
        $candidates = $candidates->take($limit);

        $items = $candidates->map(function (User $c) use ($ctx, $config): array {
            $reasons = [];
            $theirInterests = $c->interests->pluck('name', 'id')->all();

            $interestScore = $this->interests->jaccard(array_keys($ctx->interests), array_keys($theirInterests));
            $shared = $this->interests->shared(array_keys($ctx->interests), array_keys($theirInterests));
            if ($shared !== []) {
                $reasons[] = 'Shared interests: '.$this->list(array_map(fn ($id) => $ctx->interests[$id], $shared));
            }

            // Their area counts only if they chose to show it (no inference from hidden data).
            $location = null;
            if ($ctx->hasLocation() && $c->profile?->show_area && $c->profile->location) {
                $km = $this->geo->haversineKm($ctx->latitude, $ctx->longitude, (float) $c->profile->location->latitude, (float) $c->profile->location->longitude);
                $location = $this->geo->proximityScore($km, $ctx->radiusKm);
                $reasons[] = $this->distanceReason($km, 'from your area');
            }

            $availability = $this->intervals($c->availabilities);
            $timeScore = $this->time->jaccard($ctx->availability, $availability);
            if ($timeScore !== null && $timeScore > 0) {
                $reasons[] = 'Overlapping availability in the next two weeks';
            }

            $categoryScore = $this->interests->jaccard($ctx->categoryIds, $c->preferredCategories->pluck('id')->all());
            if ($categoryScore !== null && $categoryScore > 0) {
                $reasons[] = 'Similar activity preferences';
            }

            $features = ['interests' => $interestScore, 'location' => $location, 'time' => $timeScore, 'category_preference' => $categoryScore];

            return ['model' => $c, 'match' => $this->scored($features, $config, $reasons), 'key' => [(int) $c->id]];
        });

        return $this->ranked($items, $limit, $truncated, $config->version);
    }

    // =========================================================== activities

    /**
     * Local and trip activities. Each activity is scored with ITS mode's
     * configuration (local or trip); scores share the 0–100 scale.
     *
     * @return array{items: list<array{model: Activity, match: MatchResult}>, meta: array<string, mixed>}
     */
    public function activities(User $viewer, ?string $kind = null, ?int $categoryId = null): array
    {
        $configs = [
            CategoryKind::Local->value => $this->configs->active(MatchingMode::Local),
            CategoryKind::Trip->value => $this->configs->active(MatchingMode::Trip),
        ];
        $limit = $this->candidateLimit($configs[CategoryKind::Local->value]->thresholds);
        $ctx = $this->context($viewer);
        $kinds = $kind !== null ? [$kind] : array_keys($configs);

        $query = Activity::query()
            ->where('activities.status', ActivityStatus::Published->value)
            ->where('starts_at', '>', now())
            ->where('host_user_id', '<>', $viewer->id)
            ->whereHas('category', fn ($c) => $c->whereIn('kind', $kinds)->where('is_active', true))
            ->whereHas('host', fn ($h) => $h->where('is_active', true))
            ->when($categoryId, fn ($q, int $id) => $q->where('activity_category_id', $id))
            // Not full: active members (incl. host) below capacity.
            ->whereRaw('(select count(*) from activity_members m where m.activity_id = activities.id and m.status = ?) < activities.capacity', [MemberStatus::Active->value])
            // Not already involved (member in any state, or a pending/accepted request).
            ->whereDoesntHave('members', fn ($m) => $m->where('user_id', $viewer->id))
            ->whereDoesntHave('joinRequests', fn ($r) => $r->where('requester_user_id', $viewer->id)
                ->whereIn('status', [JoinRequestStatus::Pending->value, JoinRequestStatus::Accepted->value]))
            // Hard experience requirement: unknown level only qualifies for "no requirement".
            ->where(function ($q) use ($ctx): void {
                $q->whereNull('experience_required');
                if ($ctx->experience !== null) {
                    $q->orWhereIn('experience_required', array_map(
                        static fn (ExperienceLevel $l) => $l->value,
                        array_filter(ExperienceLevel::cases(), static fn (ExperienceLevel $l) => $ctx->experience->satisfies($l)),
                    ));
                }
            })
            // Strict budget cap when the viewer declared one.
            ->when($ctx->budgetMaxMinor !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('estimated_cost_minor')->orWhere('estimated_cost_minor', '<=', $ctx->budgetMaxMinor)));
        $this->excludeBlockedHosts($query, $viewer);

        $candidates = $query->with(ActivityQueryService::WITH)->withCount('activeMembers')
            ->orderBy('starts_at')->orderBy('activities.id')->limit($limit + 1)->get();
        $truncated = $candidates->count() > $limit;

        $items = $candidates->take($limit)->map(function (Activity $a) use ($ctx, $configs): ?array {
            $mode = $a->category->kind->value;
            $config = $configs[$mode];
            $reasons = [];

            $tags = $a->interests->pluck('name', 'id')->all();
            $interestScore = $this->interests->jaccard(array_keys($ctx->interests), array_keys($tags));
            $shared = $this->interests->shared(array_keys($ctx->interests), array_keys($tags));
            if ($shared !== []) {
                $reasons[] = 'Matches your interests: '.$this->list(array_map(fn ($id) => $tags[$id], $shared));
            }

            $location = null;
            if ($ctx->hasLocation()) {
                $km = $this->geo->haversineKm($ctx->latitude, $ctx->longitude, (float) $a->meetingLocation->latitude, (float) $a->meetingLocation->longitude);
                // Local walks/cycling: the selected radius is a hard limit (configurable).
                if ($mode === CategoryKind::Local->value && ($config->thresholds['radius_is_hard_limit'] ?? true) && $km > $ctx->radiusKm) {
                    return null;
                }
                // Trips: proximity is a soft preference over a configurable wider radius.
                $radius = $mode === CategoryKind::Trip->value
                    ? max($ctx->radiusKm, (float) ($config->thresholds['trip_proximity_radius_km'] ?? 25))
                    : $ctx->radiusKm;
                $location = $this->geo->proximityScore($km, $radius);
                $reasons[] = $this->distanceReason($km, 'from your area to the meeting point');
            }

            $timeScore = $this->time->coverage($a->starts_at->getTimestamp(), $a->ends_at->getTimestamp(), $ctx->availability);
            if ($timeScore !== null) {
                $reasons[] = $timeScore >= 0.999 ? 'Fits your availability' : sprintf('Overlaps %d%% of your availability', (int) round($timeScore * 100));
            }

            $features = ['interests' => $interestScore, 'location' => $location, 'time' => $timeScore];

            if ($mode === CategoryKind::Trip->value) {
                $features['budget'] = $ctx->budgetMaxMinor !== null && $a->estimated_cost_minor !== null ? 1.0 : null;
                if ($features['budget'] !== null) {
                    $reasons[] = 'Within your budget';
                }
                $features['experience'] = 1.0; // hard check already passed or no requirement
                $reasons[] = $a->experience_required === null ? 'No experience requirement' : 'Meets the experience requirement';
            }

            return ['model' => $a, 'match' => $this->scored($features, $config, $reasons), 'key' => [$a->starts_at->getTimestamp(), (int) $a->id]];
        })->filter()->values();

        return $this->ranked($items, $limit, $truncated, null, [
            'local' => $configs['local']->version, 'trip' => $configs['trip']->version,
        ]);
    }

    // ================================================================ rides

    /** @return array{items: list<array{model: Ride, match: MatchResult, route_match: array}>, meta: array<string, mixed>} */
    public function rides(User $viewer, RideSearchData $search): array
    {
        $config = $this->configs->active(MatchingMode::Ride);
        $limit = $this->candidateLimit($config->thresholds);
        $ctx = $this->context($viewer);
        $pickupPoint = $search->pickupPoint;

        $candidates = $this->rides->candidates($viewer, $search)->limit($limit + 1)->get();
        $truncated = $candidates->count() > $limit;

        $items = $candidates->take($limit)->map(function (Ride $ride) use ($ctx, $config, $search, $pickupPoint): ?array {
            $route = $this->rides->routeMatch($ride, $search); // A4 hard filter
            if ($route === null) {
                return null;
            }
            $reasons = [$route['pickup_walk_m'] + $route['dropoff_walk_m'] === 0
                ? 'Stops in your direction: pickup before drop-off'
                : sprintf('Pickup %d min walk, drop-off %d min walk from your points', $route['pickup_walk_min'], $route['dropoff_walk_min'])];
            $pickupAt = CarbonImmutable::parse($route['estimated_pickup_at']);

            $timeScore = $this->time->proximity($pickupAt->getTimestamp(), $search->earliestPickup->getTimestamp(), $search->latestPickup->getTimestamp());
            $reasons[] = $timeScore >= 0.75 ? 'Pickup close to the middle of your time window' : 'Pickup within your time window';

            $location = null;
            if ($ctx->hasLocation() && $pickupPoint !== null) {
                $km = $this->geo->haversineKm($ctx->latitude, $ctx->longitude, $pickupPoint[0], $pickupPoint[1]);
                $location = $this->geo->proximityScore($km, $ctx->radiusKm);
                $reasons[] = $this->distanceReason($km, 'from your area to the pickup point');
            }

            // All MVP rides are free: budget is constant (documented; cannot distinguish rides).
            $features = ['location' => $location, 'time' => $timeScore, 'budget' => 1.0];
            $reasons[] = 'Free planned carpool';

            return [
                'model' => $ride, 'match' => $this->scored($features, $config, $reasons), 'route_match' => $route,
                'key' => [$pickupAt->getTimestamp(), (int) $ride->id],
            ];
        })->filter()->values();

        return $this->ranked($items, $limit, $truncated, $config->version);
    }

    // ============================================================== helpers

    private function context(User $viewer): ViewerContext
    {
        $viewer->loadMissing(['profile.location', 'interests', 'preferredCategories']);
        $profile = $viewer->profile;
        $location = $profile?->location;

        return new ViewerContext(
            user: $viewer,
            interests: $viewer->interests->pluck('name', 'id')->all(),
            categoryIds: $viewer->preferredCategories->pluck('id')->all(),
            latitude: $location ? (float) $location->latitude : null,
            longitude: $location ? (float) $location->longitude : null,
            radiusKm: (float) ($profile?->preferred_radius_km ?? 3),
            budgetMaxMinor: $profile?->budget_max_minor,
            experience: $profile?->experience_level,
            availability: $this->intervals($viewer->availabilities()->where('ends_at', '>', now())
                ->where('starts_at', '<', now()->addDays(self::AVAILABILITY_HORIZON_DAYS))->get()),
        );
    }

    /** @return list<array{0: int, 1: int}> */
    private function intervals(Collection $availabilities): array
    {
        return $this->time->merge($availabilities->map(fn ($a) => [$a->starts_at->getTimestamp(), $a->ends_at->getTimestamp()])->values()->all());
    }

    /** @param list<string> $reasons */
    private function scored(array $features, MatchingSetting $config, array $reasons): MatchResult
    {
        $weights = array_map('floatval', $config->weights);
        $missing = array_keys(array_filter($features, fn ($v, $k) => $v === null && ($weights[$k] ?? 0) > 0, ARRAY_FILTER_USE_BOTH));
        if ($missing !== []) {
            $reasons[] = 'Not provided: '.$this->list(array_map(fn ($f) => str_replace('_', ' ', $f), $missing)).' (neutral value used)';
        }

        return $this->scorer->score($features, $weights, (int) $config->version, $reasons, (float) ($config->thresholds['neutral_feature_value'] ?? 0.5));
    }

    /**
     * Deterministic order: score ↓, known coverage ↓, then the stable key ↑.
     *
     * @param  Collection<int, array>  $items
     */
    private function ranked(Collection $items, int $limit, bool $truncated, ?int $version, array $versions = []): array
    {
        $sorted = $items->sort(function (array $x, array $y): int {
            return [round($y['match']->score, 9), round($y['match']->knownCoverage, 9), ...$x['key']]
                <=> [round($x['match']->score, 9), round($x['match']->knownCoverage, 9), ...$y['key']];
        })->values()->all();

        return [
            'items' => $sorted,
            'meta' => array_filter([
                'candidate_limit' => $limit,
                'truncated' => $truncated,
                'configuration_version' => $version,
                'configuration_versions' => $versions ?: null,
                'disclaimer' => 'Preference match only — not a guarantee of friendship, trustworthiness or safety.',
            ], static fn ($v) => $v !== null),
        ];
    }

    private function candidateLimit(array $thresholds): int
    {
        return (int) ($thresholds['candidate_limit'] ?? 500);
    }

    private function distanceReason(float $km, string $suffix): string
    {
        return $km < 1 ? "Less than 1 km {$suffix}" : sprintf('About %d km %s', (int) round($km), $suffix);
    }

    /** Human list of up to three items, alphabetical for stable explanations. @param list<string> $items */
    private function list(array $items): string
    {
        sort($items, SORT_NATURAL | SORT_FLAG_CASE);
        $items = array_slice($items, 0, 3);

        return count($items) > 1 ? implode(', ', array_slice($items, 0, -1)).' and '.end($items) : (string) ($items[0] ?? '');
    }

    private function excludeBlockedHosts(Builder $query, User $viewer): void
    {
        $query->whereNotExists(fn ($q) => $q->from('blocks')->where(fn ($w) => $w
            ->where(fn ($x) => $x->where('blocks.blocker_user_id', $viewer->id)->whereColumn('blocks.blocked_user_id', 'activities.host_user_id'))
            ->orWhere(fn ($x) => $x->where('blocks.blocked_user_id', $viewer->id)->whereColumn('blocks.blocker_user_id', 'activities.host_user_id'))));
    }
}

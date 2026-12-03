<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ModerationReasonRequest;
use App\Http\Resources\Activity\ActivityResource;
use App\Http\Resources\Admin\AdminViewResources as V;
use App\Models\Activity\Activity;
use App\Models\Ride\Ride;
use App\Services\Activity\ActivityLifecycleService;
use App\Services\Activity\ActivityQueryService;
use App\Support\Http\Pagination;
use App\Support\Http\Sorting;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Moderation view of activities and rides (activities.moderate). No chat content here. */
final class ActivityAdminController extends Controller
{
    public function __construct(private readonly ActivityLifecycleService $lifecycle) {}

    public const array SORTS = ['starts_at', 'created_at', 'title', 'status', 'capacity', 'id'];

    public function index(Request $request): JsonResponse
    {
        return $this->list($request, rides: false);
    }

    public function rides(Request $request): JsonResponse
    {
        return $this->list($request, rides: true);
    }

    public function show(Request $request, int $activity): JsonResponse
    {
        $model = Activity::withTrashed()->with(ActivityQueryService::WITH)->withCount('activeMembers')
            ->with(['ride' => fn ($r) => $r->withCount('confirmedReservations')->with('stops.location')])->findOrFail($activity);

        return response()->json(['data' => (new ActivityResource($model))->toArray($request) + $this->moderationSummary($model)]);
    }

    public function showRide(Request $request, Ride $ride): JsonResponse
    {
        return $this->show($request, (int) $ride->activity_id);
    }

    public function cancel(ModerationReasonRequest $request, Activity $activity): JsonResponse
    {
        $this->lifecycle->cancelByAdmin($request->user(), $activity, $request->reason(), $request->report());

        return $this->show($request, (int) $activity->id);
    }

    private function list(Request $request, bool $rides): JsonResponse
    {
        $f = $request->validate([
            'status' => ['nullable', 'in:draft,published,completed,cancelled'], 'kind' => ['nullable', 'in:local,trip,ride'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'q' => ['nullable', 'string', 'max:80'],
            'host_user_id' => ['nullable', 'integer'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX],
        ] + Sorting::rules(self::SORTS));
        $kind = $rides ? 'ride' : ($f['kind'] ?? null);

        $page = Activity::query()->with(ActivityQueryService::WITH)->withCount('activeMembers')
            ->with(['ride' => fn ($r) => $r->withCount('confirmedReservations')->with('stops.location')])
            ->when($kind, fn ($q, $k) => $q->whereHas('category', fn ($c) => $c->where('kind', $k)))
            ->when(! $rides && ! $kind, fn ($q) => $q->whereHas('category', fn ($c) => $c->where('kind', '<>', 'ride')))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('starts_at', '>=', CarbonImmutable::parse($d)->utc()))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where('starts_at', '<=', CarbonImmutable::parse($d)->utc()))
            ->when($f['q'] ?? null, fn ($q, $s) => $q->where('title', 'like', '%'.addcslashes($s, '%_\\').'%'))
            ->when($f['host_user_id'] ?? null, fn ($q, $id) => $q->where('host_user_id', $id))
            ->tap(fn ($q) => Sorting::apply($q, $f, self::SORTS, 'starts_at'))
            ->paginate(Pagination::perPage($request))->withQueryString();

        return response()->json(V::page($page, fn (Activity $a) => (new ActivityResource($a))->toArray($request) + $this->moderationSummary($a)));
    }

    /** @return array<string, mixed> */
    private function moderationSummary(Activity $a): array
    {
        return ['moderation' => [
            'host_user_id' => $a->host_user_id,
            'join_requests' => $a->joinRequests()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n),
            'open_reports' => $a->reports()->whereIn('status', ['open', 'investigating'])->count(),
            'reservations' => $a->ride ? $a->ride->reservations()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n) : null,
            'deleted' => $a->trashed(),
        ]];
    }
}

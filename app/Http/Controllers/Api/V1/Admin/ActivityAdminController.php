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
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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
            ->with(['ride' => fn ($r) => $r->withCount('confirmedReservations')])->with(['host' => fn ($h) => $h->withTrashed()->with('profile')])
            ->findOrFail($activity); // host loaded withTrashed: staff still see plans whose host closed their account

        $summary = $this->moderationSummaries(collect([$model]));

        return response()->json(['data' => (new ActivityResource($model))->toArray($request) + $summary($model)]);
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
            ->with(['ride' => fn ($r) => $r->withCount('confirmedReservations')])->with(['host' => fn ($h) => $h->withTrashed()->with('profile')]) // staff still see plans whose host closed their account
            ->when($kind, fn ($q, $k) => $q->whereHas('category', fn ($c) => $c->where('kind', $k)))
            ->when(! $rides && ! $kind, fn ($q) => $q->whereHas('category', fn ($c) => $c->where('kind', '<>', 'ride')))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('starts_at', '>=', CarbonImmutable::parse($d)->utc()))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where('starts_at', '<=', CarbonImmutable::parse($d)->utc()))
            ->when($f['q'] ?? null, fn ($q, $s) => $q->where('title', 'like', '%'.addcslashes($s, '%_\\').'%'))
            ->when($f['host_user_id'] ?? null, fn ($q, $id) => $q->where('host_user_id', $id))
            ->tap(fn ($q) => Sorting::apply($q, $f, self::SORTS, 'starts_at'))
            ->paginate(Pagination::perPage($request))->withQueryString();

        $summary = $this->moderationSummaries($page->getCollection());

        return response()->json(V::page($page, fn (Activity $a) => (new ActivityResource($a))->toArray($request) + $summary($a)));
    }

    /**
     * Join-request, open-report and reservation counts for a page of
     * activities in three grouped queries (not three per row).
     *
     * @param  Collection<int, Activity>  $activities
     * @return Closure(Activity): array<string, mixed>
     */
    private function moderationSummaries(Collection $activities): Closure
    {
        $ids = $activities->pluck('id')->all();
        $rideIds = $activities->map(fn (Activity $a) => $a->ride?->id)->filter()->values()->all();

        $grouped = static function (string $table, string $key, array $keys): array {
            $out = [];
            if ($keys === []) {
                return $out;
            }
            foreach (DB::table($table)->whereIn($key, $keys)->selectRaw("{$key} as k, status, count(*) as n")->groupBy($key, 'status')->get() as $row) {
                $out[(int) $row->k][(string) $row->status] = (int) $row->n;
            }

            return $out;
        };
        $requests = $grouped('join_requests', 'activity_id', $ids);
        $reservations = $grouped('ride_reservations', 'ride_id', $rideIds);
        $reports = $ids === [] ? [] : DB::table('reports')->whereIn('activity_id', $ids)->whereIn('status', ['open', 'investigating'])
            ->groupBy('activity_id')->selectRaw('activity_id, count(*) as n')->pluck('n', 'activity_id')->map(fn ($n) => (int) $n)->all();

        return static fn (Activity $a): array => ['moderation' => [
            'host_user_id' => $a->host_user_id,
            'join_requests' => (object) ($requests[$a->id] ?? []),
            'open_reports' => $reports[$a->id] ?? 0,
            'reservations' => $a->ride ? (object) ($reservations[$a->ride->id] ?? []) : null,
            'deleted' => $a->trashed(),
        ]];
    }
}

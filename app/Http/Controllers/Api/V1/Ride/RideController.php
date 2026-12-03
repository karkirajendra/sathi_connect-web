<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ride;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ride\RideRequest;
use App\Http\Requests\Ride\RideSearchRequest;
use App\Http\Resources\Activity\ActivityResource;
use App\Models\Ride\Ride;
use App\Services\Activity\ActivityQueryService;
use App\Services\Ride\RideQueryService;
use App\Services\Ride\RideService;
use App\Services\Social\HostStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Rides are presented as their activity (with the `ride` block) plus a route match for searches. */
final class RideController extends Controller
{
    public function __construct(
        private readonly RideService $rides,
        private readonly RideQueryService $queries,
        private readonly ActivityQueryService $activities,
        private readonly HostStats $hostStats,
    ) {}

    public function index(RideSearchRequest $request): JsonResponse
    {
        $page = $this->queries->search($request->user(), $request->toDto());
        $activities = $page->getCollection()->map(fn (Ride $r) => $r->activity->setRelation('ride', $r));
        $states = $this->activities->viewerStates($request->user(), $activities);
        $stats = $this->hostStats->for($activities->pluck('host_user_id')->all());

        $data = $page->getCollection()->map(function (Ride $ride) use ($states, $stats, $request): array {
            $resource = new ActivityResource($ride->activity);
            $resource->viewer = $states[$ride->activity_id] ?? null;
            $resource->hostStats = $stats[(int) $ride->activity->host_user_id] ?? null;

            return $resource->toArray($request) + ['route_match' => $ride->getAttribute('route_match')];
        });

        return response()->json([
            'data' => $data->values(),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
            'links' => ['next' => $page->nextPageUrl(), 'prev' => $page->previousPageUrl()],
        ]);
    }

    public function show(Request $request, Ride $ride): ActivityResource
    {
        // ActivityQueryService::show applies the same visibility rules (404 when hidden)
        // and loads the ride block, so the activity is fetched once.
        return $this->present($request, (int) $ride->activity_id);
    }

    public function store(RideRequest $request): JsonResponse
    {
        $ride = $this->rides->create($request->user(), $request->toDto());

        return $this->present($request, (int) $ride->activity_id)->response()->setStatusCode(201);
    }

    public function update(RideRequest $request, Ride $ride): ActivityResource
    {
        $this->rides->update($request->user(), $ride, $request->toDto());

        return $this->present($request, (int) $ride->activity_id);
    }

    private function present(Request $request, int $activityId): ActivityResource
    {
        $activity = $this->activities->show($request->user(), $activityId);
        $resource = new ActivityResource($activity);
        $resource->viewer = $this->activities->viewerStates($request->user(), [$activity])[$activity->id] ?? null;
        $resource->hostStats = $this->hostStats->for([(int) $activity->host_user_id])[(int) $activity->host_user_id] ?? null;

        return $resource;
    }
}

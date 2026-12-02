<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Activity;

use App\Http\Controllers\Controller;
use App\Http\Requests\Activity\ActivityFilterRequest;
use App\Http\Requests\Activity\ActivityRequest;
use App\Http\Requests\Activity\ItineraryRequest;
use App\Http\Requests\Activity\MyActivitiesRequest;
use App\Http\Requests\Activity\ReasonRequest;
use App\Http\Resources\Activity\ActivityResource;
use App\Models\Activity\Activity;
use App\Services\Activity\ActivityLifecycleService;
use App\Services\Activity\ActivityQueryService;
use App\Services\Activity\ActivityService;
use App\Support\Http\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class ActivityController extends Controller
{
    public function __construct(
        private readonly ActivityService $activities,
        private readonly ActivityLifecycleService $lifecycle,
        private readonly ActivityQueryService $queries,
    ) {}

    public function index(ActivityFilterRequest $request): AnonymousResourceCollection
    {
        $page = $this->queries->discover($request->user(), $request->toDto());

        return ActivityResource::collectionWithViewer($page, $this->queries->viewerStates($request->user(), $page->items()));
    }

    public function mine(MyActivitiesRequest $request): AnonymousResourceCollection
    {
        $page = $this->queries->mine($request->user(), $request->validated('role'), $request->validated('status'), $request->validated('kind'), Pagination::perPage($request));

        return ActivityResource::collectionWithViewer($page, $this->queries->viewerStates($request->user(), $page->items()));
    }

    public function show(Request $request, int $activity): ActivityResource
    {
        return $this->present($request, $this->queries->show($request->user(), $activity));
    }

    public function store(ActivityRequest $request): JsonResponse
    {
        $activity = $this->activities->create($request->user(), $request->toDto());

        return $this->present($request, $this->queries->show($request->user(), (int) $activity->id))->response()->setStatusCode(201);
    }

    public function update(ActivityRequest $request, Activity $activity): ActivityResource
    {
        $this->activities->update($request->user(), $activity, $request->toDto());

        return $this->present($request, $this->queries->show($request->user(), (int) $activity->id));
    }

    public function itinerary(ItineraryRequest $request, Activity $activity): ActivityResource
    {
        $this->activities->replaceItinerary($request->user(), $activity, $request->toDto());

        return $this->present($request, $this->queries->show($request->user(), (int) $activity->id));
    }

    public function publish(Request $request, Activity $activity): ActivityResource
    {
        $this->activities->publish($request->user(), $activity);

        return $this->present($request, $this->queries->show($request->user(), (int) $activity->id));
    }

    public function cancel(ReasonRequest $request, Activity $activity): ActivityResource
    {
        $this->lifecycle->cancel($request->user(), $activity, $request->reason());

        return $this->present($request, $this->queries->show($request->user(), (int) $activity->id));
    }

    public function complete(Request $request, Activity $activity): ActivityResource
    {
        $this->lifecycle->complete($request->user(), $activity);

        return $this->present($request, $this->queries->show($request->user(), (int) $activity->id));
    }

    private function present(Request $request, Activity $activity): ActivityResource
    {
        $resource = new ActivityResource($activity);
        $resource->viewer = $this->queries->viewerStates($request->user(), [$activity])[$activity->id] ?? null;

        return $resource;
    }
}

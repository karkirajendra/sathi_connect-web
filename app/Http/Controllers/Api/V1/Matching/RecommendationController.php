<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Matching;

use App\Http\Controllers\Controller;
use App\Http\Requests\Matching\ActivityRecommendationRequest;
use App\Http\Requests\Ride\RideSearchRequest;
use App\Http\Resources\Activity\ActivityResource;
use App\Http\Resources\User\PublicProfileResource;
use App\Http\Resources\User\UserSummaryResource;
use App\Services\Activity\ActivityQueryService;
use App\Services\Matching\RecommendationService;
use App\Services\Social\PeopleMetService;
use App\Support\Http\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Ranked, explained recommendations (blueprint §19.1). Scores are computed
 * server-side from the active configuration on every request; nothing here
 * accepts weights, scores or user IDs from the client.
 */
final class RecommendationController extends Controller
{
    public function __construct(
        private readonly RecommendationService $recommendations,
        private readonly ActivityQueryService $activities,
        private readonly PeopleMetService $met,
    ) {}

    /** Members from the viewer's completed plans who aren't connections yet. */
    public function met(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->met->forUser($request->user())->map(fn (array $row): array => [
            'user' => (new UserSummaryResource($row['user']))->toArray($request),
            'shared_plans' => $row['shared'],
            'last_plan' => $row['last_title'],
            'last_met_at' => $row['last_at'] !== '' ? Carbon::parse($row['last_at'])->toIso8601ZuluString() : null,
        ])->all()]);
    }

    public function people(Request $request): JsonResponse
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX]]);
        $result = $this->recommendations->people($request->user());

        return $this->paginate($request, $result, fn (array $item) => (new PublicProfileResource($item['model']))->toArray($request) + ['match' => $item['match']->toArray()]);
    }

    public function activities(ActivityRecommendationRequest $request): JsonResponse
    {
        $result = $this->recommendations->activities($request->user(), $request->validated('kind'),
            $request->filled('category_id') ? $request->integer('category_id') : null); // query strings arrive as text
        $states = $this->activities->viewerStates($request->user(), array_column($result['items'], 'model'));

        return $this->paginate($request, $result, function (array $item) use ($request, $states): array {
            $resource = new ActivityResource($item['model']);
            $resource->viewer = $states[$item['model']->id] ?? null;

            return $resource->toArray($request) + ['match' => $item['match']->toArray()];
        });
    }

    public function rides(RideSearchRequest $request): JsonResponse
    {
        $result = $this->recommendations->rides($request->user(), $request->toDto());

        return $this->paginate($request, $result, function (array $item) use ($request): array {
            $activity = $item['model']->activity->setRelation('ride', $item['model']);

            return (new ActivityResource($activity))->toArray($request)
                + ['route_match' => $item['route_match'], 'match' => $item['match']->toArray()];
        });
    }

    /** Pages over the already-ranked, bounded list. */
    private function paginate(Request $request, array $result, \Closure $present): JsonResponse
    {
        $perPage = Pagination::perPage($request);
        $page = max(1, (int) $request->integer('page', 1));
        $total = count($result['items']);
        $slice = array_slice($result['items'], ($page - 1) * $perPage, $perPage);

        return response()->json([
            'data' => array_map($present, $slice),
            'meta' => $result['meta'] + [
                'current_page' => $page, 'per_page' => $perPage, 'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ]);
    }
}

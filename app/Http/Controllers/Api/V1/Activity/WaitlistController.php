<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Activity;

use App\Http\Controllers\Controller;
use App\Models\Activity\Activity;
use App\Services\Activity\ActivityQueryService;
use App\Services\Activity\WaitlistService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Join or leave the line for a full plan or ride. */
final class WaitlistController extends Controller
{
    public function __construct(
        private readonly WaitlistService $waitlist,
        private readonly ActivityQueryService $queries,
    ) {}

    public function store(Request $request, int $activity): JsonResponse
    {
        $model = $this->queries->show($request->user(), $activity); // 404 when not visible

        return response()->json(['data' => ['position' => $this->waitlist->join($request->user(), $model)]], 201);
    }

    public function destroy(Request $request, int $activity): JsonResponse
    {
        $this->waitlist->leave($request->user(), Activity::query()->findOrFail($activity));

        return response()->json(['data' => ['removed' => true]]);
    }
}

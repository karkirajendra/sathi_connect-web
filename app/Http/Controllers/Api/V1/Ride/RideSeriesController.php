<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ride;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ride\RideRequest;
use App\Models\Ride\RideSeries;
use App\Services\Ride\RideSeriesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Repeating rides: create (publishes the next fortnight), list, stop. */
final class RideSeriesController extends Controller
{
    public function __construct(private readonly RideSeriesService $series) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->series->list($request->user())->all()]);
    }

    public function store(RideRequest $request): JsonResponse
    {
        $result = $this->series->create(
            $request->user(),
            $request->toDto(),
            array_map('intval', $request->validated('repeat.weekdays')),
            (string) $request->validated('repeat.until'),
        );

        return response()->json(['data' => ['id' => $result['series']->id, 'published' => $result['created']]], 201);
    }

    public function stop(Request $request, int $series): JsonResponse
    {
        $model = RideSeries::query()->where('host_user_id', $request->user()->id)->findOrFail($series);

        return response()->json(['data' => $this->series->stop($request->user(), $model)]);
    }
}

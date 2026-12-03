<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Activity;

use App\Http\Controllers\Controller;
use App\Models\Activity\Activity;
use App\Services\Activity\PlanRepeatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class PlanRepeatController extends Controller
{
    public function __construct(private readonly PlanRepeatService $repeats) {}

    public function store(Request $request, Activity $activity): JsonResponse
    {
        $data = $request->validate([
            'interval_weeks' => ['required', 'integer', Rule::in(PlanRepeatService::INTERVALS)],
            'count' => ['required', 'integer', 'min:1', 'max:'.PlanRepeatService::MAX_COPIES],
        ]);
        $ids = $this->repeats->repeat($request->user(), $activity, (int) $data['interval_weeks'], (int) $data['count']);

        return response()->json(['data' => ['created' => $ids]], 201);
    }
}

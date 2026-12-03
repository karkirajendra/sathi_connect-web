<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ride;

use App\Http\Controllers\Controller;
use App\Models\Ride\Ride;
use App\Services\Ride\RideStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Trip status for members of a ride: read the timeline, post a one-tap update. */
final class RideStatusController extends Controller
{
    public function __construct(private readonly RideStatusService $status) {}

    public function index(Request $request, Ride $ride): JsonResponse
    {
        return response()->json(['data' => $this->status->timeline($request->user(), $ride)]);
    }

    public function store(Request $request, Ride $ride): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_unique([...RideStatusService::DRIVER, ...RideStatusService::PASSENGER]))],
            'delay_minutes' => ['nullable', 'integer', Rule::in(RideStatusService::DELAYS)],
            'ride_stop_id' => ['nullable', 'integer'],
        ]);
        $this->status->post($request->user(), $ride, $data['status'], $data['delay_minutes'] ?? null, $data['ride_stop_id'] ?? null);

        return response()->json(['data' => $this->status->timeline($request->user(), $ride)], 201);
    }
}

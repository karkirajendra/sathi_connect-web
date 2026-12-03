<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ride;

use App\Http\Controllers\Controller;
use App\Models\Ride\Ride;
use App\Services\Ride\TripShareService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Members create/revoke their share link; anyone with a valid link can read the trip. */
final class TripShareController extends Controller
{
    public function __construct(private readonly TripShareService $shares) {}

    public function store(Request $request, Ride $ride): JsonResponse
    {
        return response()->json(['data' => $this->shares->create($request->user(), $ride)], 201);
    }

    public function destroy(Request $request, Ride $ride): JsonResponse
    {
        $this->shares->revoke($request->user(), $ride);

        return response()->json(['data' => ['revoked' => true]]);
    }

    public function show(string $token): JsonResponse
    {
        $trip = $this->shares->view($token);
        abort_if($trip === null, 404);

        return response()->json(['data' => $trip])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store');
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ride;

use App\Http\Controllers\Controller;
use App\Models\Ride\RideAlert;
use App\Services\Ride\RideAlertService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Saved routes: list, save (or renew) and remove the member's own ride alerts. */
final class RideAlertController extends Controller
{
    public function __construct(private readonly RideAlertService $alerts) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->alerts->list($request->user())->map($this->present(...))->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'pickup_location_id' => ['required', 'integer', 'exists:locations,id'],
            'dropoff_location_id' => ['required', 'integer', 'different:pickup_location_id', 'exists:locations,id'],
            'radius_km' => ['nullable', 'numeric', 'min:0.2', 'max:'.RideAlertService::MAX_RADIUS_KM],
            'seats' => ['nullable', 'integer', 'min:1', 'max:6'],
        ]);
        $alert = $this->alerts->save($request->user(), (int) $data['pickup_location_id'], (int) $data['dropoff_location_id'],
            (float) ($data['radius_km'] ?? 1.5), (int) ($data['seats'] ?? 1));

        return response()->json(['data' => $this->present($alert)], $alert->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, int $alert): JsonResponse
    {
        $this->alerts->delete($request->user(), $alert);

        return response()->json(['data' => ['removed' => true]]);
    }

    /** @return array<string, mixed> */
    private function present(RideAlert $alert): array
    {
        return [
            'id' => $alert->id,
            'pickup' => ['id' => $alert->pickup_location_id, 'name' => $alert->pickupLocation?->name],
            'dropoff' => ['id' => $alert->dropoff_location_id, 'name' => $alert->dropoffLocation?->name],
            'radius_km' => $alert->radius_km,
            'seats' => $alert->seats,
            'expires_at' => $alert->expires_at->toIso8601ZuluString(),
            'last_notified_at' => $alert->last_notified_at?->toIso8601ZuluString(),
            'match_count' => $alert->match_count,
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ride;

use App\Enums\Ride\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ride\SeatRequest;
use App\Http\Resources\Ride\ReservationResource;
use App\Models\Ride\Ride;
use App\Services\Activity\MembershipService;
use App\Services\Ride\RideQueryService;
use App\Support\Http\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

final class ReservationController extends Controller
{
    public function __construct(
        private readonly MembershipService $memberships,
        private readonly RideQueryService $queries,
    ) {}

    /** POST /rides/{ride}/requests — seat request (creates join request + pending reservation atomically). */
    public function store(SeatRequest $request, Ride $ride): JsonResponse
    {
        $reservation = $this->memberships->requestSeat($request->user(), $ride, $request->toDto());

        return (new ReservationResource($reservation->load(['pickupStop.location', 'dropoffStop.location'])))->response()->setStatusCode(201);
    }

    public function index(Request $request, Ride $ride): AnonymousResourceCollection
    {
        $status = $request->validate(['status' => ['nullable', Rule::enum(ReservationStatus::class)]])['status'] ?? null;

        return ReservationResource::collection($this->queries->reservationsForHost($request->user(), $ride, $status));
    }

    public function mine(Request $request): AnonymousResourceCollection
    {
        return ReservationResource::collection($this->queries->mine($request->user(), Pagination::perPage($request)));
    }
}

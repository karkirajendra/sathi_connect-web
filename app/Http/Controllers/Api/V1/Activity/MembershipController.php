<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Activity;

use App\Http\Controllers\Controller;
use App\Http\Requests\Activity\JoinActivityRequest;
use App\Http\Requests\Activity\JoinRequestListRequest;
use App\Http\Requests\Activity\ReasonRequest;
use App\Http\Resources\Activity\JoinRequestResource;
use App\Http\Resources\Activity\MemberResource;
use App\Models\Activity\Activity;
use App\Models\Activity\JoinRequest;
use App\Services\Activity\ActivityQueryService;
use App\Services\Activity\MembershipService;
use App\Support\Http\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class MembershipController extends Controller
{
    public function __construct(
        private readonly MembershipService $memberships,
        private readonly ActivityQueryService $queries,
    ) {}

    public function members(Request $request, Activity $activity): AnonymousResourceCollection
    {
        return MemberResource::collection($this->queries->members($request->user(), $activity));
    }

    public function requests(JoinRequestListRequest $request, Activity $activity): AnonymousResourceCollection
    {
        return JoinRequestResource::collection($this->queries->requestsForHost($request->user(), $activity, $request->validated('status'), Pagination::perPage($request)));
    }

    public function mine(JoinRequestListRequest $request): AnonymousResourceCollection
    {
        return JoinRequestResource::collection($this->queries->requestsFor($request->user(), $request->validated('direction'), $request->validated('status'), Pagination::perPage($request)));
    }

    public function join(JoinActivityRequest $request, Activity $activity): JsonResponse
    {
        $joinRequest = $this->memberships->requestToJoin($request->user(), $activity, $request->message());

        return (new JoinRequestResource($joinRequest->load('activity.category')))->response()->setStatusCode(201);
    }

    public function accept(Request $request, Activity $activity, JoinRequest $joinRequest): JoinRequestResource
    {
        return $this->present($this->memberships->accept($request->user(), $activity, $joinRequest));
    }

    public function reject(Request $request, Activity $activity, JoinRequest $joinRequest): JoinRequestResource
    {
        return $this->present($this->memberships->reject($request->user(), $activity, $joinRequest));
    }

    public function cancel(Request $request, Activity $activity, JoinRequest $joinRequest): JoinRequestResource
    {
        return $this->present($this->memberships->cancelRequest($request->user(), $activity, $joinRequest));
    }

    public function leave(Request $request, Activity $activity): Response
    {
        $this->memberships->leave($request->user(), $activity);

        return response()->noContent();
    }

    public function remove(ReasonRequest $request, Activity $activity, int $user): Response
    {
        $this->memberships->removeMember($request->user(), $activity, $user, $request->reason());

        return response()->noContent();
    }

    private function present(JoinRequest $joinRequest): JoinRequestResource
    {
        return new JoinRequestResource($joinRequest->load(['requester.profile', 'activity.category', 'rideReservation.pickupStop.location', 'rideReservation.dropoffStop.location']));
    }
}

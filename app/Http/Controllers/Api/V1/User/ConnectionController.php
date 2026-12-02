<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\ConnectionListRequest;
use App\Http\Requests\User\TargetUserRequest;
use App\Http\Resources\Social\ConnectionResource;
use App\Models\Social\Connection;
use App\Services\Social\ConnectionService;
use App\Support\Http\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Connection rows are authorised by the service under lock: non-endpoints get
 * 404 (existence hidden), wrong role 403, wrong state 409.
 */
final class ConnectionController extends Controller
{
    public function __construct(private readonly ConnectionService $connections) {}

    public function index(ConnectionListRequest $request): AnonymousResourceCollection
    {
        return ConnectionResource::collection($this->connections->listFor(
            $request->user(), $request->validated('status'), $request->validated('direction'), Pagination::perPage($request),
        ));
    }

    public function store(TargetUserRequest $request): JsonResponse
    {
        return $this->respond($request, $this->connections->request($request->user(), $request->targetId()), 201);
    }

    public function accept(Request $request, Connection $connection): JsonResponse
    {
        return $this->respond($request, $this->connections->accept($request->user(), $connection));
    }

    public function reject(Request $request, Connection $connection): JsonResponse
    {
        return $this->respond($request, $this->connections->reject($request->user(), $connection));
    }

    public function cancel(Request $request, Connection $connection): JsonResponse
    {
        return $this->respond($request, $this->connections->cancel($request->user(), $connection));
    }

    public function disconnect(Request $request, Connection $connection): JsonResponse
    {
        return $this->respond($request, $this->connections->disconnect($request->user(), $connection));
    }

    private function respond(Request $request, Connection $connection, int $status = 200): JsonResponse
    {
        return (new ConnectionResource($connection->load(['userLow.profile.location', 'userHigh.profile.location'])))
            ->response($request)->setStatusCode($status);
    }
}

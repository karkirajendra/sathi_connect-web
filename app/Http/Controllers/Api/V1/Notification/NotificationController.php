<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Notification;

use App\Http\Controllers\Controller;
use App\Http\Resources\Notification\NotificationResource;
use App\Services\Notification\NotificationService;
use App\Support\Http\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Shared by the user and admin portals; always the CURRENT identity's own notifications. */
final class NotificationController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filter = $request->validate(['filter' => ['nullable', 'in:read,unread'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX]])['filter'] ?? null;

        return NotificationResource::collection($this->notifications->list($request->user(), $filter, Pagination::perPage($request)))
            ->additional(['meta' => ['unread_count' => $request->user()->unreadNotifications()->count()]]);
    }

    public function read(Request $request, string $notification): NotificationResource
    {
        return new NotificationResource($this->notifications->markRead($request->user(), $notification));
    }

    public function readAll(Request $request): JsonResponse
    {
        return response()->json(['data' => ['marked' => $this->notifications->markAllRead($request->user())]]);
    }
}

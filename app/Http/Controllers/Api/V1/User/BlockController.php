<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\TargetUserRequest;
use App\Http\Resources\Social\BlockedUserResource;
use App\Services\Social\BlockService;
use App\Support\Http\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class BlockController extends Controller
{
    public function __construct(private readonly BlockService $blocks) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return BlockedUserResource::collection($this->blocks->listFor($request->user(), Pagination::perPage($request)));
    }

    public function store(TargetUserRequest $request): BlockedUserResource
    {
        return new BlockedUserResource($this->blocks->block($request->user(), $request->targetId())->load('blocked'));
    }

    public function destroy(Request $request, int $user): Response
    {
        $this->blocks->unblock($request->user(), $user);

        return response()->noContent();
    }
}

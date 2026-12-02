<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\AvatarRequest;
use App\Http\Requests\User\CloseAccountRequest;
use App\Http\Requests\User\SyncIdsRequest;
use App\Http\Requests\User\UpdatePrivacyRequest;
use App\Http\Requests\User\UpdateProfileRequest;
use App\Http\Resources\User\OwnProfileResource;
use App\Services\User\AccountClosureService;
use App\Services\User\ProfileService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Own profile only: the identity always comes from the session, never from input. */
final class ProfileController extends Controller
{
    public function __construct(
        private readonly ProfileService $profiles,
        private readonly AccountClosureService $closure,
    ) {}

    public function show(Request $request): OwnProfileResource
    {
        return new OwnProfileResource($request->user()->load(['profile.location', 'interests', 'preferredCategories']));
    }

    public function update(UpdateProfileRequest $request): OwnProfileResource
    {
        return new OwnProfileResource($this->profiles->update($request->user(), $request->toDto()));
    }

    public function privacy(UpdatePrivacyRequest $request): OwnProfileResource
    {
        return new OwnProfileResource($this->profiles->updatePrivacy($request->user(), $request->settings()));
    }

    public function interests(SyncIdsRequest $request): OwnProfileResource
    {
        return new OwnProfileResource($this->profiles->syncInterests($request->user(), $request->ids()));
    }

    public function categories(SyncIdsRequest $request): OwnProfileResource
    {
        return new OwnProfileResource($this->profiles->syncCategories($request->user(), $request->ids()));
    }

    public function storeAvatar(AvatarRequest $request): OwnProfileResource
    {
        return new OwnProfileResource($this->profiles->replaceAvatar($request->user(), $request->avatar()));
    }

    public function destroyAvatar(Request $request): OwnProfileResource
    {
        return new OwnProfileResource($this->profiles->removeAvatar($request->user()));
    }

    public function close(CloseAccountRequest $request): Response
    {
        $this->closure->close($request->user(), (string) $request->validated('password'));

        return response()->noContent();
    }
}

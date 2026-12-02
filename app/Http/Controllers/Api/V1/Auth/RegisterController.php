<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\Auth\NextAction;
use App\Enums\Auth\Portal;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\Auth\AuthStateResource;
use App\Services\Auth\AuthSessionService;
use App\Services\User\UserRegistrationService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/** POST /api/v1/user/auth/register — public users only; no admin registration exists. */
final class RegisterController extends Controller
{
    public function __construct(
        private readonly UserRegistrationService $registration,
        private readonly AuthSessionService $sessions,
    ) {}

    public function __invoke(RegisterRequest $request): JsonResponse
    {
        if ($this->sessions->otherPortalIsAuthenticated(Portal::User)) {
            throw ApiException::conflict('Sign out of the other portal first.', 'OTHER_PORTAL_ACTIVE');
        }

        $user = $this->registration->register($request->toDto());
        $this->sessions->completeLogin(Portal::User, $user);

        return (new AuthStateResource(NextAction::VerifyEmail, $user))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}

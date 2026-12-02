<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\Auth\NextAction;
use App\Enums\Auth\Portal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\MfaChallengeRequest;
use App\Http\Resources\Auth\AuthStateResource;
use App\Services\Auth\LoginService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/** Login, second-factor challenge, cancel and logout for BOTH portals. */
final class LoginController extends Controller
{
    public function __construct(private readonly LoginService $login) {}

    public function login(LoginRequest $request): AuthStateResource
    {
        $portal = Portal::fromRequest($request);
        $next = $this->login->attempt($portal, $request->toDto());

        return new AuthStateResource($next, $this->identityFor($portal, $next));
    }

    public function challenge(MfaChallengeRequest $request): AuthStateResource
    {
        $portal = Portal::fromRequest($request);
        $next = $this->login->completeChallenge($portal, $request->toDto());

        return new AuthStateResource($next, $this->identityFor($portal, $next));
    }

    public function cancel(): Response
    {
        $this->login->cancelPending();

        return response()->noContent();
    }

    public function logout(Request $request): Response
    {
        $this->login->logout(Portal::fromRequest($request));

        return response()->noContent();
    }

    private function identityFor(Portal $portal, NextAction $next): mixed
    {
        return in_array($next, [NextAction::Authenticated, NextAction::VerifyEmail], true)
            ? Auth::guard($portal->guard())->user()
            : null;
    }
}

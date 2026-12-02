<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\Auth\Portal;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\MfaCodeRequest;
use App\Http\Resources\Auth\AuthStateResource;
use App\Http\Resources\Auth\MfaStatusResource;
use App\Models\User\User;
use App\Notifications\Auth\SecurityAlertNotification;
use App\Services\Auth\AuthSessionService;
use App\Services\Auth\MfaEnrollmentFlow;
use App\Services\Auth\MfaService;
use App\Services\Auth\ReauthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class MfaController extends Controller
{
    public function __construct(
        private readonly MfaEnrollmentFlow $enrollment,
        private readonly MfaService $mfa,
        private readonly ReauthService $reauth,
        private readonly AuthSessionService $sessions,
    ) {}

    public function status(Request $request): MfaStatusResource
    {
        return new MfaStatusResource($request->user());
    }

    /** One-time secret + locally rendered QR; response is no-store. */
    public function enroll(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->enrollment->start(Portal::fromRequest($request))]);
    }

    public function confirm(MfaCodeRequest $request): AuthStateResource
    {
        [$next, $identity, $codes] = $this->enrollment->confirm(Portal::fromRequest($request), $request->code());

        return new AuthStateResource($next, $identity, $codes);
    }

    /** Step-up: fresh TOTP for sensitive operations. */
    public function confirmCode(MfaCodeRequest $request): Response
    {
        $this->reauth->confirmMfa(Portal::fromRequest($request), $request->user(), $request->code());

        return response()->noContent();
    }

    public function regenerateRecoveryCodes(Request $request): JsonResponse
    {
        $portal = Portal::fromRequest($request);
        $this->reauth->requireRecentPassword($portal);
        $this->reauth->requireRecentMfaIfEnabled($portal, $request->user());

        if (! $request->user()->is_mfa_enabled) {
            throw ApiException::conflict('Two-factor authentication is not enabled.', 'MFA_NOT_ENABLED');
        }

        return response()->json(['data' => ['recovery_codes' => $this->mfa->regenerateRecoveryCodes($request->user())]]);
    }

    /** User portal only (route not registered for admins): admin MFA cannot be self-disabled. */
    public function disable(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->reauth->requireRecentPassword(Portal::User);
        $this->reauth->requireRecentMfaIfEnabled(Portal::User, $user);

        if (! $user->is_mfa_enabled) {
            throw ApiException::conflict('Two-factor authentication is not enabled.', 'MFA_NOT_ENABLED');
        }

        $this->mfa->disable($user);
        $this->sessions->revokeAllSessions($user);
        $this->sessions->renewCurrent(Portal::User, $user);
        $user->notify(new SecurityAlertNotification('mfa_disabled'));

        return response()->noContent();
    }
}

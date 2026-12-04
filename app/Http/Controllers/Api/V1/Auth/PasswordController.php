<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\Auth\Portal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\ConfirmPasswordRequest;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Services\Auth\PasswordService;
use App\Services\Auth\ReauthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class PasswordController extends Controller
{
    public function __construct(
        private readonly PasswordService $passwords,
        private readonly ReauthService $reauth,
    ) {}

    /** Neutral response whether or not the account exists. */
    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        $this->passwords->sendResetLink(Portal::fromRequest($request), $request->email());

        return response()->json(['message' => 'If an account exists for that email, a reset link has been sent.']);
    }

    /**
     * Signed in but forgot the current password (Settings → Security): email a
     * reset link to the account's own address. No email is taken from the
     * request, so it can never target another account.
     */
    public function sendOwnResetLink(Request $request): JsonResponse
    {
        $this->passwords->sendResetLink(Portal::fromRequest($request), (string) $request->user()->email);

        return response()->json(['message' => 'We emailed you a link to set a new password.']);
    }

    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $this->passwords->reset(Portal::fromRequest($request), $request->toDto());

        return response()->json(['message' => 'Password reset. Sign in with your new password.']);
    }

    public function change(ChangePasswordRequest $request): Response
    {
        $this->passwords->change(Portal::fromRequest($request), $request->user(), $request->toDto());

        return response()->noContent();
    }

    public function confirm(ConfirmPasswordRequest $request): Response
    {
        $this->reauth->confirmPassword(Portal::fromRequest($request), $request->user(), $request->password());

        return response()->noContent();
    }
}

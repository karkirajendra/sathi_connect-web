<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\Auth\Portal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangeEmailRequest;
use App\Services\Auth\EmailVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class EmailController extends Controller
{
    public function __construct(private readonly EmailVerificationService $emails) {}

    public function resend(Request $request): JsonResponse
    {
        $this->emails->resend($request->user());

        return response()->json(['message' => 'Verification link sent.'], 202);
    }

    public function change(ChangeEmailRequest $request): JsonResponse
    {
        $this->emails->change(Portal::fromRequest($request), $request->user(), $request->toDto());

        return response()->json(['message' => 'Email updated. Check your new inbox to verify it.']);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\IdentitySubmissionRequest;
use App\Http\Resources\Identity\IdentityVerificationView;
use App\Services\Identity\IdentityVerificationService;
use App\Support\Http\PrivateFileResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Member side: own verification status, submission and own document images. */
final class IdentityVerificationController extends Controller
{
    public function __construct(private readonly IdentityVerificationService $identity) {}

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $latest = $this->identity->latestFor($user);

        return response()->json(['data' => [
            'verified' => $user->identity_verified_at !== null,
            'verified_at' => $user->identity_verified_at?->toIso8601ZuluString(),
            'mobile' => $user->mobile,
            'can_submit' => $user->identity_verified_at === null && $latest?->status->value !== 'pending',
            'latest' => $latest ? IdentityVerificationView::forOwner($latest) : null,
        ]]);
    }

    public function store(IdentitySubmissionRequest $request): JsonResponse
    {
        $verification = $this->identity->submit($request->user(), $request->toDto());

        return response()->json(['data' => IdentityVerificationView::forOwner($verification)], Response::HTTP_CREATED);
    }

    public function file(Request $request, int $file): Response
    {
        $model = $this->identity->ownFile($request->user(), $file);

        return PrivateFileResponse::image($this->identity->readFile($model), $model->mime);
    }
}

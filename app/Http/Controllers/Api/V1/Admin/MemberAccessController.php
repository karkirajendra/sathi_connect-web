<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\User\User;
use App\Services\Admin\MemberPasswordService;
use App\Services\Auth\ImpersonationService;
use App\Support\Auth\PasswordRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Staff access to a member's account (owner decision 2026-12-04):
 * set a new emailed password, or open a read-only staff view as the member.
 * Both need their own permission, a reason and a fresh MFA confirmation.
 */
final class MemberAccessController extends Controller
{
    public function password(Request $request, User $user, MemberPasswordService $passwords): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'generate' => ['required', 'boolean'],
            'password' => $request->boolean('generate') ? ['prohibited'] : PasswordRules::new(),
        ]);

        $generated = $passwords->set($request->user(), $user, $data['generate'] ? null : $data['password'], trim($data['reason']));

        return response()->json(['data' => [
            'emailed_to' => $user->email,
            'generated' => $generated,
            'must_change' => true,
        ]]);
    }

    public function impersonate(Request $request, User $user, ImpersonationService $impersonation): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        return response()->json(['data' => [
            'url' => $impersonation->issue($request->user(), $user, trim($data['reason'])),
            'link_seconds' => ImpersonationService::LINK_SECONDS,
            'session_minutes' => ImpersonationService::SESSION_MINUTES,
        ]]);
    }
}

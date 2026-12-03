<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\User\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `user.identity`: hosting, joining, ride offers/requests, connecting and
 * messaging require staff-approved identity verification. Browsing, profile
 * completion, reports and blocks stay available (safety tools are never gated).
 */
final class EnsureIdentityVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->identity_verified_at === null) {
            throw ApiException::forbidden('Verify your identity to do this. Upload your documents from the Verification page.', 'IDENTITY_VERIFICATION_REQUIRED');
        }

        return $next($request);
    }
}

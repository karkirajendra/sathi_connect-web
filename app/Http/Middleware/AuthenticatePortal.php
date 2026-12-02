<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Auth\Portal;
use App\Exceptions\ApiException;
use App\Services\Auth\AuthSessionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `portal.auth`: every protected request re-validates the session against
 * the CURRENT account state (identity class, active, not deleted,
 * auth_version, admin MFA, idle/absolute timeout). Pending-MFA sessions never
 * pass. `$request->user()` resolves to the portal's identity only.
 */
final class AuthenticatePortal
{
    public function __construct(private readonly AuthSessionService $sessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $portal = Portal::fromRequest($request);
        [$identity, $failure] = $this->sessions->authenticated($portal);

        if ($identity === null) {
            throw ApiException::unauthenticated((string) $failure);
        }

        $request->setUserResolver(static fn () => $identity);

        return $next($request);
    }
}

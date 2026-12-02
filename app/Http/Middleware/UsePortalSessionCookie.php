<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Auth\Portal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs BEFORE StartSession: each portal host gets its own host-only session
 * cookie name, so a portal session can never be presented on the admin host
 * (and vice versa) even if a browser shares cookies across hosts.
 */
final class UsePortalSessionCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        $portal = $request->getHost() === Portal::Admin->host() ? Portal::Admin : Portal::User;

        config([
            'session.cookie' => config("sathi.portals.{$portal->value}.session_cookie"),
            'session.domain' => null, // host-only
        ]);

        return $next($request);
    }
}

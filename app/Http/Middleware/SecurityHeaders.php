<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Auth\Portal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline security headers (Apache mod_headers is not enabled locally, so
 * the application sets them). A full CSP for the Vue pages is added with the
 * frontend (Phase 8) once asset origins are known.
 */
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
        ];

        // User-portal pages may ask for the browser location once ("near me"); everything else may not.
        if (! $request->is('api/*') && $request->getHost() === Portal::User->host()) {
            $headers['Permissions-Policy'] = 'camera=(), microphone=(), geolocation=(self), payment=()';
        }

        if ($request->is('api/*')) {
            $headers['Content-Security-Policy'] = "default-src 'none'; frame-ancestors 'none'";
            $headers['Cache-Control'] = 'no-store, private';
        }

        if ($request->isSecure()) {
            // Browsers ignore COOP on plain HTTP (console warning), so send it only over HTTPS.
            $headers['Cross-Origin-Opener-Policy'] = 'same-origin';
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        foreach ($headers as $name => $value) {
            $response->headers->set($name, $value);
        }

        return $response;
    }
}

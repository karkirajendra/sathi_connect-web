<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Auth\Portal;
use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `portal:user|admin` binds the route group to one identity portal and to
 * that portal's hostname. Admin APIs do not exist on the public host and
 * user APIs do not exist on the admin host (404, nothing to probe).
 */
final class EnsurePortal
{
    public function handle(Request $request, Closure $next, string $portal): Response
    {
        $portal = Portal::from($portal);

        if ($request->getHost() !== $portal->host()) {
            throw new ApiException('Resource not found.', 'NOT_FOUND', Response::HTTP_NOT_FOUND);
        }

        $request->attributes->set(Portal::REQUEST_ATTRIBUTE, $portal);

        return $next($request);
    }
}

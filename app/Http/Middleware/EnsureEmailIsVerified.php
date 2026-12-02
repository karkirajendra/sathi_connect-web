<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use Closure;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** `portal.verified`: use after `portal.auth`. */
final class EnsureEmailIsVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $identity = $request->user();

        if (! $identity instanceof MustVerifyEmail || ! $identity->hasVerifiedEmail()) {
            throw ApiException::forbidden('Verify your email address to continue.', 'EMAIL_NOT_VERIFIED');
        }

        return $next($request);
    }
}

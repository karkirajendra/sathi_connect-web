<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\User\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `user.adult`: participation features require the 18+ self-declaration
 * (blueprint §1.2, §15). Profile completion routes do not use it.
 */
final class EnsureAdultConfirmed
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->profile()->whereNotNull('adult_confirmed_at')->exists()) {
            throw ApiException::forbidden('Confirm that you are 18 or older in your profile to continue.', 'ADULT_CONFIRMATION_REQUIRED');
        }

        return $next($request);
    }
}

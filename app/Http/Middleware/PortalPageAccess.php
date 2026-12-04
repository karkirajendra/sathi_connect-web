<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Auth\Portal;
use App\Models\User\User;
use App\Services\Auth\AuthSessionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `page:{any|guest|auth|verified|member}` — access gate for user-portal HTML pages
 * (Inertia). The JSON API keeps its own `portal.auth` / `portal.verified` /
 * `user.adult` middleware and remains the real authority; this only sends a
 * browser to the right screen instead of rendering a page that would 401/403:
 *
 *  - any      everyone (public website); a valid session is still resolved;
 *  - guest    signed-in users go to the dashboard (login/register screens);
 *  - auth     guests go to /login?redirect=…;
 *  - verified + unverified email goes to /email/verify;
 *  - member   + missing 18+ declaration goes to /app/onboarding;
 *  - identity + identity documents not yet approved by staff go to
 *               /app/verification (hosting, rides, Find Sathi, connections,
 *               requests and messages are hidden until then).
 *
 * Redirect targets are fixed internal paths; `redirect` is only ever the
 * current request's own path, never caller-controlled input.
 */
final class PortalPageAccess
{
    private const array LEVELS = ['guest' => 0, 'auth' => 1, 'verified' => 2, 'member' => 3, 'identity' => 4];

    public function __construct(private readonly AuthSessionService $sessions) {}

    public function handle(Request $request, Closure $next, string $level = 'member'): Response
    {
        [$user] = $this->sessions->authenticated(Portal::User);

        if ($level === 'any') {
            if ($user instanceof User) {
                $request->setUserResolver(static fn () => $user);
            }

            return $next($request);
        }

        $required = self::LEVELS[$level] ?? self::LEVELS['member'];

        if ($required === self::LEVELS['guest']) {
            return $user instanceof User ? redirect('/app/dashboard') : $next($request);
        }

        if (! $user instanceof User) {
            $query = $request->getQueryString();

            return redirect('/login?'.http_build_query(['redirect' => '/'.ltrim($request->path(), '/').($query ? '?'.$query : '')]));
        }

        $request->setUserResolver(static fn () => $user);

        // Staff gave this member a temporary password: they choose their own first.
        if ($user->password_must_change && ! $this->sessions->isImpersonating() && $request->path() !== 'app/settings/security') {
            return redirect('/app/settings/security?password=required');
        }

        if ($required >= self::LEVELS['verified'] && ! $user->hasVerifiedEmail()) {
            return redirect('/email/verify');
        }

        if ($required >= self::LEVELS['member'] && ! $user->profile()->whereNotNull('adult_confirmed_at')->exists()) {
            return redirect('/app/onboarding');
        }

        if ($required >= self::LEVELS['identity'] && $user->identity_verified_at === null) {
            return redirect('/app/verification?locked=1');
        }

        return $next($request);
    }
}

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

    /** Routes a staff view may still call (leaving it). */
    private const array IMPERSONATION_ALLOWED_WRITES = ['user.impersonation.exit', 'user.auth.logout'];

    /** Private conversation content stays hidden from staff, even in a staff view. */
    private const array IMPERSONATION_BLOCKED_READS = ['user.conversations.messages.index', 'user.conversations.show'];

    /** What a member who must change their password can still reach. */
    private const array PASSWORD_CHANGE_ALLOWED = ['user.auth.password.change', 'user.auth.logout', 'user.auth.me', 'user.auth.session', 'user.auth.confirm-password', 'user.auth.confirm-mfa', 'user.auth.mfa.status', 'user.impersonation.exit'];

    public function handle(Request $request, Closure $next): Response
    {
        $portal = Portal::fromRequest($request);
        [$identity, $failure] = $this->sessions->authenticated($portal);

        if ($identity === null) {
            throw ApiException::unauthenticated((string) $failure);
        }

        $request->setUserResolver(static fn () => $identity);

        if ($portal === Portal::User) {
            $this->guardUserSession($request, $identity);
        }

        return $next($request);
    }

    private function guardUserSession(Request $request, mixed $identity): void
    {
        $route = (string) $request->route()?->getName();

        if ($this->sessions->isImpersonating()) {
            if (in_array($route, self::IMPERSONATION_BLOCKED_READS, true)) {
                throw ApiException::forbidden('Private messages are hidden in the staff view.', 'IMPERSONATION_PRIVATE');
            }
            if (! $request->isMethodSafe() && ! in_array($route, self::IMPERSONATION_ALLOWED_WRITES, true)) {
                throw ApiException::forbidden('The staff view is read-only.', 'IMPERSONATION_READ_ONLY');
            }

            return;
        }

        if ($identity->password_must_change && ! in_array($route, self::PASSWORD_CHANGE_ALLOWED, true)) {
            throw ApiException::forbidden('Choose a new password to continue.', 'PASSWORD_CHANGE_REQUIRED');
        }
    }
}

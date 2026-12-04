<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\Auth\Portal;
use App\Models\AdminUser\AdminUser;
use App\Models\User\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Single owner of authentication session state (blueprint §12.1):
 *
 *  - pending first-factor state (MFA challenge / admin enrollment) that is
 *    NOT a guard login;
 *  - full guard login with the identity's auth_version pinned in session;
 *  - validation of every authenticated request (identity class, active,
 *    not deleted, version, admin MFA, idle/absolute timeouts);
 *  - recent password / MFA confirmation markers;
 *  - revocation (auth_version bump) and logout of both guards.
 */
final class AuthSessionService
{
    private const string PENDING = 'sathi.pending_auth';

    public function __construct(
        private readonly Session $session,
        private readonly AuditLogger $audit,
    ) {}

    // ---------------------------------------------------------------- pending

    public function beginPending(Portal $portal, User|AdminUser $identity, string $stage): void
    {
        $this->resetForNewIdentity();

        $this->session->put(self::PENDING, [
            'portal' => $portal->value,
            'id' => (int) $identity->getKey(),
            'auth_version' => (int) $identity->auth_version,
            'stage' => $stage,
            'expires_at' => now()->addSeconds((int) config('sathi.auth.pending_mfa_ttl_seconds'))->getTimestamp(),
            'attempts' => 0,
        ]);
    }

    /**
     * The pending identity, re-validated (active, same auth_version, not
     * expired). Invalid pending state is cleared.
     */
    public function pendingIdentity(Portal $portal, ?string $stage = null): User|AdminUser|null
    {
        $pending = $this->session->get(self::PENDING);

        if (! is_array($pending) || $pending['portal'] !== $portal->value) {
            return null;
        }

        if ($pending['expires_at'] < now()->getTimestamp()
            || $pending['attempts'] >= (int) config('sathi.auth.pending_mfa_max_attempts')) {
            $this->clearPending();

            return null;
        }

        if ($stage !== null && $pending['stage'] !== $stage) {
            return null;
        }

        /** @var User|AdminUser|null $identity */
        $identity = $portal->model()::query()->find($pending['id']);

        if ($identity === null || ! $identity->isActiveAccount() || (int) $identity->auth_version !== (int) $pending['auth_version']) {
            $this->clearPending();

            return null;
        }

        return $identity;
    }

    public function pendingStage(Portal $portal): ?string
    {
        $pending = $this->session->get(self::PENDING);

        return is_array($pending) && $pending['portal'] === $portal->value ? $pending['stage'] : null;
    }

    /** Counts a failed second-factor attempt; the challenge dies at the limit. */
    public function recordFailedPendingAttempt(): void
    {
        $pending = $this->session->get(self::PENDING);

        if (is_array($pending)) {
            $pending['attempts']++;
            $this->session->put(self::PENDING, $pending);
        }
    }

    public function clearPending(): void
    {
        $this->session->forget(self::PENDING);
    }

    // ------------------------------------------------------------ full login

    public function completeLogin(Portal $portal, User|AdminUser $identity): void
    {
        // Reload: a freshly created model lacks DB defaults (auth_version = 1),
        // and pinning a wrong version would revoke this session immediately.
        $identity->refresh();

        $this->clearPending();
        $this->session->forget($this->key($portal, ''));
        $this->session->migrate(true);

        Auth::guard($portal->guard())->login($identity);

        $now = now()->getTimestamp();
        $this->session->put($this->key($portal, 'version'), (int) $identity->auth_version);
        $this->session->put($this->key($portal, 'authenticated_at'), $now);
        $this->session->put($this->key($portal, 'last_activity'), $now);

        $identity->forceFill(['last_login_at' => now(), 'last_seen_at' => now()])->saveQuietly();

        $this->audit->record($portal->value.'.login', $identity, $identity);
    }

    /**
     * The fully authenticated identity for this portal, or null after
     * invalidating the guard when any session rule fails. Also refreshes the
     * idle timer.
     *
     * @return array{0: User|AdminUser|null, 1: string|null} identity, failure code
     */
    public function authenticated(Portal $portal): array
    {
        $guard = Auth::guard($portal->guard());
        $cached = $guard->user();

        // Always judge the CURRENT database state: a guard may hold a model
        // loaded earlier in a long-lived process (stale auth_version/is_active).
        $identity = $cached?->newQuery()->find($cached->getKey());

        if ($identity === null) {
            if ($cached !== null) {
                $this->logoutGuard($portal);
            }

            return [null, 'UNAUTHENTICATED'];
        }

        $guard->setUser($identity);

        $failure = match (true) {
            ! $portal->owns($identity) => 'UNAUTHENTICATED',
            ! $identity->isActiveAccount() => 'ACCOUNT_INACTIVE',
            (int) $this->session->get($this->key($portal, 'version'), -1) !== (int) $identity->auth_version => 'SESSION_REVOKED',
            $this->expired($portal) => 'SESSION_EXPIRED',
            $portal->mfaMandatory() && ! $identity->is_mfa_enabled => 'MFA_REQUIRED',
            $portal === Portal::User && $this->impersonationExpired() => 'IMPERSONATION_ENDED',
            default => null,
        };

        if ($failure !== null) {
            if ($failure === 'IMPERSONATION_ENDED') {
                $this->session->forget(ImpersonationService::SESSION_KEY);
            }
            $this->logoutGuard($portal);

            return [null, $failure];
        }

        $this->touch($portal, $identity);

        return [$identity, null];
    }

    /** Store the identity's new auth_version so THIS session survives a revocation it caused. */
    public function renewCurrent(Portal $portal, User|AdminUser $identity): void
    {
        $this->session->migrate(true);
        $this->session->put($this->key($portal, 'version'), (int) $identity->auth_version);
    }

    /** Logically invalidates every session of the identity (blueprint §12.1). */
    public function revokeAllSessions(User|AdminUser $identity): void
    {
        DB::table($identity->getTable())->where('id', $identity->getKey())->update([
            'auth_version' => DB::raw('auth_version + 1'),
            'remember_token' => Str::random(60),
        ]);

        $identity->refresh();
    }

    public function logout(): void
    {
        foreach (Portal::cases() as $portal) {
            Auth::guard($portal->guard())->logout();
        }

        $this->session->invalidate();
        $this->session->regenerateToken();
    }

    // ---------------------------------------------------- recent confirmation

    public function markPasswordConfirmed(Portal $portal): void
    {
        $this->session->put($this->key($portal, 'password_confirmed_at'), now()->getTimestamp());
    }

    public function markMfaConfirmed(Portal $portal): void
    {
        $this->session->put($this->key($portal, 'mfa_confirmed_at'), now()->getTimestamp());
    }

    public function hasRecentPassword(Portal $portal): bool
    {
        return $this->isRecent($this->session->get($this->key($portal, 'password_confirmed_at')));
    }

    public function hasRecentMfa(Portal $portal): bool
    {
        return $this->isRecent($this->session->get($this->key($portal, 'mfa_confirmed_at')));
    }

    // ---------------------------------------------------------------- helpers

    public function otherPortalIsAuthenticated(Portal $portal): bool
    {
        return Auth::guard($portal->other()->guard())->check();
    }

    /** True while staff are viewing the member portal as this member (see ImpersonationService). */
    public function isImpersonating(): bool
    {
        return is_array($this->session->get(ImpersonationService::SESSION_KEY));
    }

    private function impersonationExpired(): bool
    {
        $state = $this->session->get(ImpersonationService::SESSION_KEY);

        return is_array($state) && now()->getTimestamp() >= (int) ($state['expires_at'] ?? 0);
    }

    private function touch(Portal $portal, User|AdminUser $identity): void
    {
        $this->session->put($this->key($portal, 'last_activity'), now()->getTimestamp());
        if ($this->isImpersonating()) {
            return; // a staff view must not look like the member was online
        }

        $interval = (int) config('sathi.auth.last_seen_write_interval_seconds');
        if ($identity->last_seen_at === null || $identity->last_seen_at->lt(now()->subSeconds($interval))) {
            DB::table($identity->getTable())->where('id', $identity->getKey())->update(['last_seen_at' => now()]);
        }
    }

    private function expired(Portal $portal): bool
    {
        $now = now()->getTimestamp();
        $idle = config("sathi.portals.{$portal->value}.idle_timeout_minutes");
        $absolute = config("sathi.portals.{$portal->value}.absolute_timeout_minutes");
        $lastActivity = (int) $this->session->get($this->key($portal, 'last_activity'), 0);
        $authenticatedAt = (int) $this->session->get($this->key($portal, 'authenticated_at'), 0);

        return ($idle !== null && $now - $lastActivity > (int) $idle * 60)
            || ($absolute !== null && $now - $authenticatedAt > (int) $absolute * 60);
    }

    private function isRecent(mixed $timestamp): bool
    {
        return is_int($timestamp) && now()->getTimestamp() - $timestamp <= (int) config('sathi.auth.reauth_seconds');
    }

    private function logoutGuard(Portal $portal): void
    {
        Auth::guard($portal->guard())->logout();
        $this->session->forget($this->key($portal, ''));
    }

    /** Entering a new identity: no stale guard, challenge or marker survives. */
    private function resetForNewIdentity(): void
    {
        foreach (Portal::cases() as $portal) {
            Auth::guard($portal->guard())->logout();
            $this->session->forget($this->key($portal, ''));
        }
        $this->clearPending();
        $this->session->forget(MfaService::ENROLLMENT);
        $this->session->migrate(true);
    }

    private function key(Portal $portal, string $name): string
    {
        return rtrim("sathi.auth.{$portal->value}.{$name}", '.');
    }
}

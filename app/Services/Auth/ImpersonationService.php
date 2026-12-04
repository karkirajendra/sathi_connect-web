<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\Auth\Portal;
use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\User\User;
use App\Services\Audit\AuditLogger;
use App\Support\Rbac\AdminPermissions;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * "Log in as" a member: a staff view of the member portal (owner decision
 * 2026-12-04, deviation D7 in docs/architecture.md).
 *
 * The admin and member portals live on different hosts with separate cookies,
 * so the admin API issues a one-time link (random token, stored only as a
 * SHA-256 hash, valid 60 seconds, usable once). Opening it on the member host
 * starts a session that is:
 *  - READ-ONLY: every write is refused (AuthenticatePortal);
 *  - without private messages: conversation message lists are refused, so
 *    staff still cannot read chats;
 *  - limited to 30 minutes, with a banner and an "Exit" button;
 *  - fully audited (issued, started, ended) and invisible in the member's
 *    own last-login / last-seen times.
 */
final class ImpersonationService
{
    public const string SESSION_KEY = 'sathi.impersonation';

    public const int LINK_SECONDS = 60;

    public const int SESSION_MINUTES = 30;

    public function __construct(
        private readonly Session $session,
        private readonly ReauthService $reauth,
        private readonly AuditLogger $audit,
    ) {}

    /** Admin side: returns the one-time URL on the member portal. */
    public function issue(AdminUser $admin, User $member, string $reason): string
    {
        $this->reauth->requireRecentMfaIfEnabled(Portal::Admin, $admin);
        if (! $member->isActiveAccount()) {
            throw ApiException::conflict('Only active accounts can be viewed as the member.', 'ACCOUNT_INACTIVE');
        }

        $token = Str::random(48);
        Cache::put($this->cacheKey($token), ['admin_id' => $admin->id, 'user_id' => $member->id, 'reason' => $reason], self::LINK_SECONDS);
        $this->audit->record('admin.user.impersonation_issued', $admin, $member, ['reason' => $reason]);

        return Portal::User->url('/impersonate/'.$token);
    }

    /** Member host: consume the link and start the staff view. Null when the link is invalid or used. */
    public function start(string $token): ?User
    {
        $grant = Cache::pull($this->cacheKey($token));
        if (! is_array($grant)) {
            return null;
        }
        $admin = AdminUser::query()->find($grant['admin_id']);
        $member = User::query()->find($grant['user_id']);
        if ($admin === null || $member === null || ! $admin->isActiveAccount() || ! $member->isActiveAccount()
            || ! $admin->hasPermission(AdminPermissions::USERS_IMPERSONATE)) {
            return null;
        }

        // Fresh session for the member host: nothing of a previous login survives.
        foreach (Portal::cases() as $portal) {
            Auth::guard($portal->guard())->logout();
            $this->session->forget("sathi.auth.{$portal->value}");
        }
        $this->session->migrate(true);
        Auth::guard(Portal::User->guard())->login($member);

        $now = now()->getTimestamp();
        $this->session->put('sathi.auth.user.version', (int) $member->auth_version);
        $this->session->put('sathi.auth.user.authenticated_at', $now);
        $this->session->put('sathi.auth.user.last_activity', $now);
        $this->session->put(self::SESSION_KEY, [
            'admin_id' => $admin->id,
            'admin_name' => trim($admin->first_name.' '.$admin->last_name),
            'expires_at' => now()->addMinutes(self::SESSION_MINUTES)->getTimestamp(),
        ]);
        $this->audit->record('admin.user.impersonation_started', $admin, $member, ['reason' => $grant['reason']]);

        return $member;
    }

    /** @return array{admin_id: int, admin_name: string, expires_at: int}|null */
    public function current(): ?array
    {
        $state = $this->session->get(self::SESSION_KEY);

        return is_array($state) ? $state : null;
    }

    public function expired(): bool
    {
        $state = $this->current();

        return $state !== null && now()->getTimestamp() >= (int) $state['expires_at'];
    }

    /** Ends the staff view (exit button, expiry or logout). */
    public function end(?User $member, string $why = 'exit'): void
    {
        $state = $this->current();
        if ($state === null) {
            return;
        }
        $admin = AdminUser::query()->find($state['admin_id']);
        $this->audit->record('admin.user.impersonation_ended', $admin, $member, ['reason' => $why]);
        Auth::guard(Portal::User->guard())->logout();
        $this->session->invalidate();
        $this->session->regenerateToken();
    }

    private function cacheKey(string $token): string
    {
        return 'impersonation:'.hash('sha256', $token);
    }
}

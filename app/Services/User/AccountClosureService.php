<?php

declare(strict_types=1);

namespace App\Services\User;

use App\Enums\Auth\Portal;
use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\User\User;
use App\Services\Activity\ActivityLifecycleService;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\AuthSessionService;
use App\Services\Auth\ReauthService;
use App\Services\Social\ConnectionService;
use App\Services\Social\UserLocks;
use Illuminate\Support\Facades\DB;

/**
 * Self-service account closure (blueprint §15): password + recent MFA where
 * enabled. Deactivates and soft-deletes the account, leaves discovery, ends
 * connections/direct chats, revokes every session. Data is RETAINED for the
 * documented retention/moderation period; anonymisation is a separate reviewed
 * process. Future hosted activities are cancelled and future memberships,
 * seats and pending requests are withdrawn (history kept).
 */
final class AccountClosureService
{
    public function __construct(
        private readonly ReauthService $reauth,
        private readonly AuthSessionService $sessions,
        private readonly ConnectionService $connections,
        private readonly UserLocks $locks,
        private readonly ActivityLifecycleService $activities,
        private readonly AuditLogger $audit,
    ) {}

    public function close(User $user, #[\SensitiveParameter] string $password): void
    {
        $this->reauth->assertPassword($user, $password);
        $this->reauth->requireRecentMfaIfEnabled(Portal::User, $user);

        DB::transaction(function () use ($user): void {
            $this->shutDown($user, 'The host closed their account.');
            $this->audit->record('user.account.closed', $user, $user);
        });

        $this->sessions->logout();
    }

    /**
     * Staff close a member's account (owner request 2026-12-04): same effects
     * as self-closure, attributed to the admin with a reason. Needs fresh MFA.
     */
    public function closeByStaff(AdminUser $admin, User $user, string $reason): void
    {
        $this->reauth->requireRecentMfaIfEnabled(Portal::Admin, $admin);
        if ($user->trashed()) {
            throw ApiException::conflict('This account is already closed.', 'ACCOUNT_CLOSED');
        }

        DB::transaction(function () use ($admin, $user, $reason): void {
            $this->shutDown($user, 'The host account was closed.');
            $this->audit->record('admin.user.closed', $admin, $user, ['reason' => $reason]);
        });
    }

    /** Shared closure steps; the caller owns the transaction. */
    private function shutDown(User $user, string $hostMessage): void
    {
        $this->locks->lock((int) $user->id);
        $this->activities->withdrawUser($user, $hostMessage);
        $this->connections->endAllFor($user);
        $user->profile?->forceFill(['discovery_enabled' => false, 'show_area' => false])->save();
        $user->forceFill(['is_active' => false])->save();
        $this->sessions->revokeAllSessions($user);
        $user->delete();
    }
}

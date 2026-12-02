<?php

declare(strict_types=1);

namespace App\Services\User;

use App\Enums\Auth\Portal;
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
            $this->locks->lock((int) $user->id);
            $this->activities->withdrawUser($user, 'The host closed their account.');
            $this->connections->endAllFor($user);
            $user->profile?->forceFill(['discovery_enabled' => false, 'show_area' => false])->save();
            $user->forceFill(['is_active' => false])->save();
            $this->sessions->revokeAllSessions($user);
            $user->delete();
            $this->audit->record('user.account.closed', $user, $user);
        });

        $this->sessions->logout();
    }
}

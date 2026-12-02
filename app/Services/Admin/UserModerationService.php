<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\Safety\ModerationActionType;
use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\Safety\Report;
use App\Models\User\User;
use App\Services\Activity\ActivityLifecycleService;
use App\Services\Auth\AuthSessionService;
use App\Services\Social\UserLocks;
use App\Support\Database\Tx;

/**
 * Suspension (blueprint §12.4): revokes every session immediately, cancels
 * future hosted activities and withdraws future seats/memberships/requests
 * (via the same domain services users go through), preserves history.
 * Restoration re-enables the account only: nothing cancelled is resurrected.
 */
final class UserModerationService
{
    public function __construct(
        private readonly UserLocks $locks,
        private readonly AuthSessionService $sessions,
        private readonly ActivityLifecycleService $activities,
        private readonly ModerationRecorder $recorder,
    ) {}

    public function suspend(AdminUser $admin, User $user, string $reason, ?Report $report): User
    {
        return Tx::run(function () use ($admin, $user, $reason, $report): User {
            $locked = $this->locks->lock((int) $user->id) ?? throw new ApiException('Resource not found.', 'NOT_FOUND', 404);
            if (! $locked->is_active) {
                throw ApiException::conflict('This account is already suspended.', 'ALREADY_SUSPENDED');
            }

            $locked->forceFill(['is_active' => false])->save();
            $this->sessions->revokeAllSessions($locked);
            $this->activities->withdrawUser($locked, 'The host account was suspended.');
            $this->recorder->record($admin, ModerationActionType::UserSuspended, $locked, $reason, 'active', 'suspended', $report);

            return $locked->refresh();
        });
    }

    public function restore(AdminUser $admin, User $user, string $reason, ?Report $report): User
    {
        return Tx::run(function () use ($admin, $user, $reason, $report): User {
            $locked = $this->locks->lock((int) $user->id) ?? throw new ApiException('Resource not found.', 'NOT_FOUND', 404);
            if ($locked->is_active) {
                throw ApiException::conflict('This account is not suspended.', 'NOT_SUSPENDED');
            }

            $locked->forceFill(['is_active' => true])->save();
            $this->recorder->record($admin, ModerationActionType::UserRestored, $locked, $reason, 'suspended', 'active', $report);

            return $locked->refresh();
        });
    }
}

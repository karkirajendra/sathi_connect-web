<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\Auth\Portal;
use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\User\User;
use App\Notifications\Admin\PasswordSetByStaffNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\AuthSessionService;
use App\Services\Auth\ReauthService;
use Illuminate\Support\Facades\DB;

/**
 * Staff set a new password for a member (owner decision 2026-12-04, recorded
 * as deviation D6 in docs/architecture.md). Safeguards:
 *  - permission `users.password` and a fresh MFA confirmation;
 *  - the password is emailed to the member synchronously, never queued, so it
 *    is not written to the jobs table; if the email fails, nothing changes;
 *  - every session of the member is revoked and they must choose their own
 *    password at next sign-in (`password_must_change`);
 *  - the audit entry records who, whom and why, never the password.
 */
final class MemberPasswordService
{
    public function __construct(
        private readonly AuthSessionService $sessions,
        private readonly ReauthService $reauth,
        private readonly AuditLogger $audit,
    ) {}

    /** @return bool whether the password was generated (true) or typed by staff */
    public function set(AdminUser $admin, User $member, #[\SensitiveParameter] ?string $password, string $reason): bool
    {
        $this->reauth->requireRecentMfaIfEnabled(Portal::Admin, $admin);
        if ($member->trashed()) {
            throw ApiException::conflict('This account is closed.', 'ACCOUNT_CLOSED');
        }

        $generated = $password === null || $password === '';
        $password = $generated ? self::generate() : $password;

        DB::transaction(function () use ($admin, $member, $password, $reason): void {
            $member->forceFill(['password' => $password, 'password_changed_at' => now(), 'password_must_change' => true])->save();
            $this->sessions->revokeAllSessions($member);
            $this->audit->record('admin.user.password_set', $admin, $member, ['reason' => $reason]);
            // Inside the transaction on purpose: a failed email rolls the change back.
            $member->notifyNow(new PasswordSetByStaffNotification($password));
        });

        return $generated;
    }

    /** 16 characters from an unambiguous alphabet (no 0/O, 1/l/I). */
    public static function generate(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
        $out = '';
        for ($i = 0; $i < 16; $i++) {
            $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return implode('-', str_split($out, 4));
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\User\Profile;
use App\Models\User\User;
use App\Notifications\Admin\PasswordSetByStaffNotification;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Staff add and edit member accounts (owner request 2026-12-04, permission
 * `users.manage`).
 *
 * - A new account gets a temporary password that is emailed only to the
 *   member (synchronously, so it never lands in the jobs table) and must be
 *   changed at first sign-in. The member still confirms they are 18+ themselves
 *   on first sign-in; staff cannot tick that for them.
 * - The email address counts as verified because the member can only sign in
 *   with the password sent to it.
 * - Edits record which fields changed and why, never the values.
 */
final class MemberAccountService
{
    public const array EDITABLE = ['first_name', 'middle_name', 'last_name', 'username', 'email', 'mobile'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{first_name: string, middle_name?: ?string, last_name: string, username: string, email: string, mobile: string}  $data
     * @return array{0: User, 1: bool} the member, and whether the password was generated
     */
    public function create(AdminUser $admin, array $data, #[\SensitiveParameter] ?string $password, string $reason): array
    {
        $generated = $password === null || $password === '';
        $password = $generated ? MemberPasswordService::generate() : $password;

        $user = DB::transaction(function () use ($admin, $data, $password, $reason): User {
            $user = new User;
            $user->forceFill([
                'first_name' => $data['first_name'],
                'middle_name' => $data['middle_name'] ?? null,
                'last_name' => $data['last_name'],
                'username' => $data['username'],
                'email' => $data['email'],
                'mobile' => $data['mobile'],
                'password' => $password,
                'password_changed_at' => now(),
                'password_must_change' => true,
                'email_verified_at' => now(),
            ])->save();

            (new Profile)->forceFill(['user_id' => $user->id])->save();

            $this->audit->record('admin.user.created', $admin, $user, ['reason' => $reason]);
            // Inside the transaction: if the email cannot be sent, no account is left behind.
            $user->notifyNow(new PasswordSetByStaffNotification($password, newAccount: true));

            return $user;
        });

        return [$user, $generated];
    }

    /** @param array<string, ?string> $changes subset of EDITABLE */
    public function update(AdminUser $admin, User $user, array $changes, string $reason): User
    {
        if ($user->trashed()) {
            throw ApiException::conflict('This account is closed.', 'ACCOUNT_CLOSED');
        }

        $changes = array_intersect_key($changes, array_flip(self::EDITABLE));
        $changed = array_keys(array_filter($changes, fn ($v, $k) => $user->getAttribute($k) !== $v, ARRAY_FILTER_USE_BOTH));
        if ($changed === []) {
            return $user;
        }

        $emailChanged = in_array('email', $changed, true);
        DB::transaction(function () use ($admin, $user, $changes, $changed, $emailChanged, $reason): void {
            $user->forceFill(array_intersect_key($changes, array_flip($changed)));
            if ($emailChanged) {
                $user->email_verified_at = null;
            }
            $user->save();
            $this->audit->record('admin.user.updated', $admin, $user, ['fields' => $changed, 'reason' => $reason]);
        });

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        return $user->refresh();
    }
}

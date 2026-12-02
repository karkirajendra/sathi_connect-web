<?php

declare(strict_types=1);

namespace App\Services\AdminUser;

use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\Rbac\Role;
use App\Notifications\Auth\ResetPasswordNotification;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Administrator provisioning (blueprint §4.2). No default or emailed
 * passwords: the account gets an unusable random password and an invitation
 * (admin broker reset link). Setting the password via that link verifies the
 * email; MFA enrollment is forced on first sign-in.
 */
final class AdminProvisioningService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Bootstrap the FIRST super-admin. Refuses if an active super-admin exists.
     *
     * @return array{admin: AdminUser, invitation_url: string}
     */
    public function bootstrapSuperAdmin(string $email, string $firstName, string $lastName, string $username): array
    {
        $admin = DB::transaction(function () use ($email, $firstName, $lastName, $username): AdminUser {
            $role = Role::query()->where('name', Role::SUPER_ADMIN)->lockForUpdate()->first();

            if ($role === null) {
                throw ApiException::conflict('Seed roles first (php artisan db:seed --class=RbacSeeder).', 'ROLES_MISSING');
            }

            $hasActiveSuperAdmin = $role->adminUsers()->where('admin_users.is_active', true)->whereNull('admin_users.deleted_at')->exists();
            if ($hasActiveSuperAdmin) {
                throw ApiException::conflict('An active super-admin already exists; provision staff from the admin portal.', 'SUPER_ADMIN_EXISTS');
            }

            $admin = new AdminUser;
            $admin->forceFill([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'username' => $username,
                'email' => $email,
                'password' => Str::password(64),
                'is_active' => true,
                'is_mfa_enabled' => false,
            ])->save();

            $admin->roles()->attach($role->id);
            $this->audit->record('admin.provisioned', null, $admin, ['role' => Role::SUPER_ADMIN, 'via' => 'cli']);

            return $admin;
        });

        $token = Password::broker('admins')->createToken($admin);
        $admin->notify(new ResetPasswordNotification($token, invitation: true));

        return ['admin' => $admin, 'invitation_url' => ResetPasswordNotification::urlFor($admin, $token)];
    }
}

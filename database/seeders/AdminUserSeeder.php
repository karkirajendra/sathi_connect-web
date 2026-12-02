<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\AdminUser\AdminUser;
use App\Models\Rbac\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * LOCAL DEVELOPMENT ONLY: a known super-admin login for the project owner.
 * Refuses to run in production (use `php artisan sathi:admin:bootstrap`).
 *
 * MFA is NOT pre-enrolled: the first sign-in still forces TOTP enrollment,
 * because admin MFA is mandatory. Override the defaults with
 * SEED_ADMIN_EMAIL / SEED_ADMIN_PASSWORD in .env.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('AdminUserSeeder is for local development only.');
        }

        DB::transaction(function (): void {
            $email = mb_strtolower((string) env('SEED_ADMIN_EMAIL', 'admin@sathiconnect.com'));

            $admin = AdminUser::query()->firstOrNew(['email' => $email]);

            if (! $admin->exists) {
                $admin->forceFill([
                    'first_name' => 'Sathi',
                    'last_name' => 'Admin',
                    'username' => 'admin',
                    'email' => $email,
                    'password' => (string) env('SEED_ADMIN_PASSWORD', 'Forgot911!'),
                    'email_verified_at' => now(),
                    'password_changed_at' => now(),
                    'is_active' => true,
                    'is_mfa_enabled' => false,
                ])->save();
            }

            $roleId = Role::query()->where('name', Role::SUPER_ADMIN)->value('id');
            if ($roleId === null) {
                throw new RuntimeException('Run RbacSeeder before AdminUserSeeder.');
            }

            $admin->roles()->syncWithoutDetaching([$roleId]);
        });
    }
}

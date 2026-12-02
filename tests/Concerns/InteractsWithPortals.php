<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\AdminUser\AdminUser;
use App\Models\Rbac\Role;
use App\Models\User\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

trait InteractsWithPortals
{
    protected function userUrl(string $path): string
    {
        return 'http://sathiconnect.local/'.ltrim($path, '/');
    }

    protected function adminUrl(string $path): string
    {
        return 'http://portal.sathiconnect.local/'.ltrim($path, '/');
    }

    /** Enables MFA directly (fixture) and returns the plain secret. */
    protected function enableMfa(User|AdminUser $identity, array $recoveryCodes = []): string
    {
        $secret = app(Google2FA::class)->generateSecretKey(32);
        $identity->forceFill([
            'is_mfa_enabled' => true,
            'mfa_secret_code' => $secret,
            'mfa_confirmed_at' => now(),
            'mfa_recovery_codes' => array_map(
                static fn (string $c): string => hash_hmac('sha256', strtolower(preg_replace('/[^a-z0-9]/i', '', $c)), (string) config('app.key')),
                $recoveryCodes,
            ),
            'last_mfa_counter' => null,
        ])->save();

        return $secret;
    }

    /** Code for the current step (+offset). */
    protected function totp(string $secret, int $offsetSteps = 0): string
    {
        $g = app(Google2FA::class);

        return $g->oathTotp($secret, (int) floor(time() / 30) + $offsetSteps);
    }

    /** Simulates time passing so a NEW code is acceptable (clears the replay counter). */
    protected function freshTotp(User|AdminUser $identity, string $secret): string
    {
        DB::table($identity->getTable())->where('id', $identity->getKey())->update(['last_mfa_counter' => null]);

        return $this->totp($secret);
    }

    /** Fully signed-in admin with MFA and the given role. @return array{0: AdminUser, 1: string} */
    protected function signedInAdmin(string $role = Role::SUPER_ADMIN): array
    {
        $this->seed(RbacSeeder::class);
        $admin = AdminUser::factory()->create(['email' => 'staff@example.test']);
        $admin->roles()->attach(Role::query()->where('name', $role)->value('id'));
        $secret = $this->enableMfa($admin);

        $this->postJson($this->adminUrl('api/v1/admin/auth/login'), ['email' => 'staff@example.test', 'password' => 'password'])
            ->assertOk()->assertJsonPath('data.next_action', 'mfa_challenge');
        $this->postJson($this->adminUrl('api/v1/admin/auth/mfa/challenge'), ['code' => $this->totp($secret)])
            ->assertOk()->assertJsonPath('data.next_action', 'authenticated');

        return [$admin->fresh(), $secret];
    }

    /** A verified, adult, active member with a profile (optionally with experience). */
    protected function member(string $email, ?string $experience = 'intermediate', array $attributes = []): User
    {
        $user = User::factory()->create(['email' => $email] + $attributes);
        $user->profile->forceFill(['experience_level' => $experience])->save();

        return $user;
    }

    /** Switches the portal session to $user (logout + login). */
    protected function loginAs(User $user): void
    {
        $this->postJson($this->adminUrl('api/v1/admin/auth/logout'));
        $this->postJson($this->userUrl('api/v1/user/auth/logout'));
        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => $user->email, 'password' => 'password'])->assertOk();
    }

    /** ISO 8601 with the Kathmandu offset, as a browser in Nepal would send it. */
    protected function ktm(int $daysAhead, int $hour, int $minute = 0): string
    {
        return now('Asia/Kathmandu')->startOfDay()->addDays($daysAhead)->setTime($hour, $minute)->toIso8601String();
    }

    /** Creates an MFA-enrolled admin with the given roles. @return array{0: AdminUser, 1: string} */
    protected function staff(string $email, string ...$roles): array
    {
        $this->seed(RbacSeeder::class); // idempotent: permissions + built-in roles always present
        $admin = AdminUser::factory()->create(['email' => $email]);
        $admin->roles()->attach(Role::query()->whereIn('name', $roles)->pluck('id'));

        return [$admin, $this->enableMfa($admin)];
    }

    /** Switches the admin-host session to $admin (password + TOTP), optionally with a fresh step-up MFA. */
    protected function loginAdmin(AdminUser $admin, string $secret, bool $stepUp = false): void
    {
        $this->postJson($this->adminUrl('api/v1/admin/auth/logout'));
        $this->postJson($this->userUrl('api/v1/user/auth/logout'));
        $this->postJson($this->adminUrl('api/v1/admin/auth/login'), ['email' => $admin->email, 'password' => 'password'])->assertOk();
        $this->postJson($this->adminUrl('api/v1/admin/auth/mfa/challenge'), ['code' => $this->freshTotp($admin, $secret)])
            ->assertOk()->assertJsonPath('data.next_action', 'authenticated');
        if ($stepUp) {
            $this->postJson($this->adminUrl('api/v1/admin/auth/confirm-mfa'), ['code' => $this->freshTotp($admin, $secret)])->assertNoContent();
        }
    }

    protected function signedInUser(array $attributes = []): User
    {
        $user = User::factory()->create(['email' => 'member@example.test'] + $attributes);
        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'member@example.test', 'password' => 'password'])->assertOk();

        return $user;
    }
}

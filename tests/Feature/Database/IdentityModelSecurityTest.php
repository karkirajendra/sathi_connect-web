<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Models\AdminUser\AdminUser;
use App\Models\Audit\AuditLog;
use App\Models\Matching\MatchingSetting;
use App\Models\Rbac\Role;
use App\Models\User\User;
use App\Support\Rbac\AdminPermissions;
use Database\Seeders\MatchingSettingSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 1 acceptance: no plaintext password/secret fields, credentials are
 * never serialized or mass assignable, identities never collide.
 */
final class IdentityModelSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const array SECRET_FIELDS = [
        'password', 'remember_token', 'mfa_secret_code', 'mfa_recovery_codes', 'last_mfa_counter', 'auth_version',
    ];

    public function test_secret_fields_are_never_serialized_for_either_identity(): void
    {
        foreach ([User::factory()->create(), AdminUser::factory()->create()] as $identity) {
            $identity->forceFill([
                'mfa_secret_code' => 'JBSWY3DPEHPK3PXP',
                'mfa_recovery_codes' => ['aaaa-bbbb'],
                'remember_token' => Str::random(60),
            ])->save();

            $serialized = $identity->fresh()->toArray();

            foreach (self::SECRET_FIELDS as $field) {
                $this->assertArrayNotHasKey($field, $serialized, $identity::class.' leaks '.$field);
            }
            $this->assertStringNotContainsString('JBSWY3DPEHPK3PXP', $identity->fresh()->toJson());
        }
    }

    public function test_mfa_secret_and_recovery_codes_are_encrypted_at_rest(): void
    {
        $admin = AdminUser::factory()->create();
        $admin->forceFill(['mfa_secret_code' => 'JBSWY3DPEHPK3PXP', 'mfa_recovery_codes' => ['code-one', 'code-two']])->save();

        $raw = DB::table('admin_users')->where('id', $admin->id)->first(['mfa_secret_code', 'mfa_recovery_codes']);

        $this->assertNotSame('JBSWY3DPEHPK3PXP', $raw->mfa_secret_code);
        $this->assertStringNotContainsString('code-one', (string) $raw->mfa_recovery_codes);
        $this->assertSame('JBSWY3DPEHPK3PXP', Crypt::decryptString($raw->mfa_secret_code));
        $this->assertSame(['code-one', 'code-two'], $admin->fresh()->mfa_recovery_codes);
    }

    public function test_passwords_are_hashed_never_plaintext(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['password' => 'correct horse battery staple'])->save();

        $stored = DB::table('users')->where('id', $user->id)->value('password');

        $this->assertNotSame('correct horse battery staple', $stored);
        $this->assertTrue(Hash::check('correct horse battery staple', $stored));
        $this->assertTrue(Hash::isHashed($stored));
    }

    /** @return iterable<string, array{0: class-string, 1: string}> */
    public static function protectedAttributes(): iterable
    {
        foreach ([User::class, AdminUser::class] as $model) {
            foreach (['password', 'email', 'is_active', 'is_mfa_enabled', 'mfa_secret_code', 'auth_version', 'email_verified_at', 'remember_token'] as $field) {
                yield class_basename($model).'.'.$field => [$model, $field];
            }
        }
    }

    #[DataProvider('protectedAttributes')]
    public function test_credential_and_status_fields_are_not_mass_assignable(string $model, string $field): void
    {
        $this->expectException(MassAssignmentException::class);

        (new $model)->fill([$field => 'attacker-controlled']);
    }

    public function test_notifications_distinguish_user_and_admin_with_the_same_numeric_id(): void
    {
        $user = User::factory()->create(['id' => 7001]);
        $admin = AdminUser::factory()->create(['id' => 7001]);

        $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'test.notice', 'data' => ['k' => 'v']]);

        $this->assertDatabaseHas('notifications', ['notifiable_type' => 'user', 'notifiable_id' => 7001]);
        $this->assertSame(1, $user->notifications()->count());
        $this->assertSame(0, $admin->notifications()->count());
    }

    public function test_audit_and_matching_history_are_immutable(): void
    {
        $log = AuditLog::query()->create(['action' => 'system.test', 'occurred_at' => now()]);

        $this->assertThrows(fn () => $log->update(['action' => 'tampered']), LogicException::class);
        $this->assertThrows(fn () => $log->delete(), LogicException::class);

        $this->seed(MatchingSettingSeeder::class);
        $setting = MatchingSetting::query()->where('mode', 'friend')->firstOrFail();

        $this->assertThrows(fn () => $setting->forceFill(['weights' => ['interests' => 1.0]])->save(), LogicException::class);
        // Reload: the rejected save above left the in-memory model dirty.
        $setting = $setting->fresh();
        $setting->forceFill(['is_active' => false, 'activated_at' => null])->save();
        $this->assertFalse($setting->fresh()->is_active);
    }

    public function test_rbac_grants_follow_roles_and_archived_roles_grant_nothing(): void
    {
        $this->seed(RbacSeeder::class);
        [$super, $moderator] = AdminUser::factory()->count(2)->create()->all();

        $super->roles()->attach(Role::query()->where('name', Role::SUPER_ADMIN)->value('id'));
        $moderatorRole = Role::query()->where('name', Role::MODERATOR)->firstOrFail();
        $moderator->roles()->attach($moderatorRole->id);

        $this->assertTrue($super->isSuperAdmin());
        $this->assertTrue($super->hasPermission(AdminPermissions::ROLES_MANAGE));
        $this->assertTrue($moderator->hasPermission(AdminPermissions::REPORTS_MANAGE));
        $this->assertFalse($moderator->hasPermission(AdminPermissions::CATALOG_MANAGE));
        $this->assertFalse($moderator->hasPermission(AdminPermissions::ADMINS_MANAGE));

        $moderatorRole->forceFill(['is_active' => false])->save();
        $moderator->flushRoleCache();

        $this->assertSame([], $moderator->permissionNames());
        $this->assertFalse($moderator->hasPermission(AdminPermissions::REPORTS_MANAGE));
    }
}

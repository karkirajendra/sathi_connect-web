<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\AdminUser\AdminUser;
use App\Models\Rbac\Role;
use App\Models\User\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

final class MfaTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_mfa_user_password_success_is_only_a_pending_state(): void
    {
        $user = User::factory()->create(['email' => 'mfa@example.test']);
        $this->enableMfa($user);

        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'mfa@example.test', 'password' => 'password'])
            ->assertOk()
            ->assertExactJson(['data' => ['next_action' => 'mfa_challenge']]);

        $this->getJson($this->userUrl('api/v1/user/auth/me'))->assertUnauthorized();
        $this->assertNull($user->fresh()->last_login_at, 'last_login_at is not written on password-only success');
    }

    public function test_valid_totp_completes_login_and_the_same_code_cannot_be_replayed(): void
    {
        $user = User::factory()->create(['email' => 'mfa@example.test']);
        $secret = $this->enableMfa($user);
        $code = $this->totp($secret);

        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'mfa@example.test', 'password' => 'password']);
        $this->postJson($this->userUrl('api/v1/user/auth/mfa/challenge'), ['code' => $code])
            ->assertOk()->assertJsonPath('data.next_action', 'authenticated');
        $this->assertNotNull($user->fresh()->last_mfa_counter);

        $this->postJson($this->userUrl('api/v1/user/auth/logout'));
        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'mfa@example.test', 'password' => 'password']);
        $this->postJson($this->userUrl('api/v1/user/auth/mfa/challenge'), ['code' => $code])
            ->assertUnprocessable()->assertJsonPath('code', 'MFA_CODE_INVALID');
    }

    public function test_recovery_code_works_exactly_once(): void
    {
        $user = User::factory()->create(['email' => 'mfa@example.test']);
        $this->enableMfa($user, ['aaaa-bbbb-cccc', 'dddd-eeee-ffff']);

        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'mfa@example.test', 'password' => 'password']);
        $this->postJson($this->userUrl('api/v1/user/auth/mfa/challenge'), ['recovery_code' => 'AAAA-BBBB-CCCC'])
            ->assertOk()->assertJsonPath('data.next_action', 'authenticated');
        $this->getJson($this->userUrl('api/v1/user/auth/mfa/status'))->assertJsonPath('data.recovery_codes_remaining', 1);

        $this->postJson($this->userUrl('api/v1/user/auth/logout'));
        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'mfa@example.test', 'password' => 'password']);
        $this->postJson($this->userUrl('api/v1/user/auth/mfa/challenge'), ['recovery_code' => 'aaaa-bbbb-cccc'])
            ->assertUnprocessable();
    }

    public function test_challenge_dies_after_max_attempts_and_after_expiry(): void
    {
        $user = User::factory()->create(['email' => 'mfa@example.test']);
        $secret = $this->enableMfa($user);

        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'mfa@example.test', 'password' => 'password']);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson($this->userUrl('api/v1/user/auth/mfa/challenge'), ['code' => '000000'])->assertUnprocessable();
        }
        $this->postJson($this->userUrl('api/v1/user/auth/mfa/challenge'), ['code' => $this->totp($secret)])
            ->assertUnauthorized()->assertJsonPath('code', 'MFA_CHALLENGE_EXPIRED');

        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'mfa@example.test', 'password' => 'password']);
        $this->travel(6)->minutes();
        $this->postJson($this->userUrl('api/v1/user/auth/mfa/challenge'), ['code' => $this->totp($secret)])
            ->assertUnauthorized()->assertJsonPath('code', 'MFA_CHALLENGE_EXPIRED');
    }

    public function test_pending_challenge_is_void_if_the_account_is_suspended_meanwhile(): void
    {
        $user = User::factory()->create(['email' => 'mfa@example.test']);
        $secret = $this->enableMfa($user);

        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'mfa@example.test', 'password' => 'password']);
        $user->forceFill(['is_active' => false])->save();

        $this->postJson($this->userUrl('api/v1/user/auth/mfa/challenge'), ['code' => $this->totp($secret)])->assertUnauthorized();
    }

    public function test_admin_without_mfa_must_enroll_before_any_access(): void
    {
        $this->seed(RbacSeeder::class);
        $admin = AdminUser::factory()->create(['email' => 'boss@example.test']);
        $admin->roles()->attach(Role::query()->where('name', Role::MODERATOR)->value('id'));

        $this->postJson($this->adminUrl('api/v1/admin/auth/login'), ['email' => 'boss@example.test', 'password' => 'password'])
            ->assertOk()->assertExactJson(['data' => ['next_action' => 'mfa_enroll']]);
        $this->getJson($this->adminUrl('api/v1/admin/auth/me'))->assertUnauthorized();

        $enroll = $this->postJson($this->adminUrl('api/v1/admin/auth/mfa/enroll'))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonStructure(['data' => ['secret', 'otpauth_url', 'qr_svg']]);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $enroll->json('data.qr_svg'), 'QR rendered locally');
        $svg = base64_decode(substr($enroll->json('data.qr_svg'), 26));
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringNotContainsString('qrserver', $svg, 'no external QR service');
        $this->assertStringNotContainsString($enroll->json('data.secret'), $svg, 'secret only inside the encoded QR modules');

        $this->postJson($this->adminUrl('api/v1/admin/auth/mfa/confirm'), ['code' => '123456'])->assertUnprocessable();

        $code = app(Google2FA::class)->getCurrentOtp($enroll->json('data.secret'));
        $confirmed = $this->postJson($this->adminUrl('api/v1/admin/auth/mfa/confirm'), ['code' => $code])
            ->assertOk()->assertJsonPath('data.next_action', 'authenticated')->assertJsonCount(8, 'data.recovery_codes');

        $raw = DB::table('admin_users')->where('id', $admin->id)->first();
        $this->assertNotSame($enroll->json('data.secret'), $raw->mfa_secret_code, 'secret encrypted at rest');
        $this->assertStringNotContainsString($confirmed->json('data.recovery_codes.0'), (string) $raw->mfa_recovery_codes);

        $this->getJson($this->adminUrl('api/v1/admin/auth/me'))->assertOk()
            ->assertJsonPath('data.type', 'admin')
            ->assertJsonPath('data.roles', [Role::MODERATOR])
            ->assertJsonMissingPath('data.mfa_secret_code');
    }

    public function test_admin_mfa_cannot_be_disabled_and_cannot_be_re_enrolled(): void
    {
        $this->signedInAdmin();

        $this->deleteJson($this->adminUrl('api/v1/admin/auth/mfa'))->assertNotFound(); // route does not exist for admins
        $this->postJson($this->adminUrl('api/v1/admin/auth/mfa/enroll'))->assertConflict()->assertJsonPath('code', 'MFA_ALREADY_ENABLED');
    }

    public function test_user_enrollment_requires_recent_password_then_revokes_other_sessions(): void
    {
        $user = $this->signedInUser();
        $versionBefore = $user->auth_version;

        $this->postJson($this->userUrl('api/v1/user/auth/mfa/enroll'))->assertForbidden()->assertJsonPath('code', 'REAUTH_REQUIRED');
        $this->postJson($this->userUrl('api/v1/user/auth/confirm-password'), ['password' => 'wrong'])->assertUnprocessable();
        $this->postJson($this->userUrl('api/v1/user/auth/confirm-password'), ['password' => 'password'])->assertNoContent();

        $secret = $this->postJson($this->userUrl('api/v1/user/auth/mfa/enroll'))->assertOk()->json('data.secret');
        $this->postJson($this->userUrl('api/v1/user/auth/mfa/confirm'), ['code' => $this->totp($secret)])
            ->assertOk()->assertJsonCount(8, 'data.recovery_codes');

        $this->assertTrue($user->fresh()->is_mfa_enabled);
        $this->assertSame($versionBefore + 1, $user->fresh()->auth_version);
        $this->getJson($this->userUrl('api/v1/user/auth/me'))->assertOk(); // current session renewed
    }

    public function test_user_can_disable_mfa_only_with_recent_password_and_mfa(): void
    {
        $user = $this->signedInUser();
        $secret = $this->enableMfa($user);
        $user->refresh();

        $this->deleteJson($this->userUrl('api/v1/user/auth/mfa'))->assertForbidden();
        $this->postJson($this->userUrl('api/v1/user/auth/confirm-password'), ['password' => 'password'])->assertNoContent();
        $this->deleteJson($this->userUrl('api/v1/user/auth/mfa'))->assertForbidden()->assertJsonPath('code', 'REAUTH_REQUIRED');
        $this->postJson($this->userUrl('api/v1/user/auth/confirm-mfa'), ['code' => $this->freshTotp($user, $secret)])->assertNoContent();
        $this->deleteJson($this->userUrl('api/v1/user/auth/mfa'))->assertNoContent();

        $fresh = $user->fresh();
        $this->assertFalse($fresh->is_mfa_enabled);
        $this->assertNull($fresh->mfa_secret_code);
    }

    public function test_recovery_code_regeneration_requires_step_up(): void
    {
        [$admin, $secret] = $this->signedInAdmin();

        $this->postJson($this->adminUrl('api/v1/admin/auth/mfa/recovery-codes/regenerate'))->assertForbidden();
        $this->postJson($this->adminUrl('api/v1/admin/auth/confirm-password'), ['password' => 'password'])->assertNoContent();
        $this->postJson($this->adminUrl('api/v1/admin/auth/confirm-mfa'), ['code' => $this->freshTotp($admin, $secret)])->assertNoContent();
        $this->postJson($this->adminUrl('api/v1/admin/auth/mfa/recovery-codes/regenerate'))->assertOk()->assertJsonCount(8, 'data.recovery_codes');
    }
}

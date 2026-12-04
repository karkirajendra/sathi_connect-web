<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\AdminUser\AdminUser;
use App\Models\User\User;
use App\Notifications\Auth\ResetPasswordNotification;
use App\Notifications\Auth\SecurityAlertNotification;
use App\Notifications\Auth\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

final class PasswordAndEmailTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function captureResetToken(User|AdminUser $identity): string
    {
        $token = null;
        Notification::assertSentTo($identity, ResetPasswordNotification::class, function (ResetPasswordNotification $n) use (&$token): bool {
            $token = $n->token;

            return true;
        });

        return (string) $token;
    }

    public function test_forgot_password_is_neutral_and_uses_the_portal_broker_only(): void
    {
        $user = User::factory()->create(['email' => 'same@example.test']);
        $admin = AdminUser::factory()->create(['email' => 'same@example.test']);

        foreach (['same@example.test', 'nobody@example.test'] as $email) {
            $this->postJson($this->userUrl('api/v1/user/auth/forgot-password'), ['email' => $email])
                ->assertOk()->assertExactJson(['message' => 'If an account exists for that email, a reset link has been sent.']);
        }

        Notification::assertSentTo($user, ResetPasswordNotification::class);
        Notification::assertNotSentTo($admin, ResetPasswordNotification::class);
        $this->assertDatabaseCount('password_reset_tokens', 1);
        $this->assertDatabaseCount('admin_password_reset_tokens', 0);
    }

    public function test_reset_links_point_at_the_correct_portal(): void
    {
        $user = User::factory()->create(['email' => 'same@example.test']);
        $admin = AdminUser::factory()->create(['email' => 'same@example.test']);

        $this->assertStringStartsWith('http://sathiconnect.local/reset-password/', ResetPasswordNotification::urlFor($user, 'tok'));
        $this->assertStringStartsWith('http://portal.sathiconnect.local/admin/reset-password/', ResetPasswordNotification::urlFor($admin, 'tok'));
    }

    public function test_reset_with_same_email_in_both_identities_never_crosses_brokers(): void
    {
        $user = User::factory()->create(['email' => 'same@example.test']);
        $admin = AdminUser::factory()->create(['email' => 'same@example.test']);
        $adminHash = $admin->password;

        $this->postJson($this->userUrl('api/v1/user/auth/forgot-password'), ['email' => 'same@example.test']);
        $token = $this->captureResetToken($user);

        $payload = ['email' => 'same@example.test', 'token' => $token, 'password' => 'brand new passphrase', 'password_confirmation' => 'brand new passphrase'];

        $this->postJson($this->adminUrl('api/v1/admin/auth/reset-password'), $payload)
            ->assertUnprocessable()->assertJsonPath('code', 'RESET_INVALID');
        $this->assertSame($adminHash, $admin->fresh()->password, 'admin password untouched');

        $this->postJson($this->userUrl('api/v1/user/auth/reset-password'), $payload)->assertOk();
        $this->assertTrue(Hash::check('brand new passphrase', $user->fresh()->password));
    }

    public function test_reset_token_is_single_use_expires_revokes_sessions_and_keeps_mfa(): void
    {
        $user = User::factory()->create(['email' => 'ram@example.test']);
        $this->enableMfa($user);
        $version = $user->fresh()->auth_version;

        $this->postJson($this->userUrl('api/v1/user/auth/forgot-password'), ['email' => 'ram@example.test']);
        $token = $this->captureResetToken($user);
        $payload = ['email' => 'ram@example.test', 'token' => $token, 'password' => 'brand new passphrase', 'password_confirmation' => 'brand new passphrase'];

        $this->postJson($this->userUrl('api/v1/user/auth/reset-password'), $payload)->assertOk();
        $fresh = $user->fresh();
        $this->assertSame($version + 1, $fresh->auth_version, 'all sessions revoked');
        $this->assertTrue($fresh->is_mfa_enabled, 'reset never disables MFA');
        Notification::assertSentTo($user, SecurityAlertNotification::class);

        $this->postJson($this->userUrl('api/v1/user/auth/reset-password'), $payload)->assertUnprocessable(); // reused

        DB::table('password_reset_tokens')->delete();
        $this->travelBack();
        $this->postJson($this->userUrl('api/v1/user/auth/forgot-password'), ['email' => 'ram@example.test']);
        $tokens = [];
        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($n) use (&$tokens): bool {
            $tokens[] = $n->token;

            return true;
        });
        $this->travel(61)->minutes();
        $this->postJson($this->userUrl('api/v1/user/auth/reset-password'), ['token' => end($tokens)] + $payload)
            ->assertUnprocessable()->assertJsonPath('code', 'RESET_INVALID');
    }

    public function test_signed_in_member_can_email_themselves_a_reset_link_and_only_to_their_own_address(): void
    {
        $this->postJson($this->userUrl('api/v1/user/auth/password/reset-link'))->assertUnauthorized();

        $other = User::factory()->create(['email' => 'other@example.test']);
        $user = $this->signedInUser();

        $this->postJson($this->userUrl('api/v1/user/auth/password/reset-link'), ['email' => 'other@example.test'])
            ->assertOk()->assertJsonPath('message', 'We emailed you a link to set a new password.');

        Notification::assertSentTo($user, ResetPasswordNotification::class);
        Notification::assertNotSentTo($other, ResetPasswordNotification::class);

        // The emailed token works on the normal reset page.
        $this->postJson($this->userUrl('api/v1/user/auth/reset-password'), [
            'token' => $this->captureResetToken($user), 'email' => $user->email,
            'password' => 'a brand new long phrase', 'password_confirmation' => 'a brand new long phrase',
        ])->assertOk();
    }

    public function test_change_password_requires_current_password_and_recent_mfa_and_revokes_other_sessions(): void
    {
        $user = $this->signedInUser();
        $secret = $this->enableMfa($user);
        $before = $user->fresh()->auth_version;
        $new = ['password' => 'another long phrase', 'password_confirmation' => 'another long phrase'];

        $this->putJson($this->userUrl('api/v1/user/auth/password'), ['current_password' => 'wrong'] + $new)
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->putJson($this->userUrl('api/v1/user/auth/password'), ['current_password' => 'password'] + $new)
            ->assertForbidden()->assertJsonPath('code', 'REAUTH_REQUIRED');

        $this->postJson($this->userUrl('api/v1/user/auth/confirm-mfa'), ['code' => $this->freshTotp($user, $secret)])->assertNoContent();
        $this->putJson($this->userUrl('api/v1/user/auth/password'), ['current_password' => 'password'] + $new)->assertNoContent();

        $this->assertSame($before + 1, $user->fresh()->auth_version);
        $this->assertTrue(Hash::check('another long phrase', $user->fresh()->password));
        $this->getJson($this->userUrl('api/v1/user/auth/me'))->assertOk(); // this session renewed
    }

    public function test_email_verification_link_only_verifies_the_signed_in_owner(): void
    {
        $owner = User::factory()->unverified()->create(['email' => 'owner@example.test']);
        $other = User::factory()->unverified()->create(['email' => 'other@example.test']);
        $link = VerifyEmailNotification::urlFor($owner);
        $this->assertStringStartsWith('http://sathiconnect.local/email/verify/', $link);

        $this->get($link)->assertOk()->assertSee('Sign in to verify');
        $this->assertNull($owner->fresh()->email_verified_at, 'no session: not verified');

        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'other@example.test', 'password' => 'password']);
        $this->get($link)->assertOk()->assertSee('Link not valid');
        $this->assertNull($owner->fresh()->email_verified_at, "someone else's session cannot verify it");

        $this->get($link.'x')->assertForbidden(); // tampered signature
        $this->assertNull($other->fresh()->email_verified_at);

        $this->postJson($this->userUrl('api/v1/user/auth/logout'));
        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'owner@example.test', 'password' => 'password']);
        $this->get($link)->assertOk()->assertSee('Email verified');
        $this->assertNotNull($owner->fresh()->email_verified_at);
    }

    public function test_verification_resend_and_email_change(): void
    {
        $user = $this->signedInUser(['email_verified_at' => null]);

        $this->postJson($this->userUrl('api/v1/user/auth/email/resend'))->assertStatus(202);
        Notification::assertSentTo($user, VerifyEmailNotification::class);

        $this->putJson($this->userUrl('api/v1/user/auth/email'), ['email' => 'New@Example.test', 'password' => 'wrong'])->assertUnprocessable();
        $this->putJson($this->userUrl('api/v1/user/auth/email'), ['email' => 'New@Example.test', 'password' => 'password'])->assertOk();

        $fresh = $user->fresh();
        $this->assertSame('new@example.test', $fresh->email);
        $this->assertNull($fresh->email_verified_at);
        Notification::assertSentOnDemand(SecurityAlertNotification::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'member@example.test');
    }
}

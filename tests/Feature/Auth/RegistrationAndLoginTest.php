<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\AdminUser\AdminUser;
use App\Models\User\User;
use App\Notifications\Auth\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

final class RegistrationAndLoginTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'first_name' => 'Sita', 'last_name' => 'Shrestha', 'username' => 'sita_s',
            'email' => 'Sita@Example.TEST', 'mobile' => '9841234567', 'password' => 'a long passphrase here',
            'password_confirmation' => 'a long passphrase here', 'adult_confirmation' => true,
        ];
    }

    public function test_registration_creates_only_a_public_user_with_profile_and_sends_verification(): void
    {
        Notification::fake();

        $this->postJson($this->userUrl('api/v1/user/auth/register'), $this->payload() + ['is_active' => false, 'is_mfa_enabled' => true, 'email_verified_at' => now(), 'identity_verified_at' => now()])
            ->assertCreated()
            ->assertJsonPath('data.next_action', 'verify_email')
            ->assertJsonPath('data.identity.email', 'sita@example.test')
            ->assertJsonPath('data.identity.email_verified', false)
            ->assertJsonMissingPath('data.identity.password');

        $user = User::query()->where('email', 'sita@example.test')->firstOrFail();
        $this->assertTrue($user->is_active, 'client cannot set activation');
        $this->assertFalse($user->is_mfa_enabled, 'client cannot set MFA flags');
        $this->assertNull($user->email_verified_at, 'client cannot pre-verify');
        $this->assertNull($user->identity_verified_at, 'client cannot pre-verify identity');
        $this->assertSame('+9779841234567', $user->mobile, 'mobile stored normalized');
        $this->assertNotNull($user->profile->adult_confirmed_at);
        $this->assertSame(0, AdminUser::query()->count());
        Notification::assertSentTo($user, VerifyEmailNotification::class);

        // Regression (found by HTTP smoke test): the new session must survive the next request.
        $this->getJson($this->userUrl('api/v1/user/auth/me'))->assertOk()->assertJsonPath('data.email', 'sita@example.test');
    }

    public function test_registration_validation(): void
    {
        User::factory()->create(['email' => 'taken@example.test', 'username' => 'taken']);

        $this->postJson($this->userUrl('api/v1/user/auth/register'), $this->payload(['email' => 'TAKEN@example.test']))
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR')->assertJsonValidationErrors('email');
        $this->postJson($this->userUrl('api/v1/user/auth/register'), $this->payload(['adult_confirmation' => false]))
            ->assertJsonValidationErrors('adult_confirmation');
        $this->postJson($this->userUrl('api/v1/user/auth/register'), $this->payload(['password' => 'short', 'password_confirmation' => 'short']))
            ->assertJsonValidationErrors('password');
        $tooLong = str_repeat('a', 73);
        $this->postJson($this->userUrl('api/v1/user/auth/register'), $this->payload(['password' => $tooLong, 'password_confirmation' => $tooLong]))
            ->assertJsonValidationErrors('password');
    }

    public function test_there_is_no_admin_registration(): void
    {
        $this->postJson($this->adminUrl('api/v1/admin/auth/register'), $this->payload())->assertNotFound();
        $this->assertSame(0, AdminUser::query()->count());
    }

    public function test_user_login_without_mfa_authenticates_and_records_last_login(): void
    {
        $user = User::factory()->create(['email' => 'ram@example.test']);

        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => ' RAM@example.test ', 'password' => 'password'])
            ->assertOk()->assertJsonPath('data.next_action', 'authenticated')->assertJsonPath('data.identity.type', 'user');

        $this->assertNotNull($user->fresh()->last_login_at);
        $this->getJson($this->userUrl('api/v1/user/auth/me'))->assertOk()->assertJsonPath('data.id', $user->id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.login', 'actor_user_id' => $user->id]);
    }

    public function test_failed_login_is_generic_for_wrong_password_unknown_email_and_inactive_account(): void
    {
        User::factory()->create(['email' => 'known@example.test']);
        User::factory()->inactive()->create(['email' => 'off@example.test']);

        foreach ([['known@example.test', 'wrong password'], ['nobody@example.test', 'password'], ['off@example.test', 'password']] as [$email, $password]) {
            $this->postJson($this->userUrl('api/v1/user/auth/login'), compact('email', 'password'))
                ->assertUnprocessable()
                ->assertExactJson([
                    'message' => 'These credentials do not match our records.',
                    'code' => 'AUTH_FAILED',
                    'errors' => ['email' => ['These credentials do not match our records.']],
                ]);
        }

        $this->getJson($this->userUrl('api/v1/user/auth/me'))->assertUnauthorized();
    }

    public function test_soft_deleted_user_cannot_log_in(): void
    {
        User::factory()->create(['email' => 'gone@example.test'])->delete();

        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'gone@example.test', 'password' => 'password'])
            ->assertJsonPath('code', 'AUTH_FAILED');
    }

    public function test_unverified_user_logs_in_with_verify_email_next_action(): void
    {
        User::factory()->unverified()->create(['email' => 'new@example.test']);

        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'new@example.test', 'password' => 'password'])
            ->assertOk()->assertJsonPath('data.next_action', 'verify_email');
    }

    public function test_login_is_rate_limited(): void
    {
        User::factory()->create(['email' => 'target@example.test']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'target@example.test', 'password' => 'nope'])->assertUnprocessable();
        }

        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'target@example.test', 'password' => 'password'])
            ->assertTooManyRequests()->assertJsonPath('code', 'TOO_MANY_REQUESTS');
    }

    public function test_logout_clears_the_session(): void
    {
        $this->signedInUser();

        $this->postJson($this->userUrl('api/v1/user/auth/logout'))->assertNoContent();
        $this->getJson($this->userUrl('api/v1/user/auth/me'))->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
    }
}

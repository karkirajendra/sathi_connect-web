<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Activity\Activity;
use App\Models\Audit\AuditLog;
use App\Models\Rbac\Role;
use App\Models\User\User;
use App\Notifications\Admin\PasswordSetByStaffNotification;
use App\Notifications\Auth\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

/** Staff add, edit and close (delete) member accounts. */
final class MemberAccountTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        Notification::fake();
    }

    private function newMember(array $overrides = []): array
    {
        return $overrides + [
            'first_name' => 'Sita', 'last_name' => 'Gurung', 'username' => 'sita_g', 'email' => 'sita@example.test',
            'mobile' => '9841234567', 'reason' => 'Signed up at the community event', 'generate' => true,
        ];
    }

    public function test_staff_add_a_member_who_gets_an_emailed_password_and_finishes_setup_themselves(): void
    {
        [$mod, $modSecret] = $this->staff('mod@example.test', Role::MODERATOR);
        $this->loginAdmin($mod, $modSecret, stepUp: true);
        $this->postJson($this->adminUrl('api/v1/admin/users'), $this->newMember())->assertForbidden();

        [$root, $secret] = $this->staff('root@example.test', Role::SUPER_ADMIN);
        $this->loginAdmin($root, $secret);
        $this->postJson($this->adminUrl('api/v1/admin/users'), $this->newMember(['username' => 'Bad Name!', 'email' => 'nope']))
            ->assertUnprocessable()->assertJsonValidationErrors(['username', 'email']);

        $res = $this->postJson($this->adminUrl('api/v1/admin/users'), $this->newMember())->assertCreated()
            ->assertJsonPath('data.username', 'sita_g')->assertJsonPath('data.generated', true)->assertJsonMissingPath('data.password');
        $user = User::query()->findOrFail($res->json('data.id'));
        $this->assertTrue($user->password_must_change);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertNull($user->profile->adult_confirmed_at, 'the member confirms 18+ themselves');

        $sent = null;
        Notification::assertSentTo($user, PasswordSetByStaffNotification::class, function (PasswordSetByStaffNotification $n) use ($user, &$sent): bool {
            $mail = $n->toMail($user);
            preg_match('/\*\*([A-Za-z0-9-]{19})\*\*/', implode("\n", $mail->introLines), $m);
            $sent = $m[1] ?? null;

            return $mail->subject === 'Your SathiConnect account is ready';
        });
        $this->assertNotNull($sent);
        $this->assertSame(1, AuditLog::query()->where('action', 'admin.user.created')->count());
        $this->assertStringNotContainsString($sent, json_encode(AuditLog::query()->get()->toArray()));

        // Duplicate username/email are refused.
        $this->postJson($this->adminUrl('api/v1/admin/users'), $this->newMember())->assertUnprocessable()->assertJsonValidationErrors(['username', 'email']);

        // The member can sign in with the emailed password and is sent to change it.
        $this->postJson($this->adminUrl('api/v1/admin/auth/logout'));
        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'sita@example.test', 'password' => $sent])->assertOk();
        $this->getJson($this->userUrl('api/v1/user/profile'))->assertForbidden()->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');
    }

    public function test_staff_edit_a_member_and_an_email_change_needs_verification(): void
    {
        $member = $this->member('old@example.test');
        [$root, $secret] = $this->staff('root@example.test', Role::SUPER_ADMIN);
        $this->loginAdmin($root, $secret);

        $payload = ['first_name' => 'Asha', 'middle_name' => null, 'last_name' => 'Rai', 'username' => $member->username,
            'email' => 'new@example.test', 'mobile' => '9851234567', 'reason' => 'Member asked by phone'];
        $this->patchJson($this->adminUrl("api/v1/admin/users/{$member->id}"), ['reason' => 'x'] + $payload)->assertUnprocessable();
        $this->patchJson($this->adminUrl("api/v1/admin/users/{$member->id}"), $payload)
            ->assertOk()->assertJsonPath('data.full_name', 'Asha Rai')->assertJsonPath('data.email', 'new@example.test')->assertJsonPath('data.email_verified', false);

        Notification::assertSentTo($member->fresh(), VerifyEmailNotification::class);
        $audit = AuditLog::query()->where('action', 'admin.user.updated')->firstOrFail();
        $this->assertContains('email', $audit->safe_changes['fields']);
        $this->assertStringNotContainsString('new@example.test', json_encode($audit->safe_changes), 'values are not stored');

        $other = $this->member('taken@example.test');
        $this->patchJson($this->adminUrl("api/v1/admin/users/{$member->id}"), ['email' => 'taken@example.test'] + $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertNotNull($other);
    }

    public function test_staff_close_an_account_with_fresh_mfa_and_its_future_plans_are_cancelled(): void
    {
        $member = $this->member('host@example.test');
        $plan = Activity::factory()->published()->create(['host_user_id' => $member->id, 'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addHours(2)]);
        [$root, $secret] = $this->staff('root@example.test', Role::SUPER_ADMIN);

        $this->loginAdmin($root, $secret);
        $this->deleteJson($this->adminUrl("api/v1/admin/users/{$member->id}"), ['reason' => 'Requested closure'])
            ->assertForbidden()->assertJsonPath('code', 'REAUTH_REQUIRED');

        $this->loginAdmin($root, $secret, stepUp: true);
        $this->deleteJson($this->adminUrl("api/v1/admin/users/{$member->id}"), [])->assertUnprocessable();
        $this->deleteJson($this->adminUrl("api/v1/admin/users/{$member->id}"), ['reason' => 'Requested closure by email'])
            ->assertOk()->assertJsonPath('data.closed', true)->assertJsonPath('data.is_active', false);

        $this->assertSoftDeleted($member);
        $this->assertSame('cancelled', $plan->fresh()->status->value);
        $this->assertSame(1, AuditLog::query()->where('action', 'admin.user.closed')->count());

        // Still visible to staff, but cannot be edited.
        $this->getJson($this->adminUrl("api/v1/admin/users/{$member->id}"))->assertOk()->assertJsonPath('data.closed', true);
        $this->postJson($this->adminUrl('api/v1/admin/auth/logout'));
        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'host@example.test', 'password' => 'password'])->assertStatus(422);
    }
}

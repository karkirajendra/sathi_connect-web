<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Audit\AuditLog;
use App\Models\Chat\Conversation;
use App\Models\Rbac\Role;
use App\Models\User\User;
use App\Notifications\Admin\PasswordSetByStaffNotification;
use App\Services\Social\ConnectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

/** Staff set a member's password (emailed) and the read-only "view as member". */
final class MemberAccessTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_staff_set_password_is_emailed_revokes_sessions_and_must_be_changed(): void
    {
        Notification::fake();
        $member = $this->member('asha@example.test');
        $versionBefore = (int) $member->auth_version;

        // A moderator lacks the permission.
        [$mod, $modSecret] = $this->staff('mod@example.test', Role::MODERATOR);
        $this->loginAdmin($mod, $modSecret, stepUp: true);
        $this->postJson($this->adminUrl("api/v1/admin/users/{$member->id}/password"), ['reason' => 'Asked by phone', 'generate' => true])->assertForbidden();

        // Super admin without a fresh MFA confirmation: step-up required.
        [$root, $secret] = $this->staff('root@example.test', Role::SUPER_ADMIN);
        $this->loginAdmin($root, $secret);
        $this->postJson($this->adminUrl("api/v1/admin/users/{$member->id}/password"), ['reason' => 'Asked by phone', 'generate' => true])
            ->assertForbidden()->assertJsonPath('code', 'REAUTH_REQUIRED');

        // With step-up, a typed password that is too short is refused.
        $this->loginAdmin($root, $secret, stepUp: true);
        $this->postJson($this->adminUrl("api/v1/admin/users/{$member->id}/password"), ['reason' => 'Asked by phone', 'generate' => false, 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertUnprocessable();

        $temp = 'Temporary-pass-2026';
        $this->postJson($this->adminUrl("api/v1/admin/users/{$member->id}/password"), ['reason' => 'Locked out, verified by phone', 'generate' => false, 'password' => $temp, 'password_confirmation' => $temp])
            ->assertOk()->assertJsonPath('data.emailed_to', 'asha@example.test')->assertJsonPath('data.must_change', true)
            ->assertJsonMissingPath('data.password');

        $member->refresh();
        $this->assertTrue(Hash::check($temp, $member->password));
        $this->assertTrue($member->password_must_change);
        $this->assertGreaterThan($versionBefore, (int) $member->auth_version);
        Notification::assertSentTo($member, PasswordSetByStaffNotification::class, function (PasswordSetByStaffNotification $n) use ($member, $temp): bool {
            return str_contains(implode("\n", $n->toMail($member)->introLines), $temp) && ! str_contains(json_encode($n->toArray($member)), $temp);
        });
        $audit = AuditLog::query()->where('action', 'admin.user.password_set')->firstOrFail();
        $this->assertSame($root->id, (int) $audit->actor_admin_user_id);
        $this->assertStringNotContainsString($temp, json_encode($audit->toArray()));

        // The member signs in with the temporary password and can only change it.
        $this->postJson($this->adminUrl('api/v1/admin/auth/logout'));
        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'asha@example.test', 'password' => $temp])->assertOk();
        $this->getJson($this->userUrl('api/v1/user/profile'))->assertForbidden()->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');
        $this->get($this->userUrl('app/dashboard'))->assertRedirect('/app/settings/security?password=required');
        $this->putJson($this->userUrl('api/v1/user/auth/password'), ['current_password' => $temp, 'password' => 'My-own-new-password', 'password_confirmation' => 'My-own-new-password'])
            ->assertSuccessful();
        $this->assertFalse($member->fresh()->password_must_change);
        $this->getJson($this->userUrl('api/v1/user/profile'))->assertOk();
    }

    public function test_generated_password_is_strong_and_never_returned(): void
    {
        Notification::fake();
        $member = $this->member('bikash@example.test');
        [$root, $secret] = $this->staff('root@example.test', Role::SUPER_ADMIN);
        $this->loginAdmin($root, $secret, stepUp: true);

        $this->postJson($this->adminUrl("api/v1/admin/users/{$member->id}/password"), ['reason' => 'Requested reset', 'generate' => true])
            ->assertOk()->assertJsonPath('data.generated', true)->assertJsonMissingPath('data.password');

        Notification::assertSentTo($member, PasswordSetByStaffNotification::class, function (PasswordSetByStaffNotification $n) use ($member): bool {
            preg_match('/\*\*(.+)\*\*/', implode("\n", $n->toMail($member)->introLines), $m);

            return isset($m[1]) && strlen($m[1]) === 19 && Hash::check($m[1], $member->fresh()->password);
        });
    }

    public function test_staff_view_is_read_only_hides_messages_and_expires(): void
    {
        Notification::fake();
        $member = $this->member('sita@example.test');
        $friend = $this->member('ram@example.test');
        $connections = app(ConnectionService::class);
        $connections->accept($friend, $connections->request($member, $friend->id));
        $conversationId = Conversation::query()->latest('id')->value('id');
        $this->assertNotNull($conversationId);
        $member->refresh();
        $seenBefore = $member->last_seen_at;
        [$root, $secret] = $this->staff('root@example.test', Role::SUPER_ADMIN);
        $this->loginAdmin($root, $secret, stepUp: true);

        $url = $this->postJson($this->adminUrl("api/v1/admin/users/{$member->id}/impersonate"), ['reason' => 'Member reports a blank dashboard'])
            ->assertOk()->json('data.url');
        $this->assertMatchesRegularExpression('#/impersonate/[A-Za-z0-9]{48}$#', $url);
        $path = parse_url($url, PHP_URL_PATH);

        $this->get($this->userUrl(ltrim($path, '/')))->assertRedirect('/app/dashboard');
        $this->getJson($this->userUrl('api/v1/user/profile'))->assertOk()->assertJsonPath('data.username', $member->username);

        // Read-only, and chats stay private.
        $this->patchJson($this->userUrl('api/v1/user/profile'), ['first_name' => 'Hacked'])->assertForbidden()->assertJsonPath('code', 'IMPERSONATION_READ_ONLY');
        $this->getJson($this->userUrl("api/v1/user/conversations/{$conversationId}/messages"))->assertForbidden()->assertJsonPath('code', 'IMPERSONATION_PRIVATE');
        $this->assertNotSame('Hacked', $member->fresh()->first_name);
        $this->assertEquals($seenBefore, $member->fresh()->last_seen_at);

        // The link works once only.
        $this->postJson($this->userUrl('api/v1/user/impersonation/exit'))->assertOk();
        $this->get($this->userUrl(ltrim($path, '/')))->assertOk()->assertSee('Staff link not valid');
        $this->getJson($this->userUrl('api/v1/user/profile'))->assertUnauthorized();

        $actions = AuditLog::query()->where('subject_id', $member->id)->pluck('action')->all();
        $this->assertContains('admin.user.impersonation_issued', $actions);
        $this->assertContains('admin.user.impersonation_started', $actions);
        $this->assertContains('admin.user.impersonation_ended', $actions);

        // A new view ends by itself after 30 minutes.
        $this->loginAdmin($root, $secret, stepUp: true);
        $path = parse_url($this->postJson($this->adminUrl("api/v1/admin/users/{$member->id}/impersonate"), ['reason' => 'Second look'])->json('data.url'), PHP_URL_PATH);
        $this->get($this->userUrl(ltrim($path, '/')))->assertRedirect('/app/dashboard');
        $this->travel(31)->minutes();
        $this->getJson($this->userUrl('api/v1/user/profile'))->assertUnauthorized()->assertJsonPath('code', 'IMPERSONATION_ENDED');
    }

    public function test_link_expires_after_a_minute_and_needs_permission(): void
    {
        $member = $this->member('hari@example.test');
        [$mgr, $mgrSecret] = $this->staff('mgr@example.test', Role::ADMIN_MANAGER);
        $this->loginAdmin($mgr, $mgrSecret, stepUp: true);
        $this->postJson($this->adminUrl("api/v1/admin/users/{$member->id}/impersonate"), ['reason' => 'Check'])->assertForbidden();

        [$root, $secret] = $this->staff('root@example.test', Role::SUPER_ADMIN);
        $this->loginAdmin($root, $secret, stepUp: true);
        $path = parse_url($this->postJson($this->adminUrl("api/v1/admin/users/{$member->id}/impersonate"), ['reason' => 'Check'])->json('data.url'), PHP_URL_PATH);
        $this->travel(61)->seconds();
        $this->get($this->userUrl(ltrim($path, '/')))->assertOk()->assertSee('Staff link not valid');
    }

    public function test_member_page_shows_profile_and_figures_but_no_secrets(): void
    {
        $member = $this->member('gita@example.test');
        $member->profile->forceFill(['bio' => 'Weekend hiker from Patan.'])->save();
        [$mod, $secret] = $this->staff('mod@example.test', Role::MODERATOR);
        $this->loginAdmin($mod, $secret);

        $json = $this->getJson($this->adminUrl("api/v1/admin/users/{$member->id}"))->assertOk()
            ->assertJsonPath('data.profile.bio', 'Weekend hiker from Patan.')
            ->assertJsonPath('data.profile.experience_level', 'intermediate')
            ->assertJsonStructure(['data' => ['avatar_url', 'last_seen_at', 'password_must_change',
                'profile' => ['interests', 'categories', 'availability', 'area', 'radius_km'],
                'stats' => ['hosted', 'joined', 'rides_offered', 'seats_booked', 'connections', 'blocked_by', 'rating', 'devices'],
                'recent_plans', 'recent_reviews']])
            ->json('data');
        $flat = json_encode($json);
        foreach (['"password"', 'mfa_secret', 'recovery', 'remember_token', 'auth_token', 'endpoint'] as $secretKey) {
            $this->assertStringNotContainsString($secretKey, $flat);
        }

        $this->getJson($this->adminUrl('api/v1/admin/users?identity=verified'))->assertOk()
            ->assertJsonStructure(['meta' => ['summary' => ['total', 'active', 'suspended', 'closed', 'identity_verified', 'identity_pending', 'new_this_week']],
                'data' => [['avatar_url', 'area', 'identity_pending']]]);
    }

    // Regression: closed accounts are also inactive, so they used to appear
    // under "Suspended" (14 rows while the card said 1).
    public function test_status_filter_separates_suspended_from_closed_accounts(): void
    {
        $active = User::factory()->create();
        $suspended = User::factory()->create(['is_active' => false]);
        $closed = User::factory()->create(['is_active' => false]);
        $closed->delete();
        [$mod, $secret] = $this->staff('mod@example.test', Role::MODERATOR);
        $this->loginAdmin($mod, $secret);

        $ids = fn (string $query) => array_column($this->getJson($this->adminUrl("api/v1/admin/users?{$query}"))->assertOk()->json('data'), 'id');

        $this->assertSame([$suspended->id], $ids('status=suspended'));
        $this->assertSame([$suspended->id], $ids('active=0'), 'older boolean form behaves the same');
        $this->assertSame([$closed->id], $ids('status=closed'));
        $this->assertContains($active->id, $ids('status=active'));
        $this->assertNotContains($closed->id, $ids('status=active'));
        $this->getJson($this->adminUrl('api/v1/admin/users'))->assertJsonPath('meta.summary.suspended', 1)->assertJsonPath('meta.summary.closed', 1);
    }
}

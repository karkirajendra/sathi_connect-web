<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Http\Middleware\UsePortalSessionCookie;
use App\Models\AdminUser\AdminUser;
use App\Models\Rbac\Role;
use App\Models\User\User;
use App\Notifications\Auth\ResetPasswordNotification;
use App\Services\Audit\AuditLogger;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

final class SessionSecurityTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        // Probe route for the admin permission middleware (real admin features arrive in Phase 7).
        Route::middleware(['web', 'portal:admin', 'portal.auth', 'admin.permission:users.view'])
            ->get('api/v1/admin/_probe/users-view', fn () => response()->json(['ok' => true]));
        Route::middleware(['web', 'portal:admin', 'portal.auth', 'admin.permission:roles.manage'])
            ->get('api/v1/admin/_probe/roles-manage', fn () => response()->json(['ok' => true]));
    }

    public function test_apis_only_exist_on_their_own_host(): void
    {
        User::factory()->create(['email' => 'u@example.test']);

        $this->postJson($this->adminUrl('api/v1/user/auth/login'), ['email' => 'u@example.test', 'password' => 'password'])->assertNotFound();
        $this->postJson($this->userUrl('api/v1/admin/auth/login'), ['email' => 'u@example.test', 'password' => 'password'])->assertNotFound();
    }

    public function test_each_host_uses_its_own_session_cookie(): void
    {
        $middleware = new UsePortalSessionCookie;

        $middleware->handle(Request::create($this->adminUrl('api/v1/admin/auth/me')), fn () => response(''));
        $this->assertSame('sathiconnect_admin_session', config('session.cookie'));
        $this->assertNull(config('session.domain'));

        $middleware->handle(Request::create($this->userUrl('api/v1/user/auth/me')), fn () => response(''));
        $this->assertSame('sathiconnect_session', config('session.cookie'));
    }

    public function test_user_identity_never_authenticates_on_admin_api_even_with_same_email_and_id(): void
    {
        DB::table('users')->insert(['id' => 900, 'first_name' => 'A', 'last_name' => 'B', 'username' => 'dup', 'email' => 'dup@example.test', 'password' => bcrypt('password'), 'email_verified_at' => now()]);
        DB::table('admin_users')->insert(['id' => 900, 'first_name' => 'A', 'last_name' => 'B', 'username' => 'dup', 'email' => 'dup@example.test', 'password' => bcrypt('other password!'), 'email_verified_at' => now()]);

        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'dup@example.test', 'password' => 'password'])->assertOk();
        $this->getJson($this->adminUrl('api/v1/admin/auth/me'))->assertUnauthorized();
        $this->postJson($this->adminUrl('api/v1/admin/auth/login'), ['email' => 'dup@example.test', 'password' => 'password'])
            ->assertConflict()->assertJsonPath('code', 'OTHER_PORTAL_ACTIVE');
    }

    public function test_pending_mfa_session_cannot_reach_protected_endpoints(): void
    {
        $user = User::factory()->create(['email' => 'mfa@example.test']);
        $this->enableMfa($user);
        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'mfa@example.test', 'password' => 'password']);

        foreach (['auth/me', 'auth/mfa/status'] as $path) {
            $this->getJson($this->userUrl('api/v1/user/'.$path))->assertUnauthorized();
        }
        $this->putJson($this->userUrl('api/v1/user/auth/password'), [])->assertUnauthorized();
    }

    public function test_stale_session_is_rejected_after_auth_version_changes(): void
    {
        $user = $this->signedInUser();
        DB::table('users')->where('id', $user->id)->increment('auth_version');

        $this->getJson($this->userUrl('api/v1/user/auth/me'))->assertUnauthorized()->assertJsonPath('code', 'SESSION_REVOKED');
        $this->getJson($this->userUrl('api/v1/user/auth/me'))->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_suspended_or_deleted_accounts_lose_access_immediately(): void
    {
        $user = $this->signedInUser();
        DB::table('users')->where('id', $user->id)->update(['is_active' => false]);
        $this->getJson($this->userUrl('api/v1/user/auth/me'))->assertUnauthorized()->assertJsonPath('code', 'ACCOUNT_INACTIVE');

        $this->postJson($this->userUrl('api/v1/user/auth/logout'));
        $other = User::factory()->create(['email' => 'two@example.test']);
        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'two@example.test', 'password' => 'password'])->assertOk();
        $other->delete();
        $this->getJson($this->userUrl('api/v1/user/auth/me'))->assertUnauthorized();
    }

    public function test_admin_idle_timeout_is_twenty_minutes_and_user_two_hours(): void
    {
        $this->signedInAdmin();
        $this->travel(19)->minutes();
        $this->getJson($this->adminUrl('api/v1/admin/auth/me'))->assertOk();
        $this->travel(21)->minutes();
        $this->getJson($this->adminUrl('api/v1/admin/auth/me'))->assertUnauthorized()->assertJsonPath('code', 'SESSION_EXPIRED');

        $this->travelBack();
        $this->signedInUser();
        $this->travel(119)->minutes();
        $this->getJson($this->userUrl('api/v1/user/auth/me'))->assertOk();
        $this->travel(121)->minutes();
        $this->getJson($this->userUrl('api/v1/user/auth/me'))->assertUnauthorized()->assertJsonPath('code', 'SESSION_EXPIRED');
    }

    public function test_admin_absolute_lifetime_is_eight_hours_even_when_active(): void
    {
        $this->signedInAdmin();

        for ($i = 0; $i < 30; $i++) {
            $this->travel(19)->minutes();
            $response = $this->getJson($this->adminUrl('api/v1/admin/auth/me'));
            if ($response->status() === 401) {
                $response->assertJsonPath('code', 'SESSION_EXPIRED');
                $this->assertGreaterThanOrEqual(8 * 60, ($i + 1) * 19);

                return;
            }
        }

        $this->fail('Admin session outlived the absolute lifetime.');
    }

    public function test_admin_permission_middleware_enforces_rbac(): void
    {
        $this->signedInAdmin(Role::MODERATOR);

        $this->getJson($this->adminUrl('api/v1/admin/_probe/users-view'))->assertOk();
        $this->getJson($this->adminUrl('api/v1/admin/_probe/roles-manage'))->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_csrf_is_enforced_on_state_changing_requests(): void
    {
        config(['sathi.testing.enforce_csrf' => true]);
        User::factory()->create(['email' => 'u@example.test']);

        $login = ['email' => 'u@example.test', 'password' => 'password'];

        // No token, no origin signal / cross-site / sibling portal (same-site): all rejected.
        $this->postJson($this->userUrl('api/v1/user/auth/login'), $login)
            ->assertStatus(419)->assertJsonPath('code', 'CSRF_TOKEN_MISMATCH');
        foreach (['cross-site', 'same-site', 'none'] as $site) {
            $this->withHeader('Sec-Fetch-Site', $site)->postJson($this->userUrl('api/v1/user/auth/login'), $login)->assertStatus(419);
        }

        // Browser-attested same-origin request is accepted.
        $this->withHeader('Sec-Fetch-Site', 'same-origin')->postJson($this->userUrl('api/v1/user/auth/login'), $login)->assertOk();
    }

    public function test_api_responses_carry_security_headers_and_request_id(): void
    {
        $response = $this->getJson($this->userUrl('api/v1/user/auth/me'));

        $response->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $response->headers->get('X-Request-Id'));
    }

    public function test_bootstrap_command_provisions_one_super_admin_who_must_set_password_and_enroll(): void
    {
        $this->seed(RbacSeeder::class);

        $this->assertSame(0, Artisan::call('sathi:admin:bootstrap', [
            'email' => 'Founder@Example.test', '--first-name' => 'Hari', '--last-name' => 'Karki', '--username' => 'hari_admin',
        ]));
        $this->assertSame(1, Artisan::call('sathi:admin:bootstrap', [
            'email' => 'second@example.test', '--first-name' => 'A', '--last-name' => 'B', '--username' => 'second',
        ]), 'second bootstrap refused');

        $admin = AdminUser::query()->where('email', 'founder@example.test')->firstOrFail();
        $this->assertTrue($admin->isSuperAdmin());
        $this->assertNull($admin->email_verified_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.provisioned', 'subject_id' => $admin->id, 'actor_admin_user_id' => null]);

        $token = null;
        Notification::assertSentTo($admin, ResetPasswordNotification::class, function ($n) use (&$token): bool {
            $token = $n->token;

            return $n->invitation;
        });

        $this->postJson($this->adminUrl('api/v1/admin/auth/reset-password'), [
            'email' => 'founder@example.test', 'token' => $token, 'password' => 'founder pass phrase', 'password_confirmation' => 'founder pass phrase',
        ])->assertOk();
        $this->assertNotNull($admin->fresh()->email_verified_at, 'invitation acceptance verifies the mailbox');

        $this->postJson($this->adminUrl('api/v1/admin/auth/login'), ['email' => 'founder@example.test', 'password' => 'founder pass phrase'])
            ->assertJsonPath('data.next_action', 'mfa_enroll');
    }

    public function test_unverified_admin_cannot_sign_in(): void
    {
        AdminUser::factory()->create(['email' => 'pending@example.test', 'email_verified_at' => null]);

        $this->postJson($this->adminUrl('api/v1/admin/auth/login'), ['email' => 'pending@example.test', 'password' => 'password'])
            ->assertJsonPath('code', 'AUTH_FAILED');
    }

    public function test_audit_log_never_stores_secrets(): void
    {
        $user = $this->signedInUser();
        app(AuditLogger::class)->record('test.redaction', $user, $user, [
            'password' => 'x', 'token' => 'y', 'recovery_codes' => ['z'], 'mfa_secret_code' => 's', 'nested' => ['body' => 'msg', 'keep' => 1], 'reason' => 'ok',
        ]);

        $row = DB::table('audit_logs')->where('action', 'test.redaction')->first();
        $this->assertSame(['nested' => ['keep' => 1], 'reason' => 'ok'], json_decode($row->safe_changes, true));
    }
}

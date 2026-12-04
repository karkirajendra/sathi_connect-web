<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\Catalog\CategoryKind;
use App\Models\Activity\Activity;
use App\Models\AdminUser\AdminUser;
use App\Models\Catalog\Location;
use App\Models\Rbac\Permission;
use App\Models\Rbac\Role;
use App\Models\User\User;
use App\Notifications\Auth\ResetPasswordNotification;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\MatchingSettingSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

final class AccessAdministrationTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed([RbacSeeder::class, CatalogSeeder::class, MatchingSettingSeeder::class]);
    }

    private function roleWith(string $name, array $permissions): Role
    {
        $role = Role::query()->forceCreate(['name' => $name, 'is_system' => false, 'is_active' => true]);
        $role->permissions()->sync(Permission::query()->whereIn('name', $permissions)->pluck('id'));

        return $role;
    }

    public function test_permission_matrix_is_enforced_per_route(): void
    {
        [$mod, $s] = $this->staff('mod@staff.example.test', Role::MODERATOR);
        $this->loginAdmin($mod, $s);

        $this->getJson($this->adminUrl('api/v1/admin/catalog/categories'))->assertOk();                 // catalog.view
        $this->postJson($this->adminUrl('api/v1/admin/catalog/categories'), ['name' => 'Yoga', 'kind' => 'local'])->assertForbidden();
        $this->getJson($this->adminUrl('api/v1/admin/admins'))->assertForbidden();
        $this->getJson($this->adminUrl('api/v1/admin/roles'))->assertForbidden();
        $this->getJson($this->adminUrl('api/v1/admin/audit-logs'))->assertForbidden();
        $this->postJson($this->adminUrl('api/v1/admin/matching-settings'), [])->assertForbidden();
        $this->getJson($this->adminUrl('api/v1/admin/matching-settings'))->assertOk();                 // matching.view

        $dashboard = $this->getJson($this->adminUrl('api/v1/admin/dashboard'))->assertOk()->json('data');
        $this->assertArrayHasKey('reports', $dashboard);
        $this->assertArrayNotHasKey('recent_audit', $dashboard, 'dashboard is permission-scoped');
    }

    public function test_super_admin_provisions_staff_by_invitation_only(): void
    {
        [$root, $s] = $this->staff('root@staff.example.test', Role::SUPER_ADMIN);
        $this->loginAdmin($root, $s);

        $response = $this->postJson($this->adminUrl('api/v1/admin/admins'), [
            'email' => 'New.Mod@Staff.Example.test', 'first_name' => 'Sita', 'last_name' => 'Rai', 'username' => 'sita_mod',
            'role_ids' => [Role::query()->where('name', Role::MODERATOR)->value('id')], 'password' => 'chosen-by-attacker', 'is_mfa_enabled' => true,
        ])->assertCreated()->assertJsonPath('data.email', 'new.mod@staff.example.test')->assertJsonPath('data.is_mfa_enabled', false);

        $this->assertStringNotContainsString('password', $response->getContent());
        $created = AdminUser::query()->where('email', 'new.mod@staff.example.test')->firstOrFail();
        $this->assertFalse(Hash::check('chosen-by-attacker', $created->password));
        Notification::assertSentTo($created, ResetPasswordNotification::class, fn ($n) => $n->invitation);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.provisioned', 'actor_admin_user_id' => $root->id, 'subject_id' => $created->id]);
    }

    public function test_no_privilege_escalation_or_self_role_changes(): void
    {
        // A staff manager who may manage admins/roles but lacks catalog.manage.
        $managerRole = $this->roleWith('staff_manager', ['admins.manage', 'roles.manage', 'users.view']);
        [$manager, $s] = $this->staff('mgr@staff.example.test');
        $manager->roles()->attach($managerRole->id);
        $target = AdminUser::factory()->create();
        $catalogRole = $this->roleWith('catalog_editor', ['catalog.manage']);
        $catalogPermission = Permission::query()->where('name', 'catalog.manage')->value('id');

        $this->loginAdmin($manager, $s, stepUp: true);
        $this->putJson($this->adminUrl("api/v1/admin/admins/{$target->id}/roles"), ['role_ids' => [$catalogRole->id]])
            ->assertForbidden()->assertJsonPath('code', 'PRIVILEGE_ESCALATION');
        $this->putJson($this->adminUrl("api/v1/admin/admins/{$target->id}/roles"), ['role_ids' => [Role::query()->where('name', Role::SUPER_ADMIN)->value('id')]])
            ->assertForbidden()->assertJsonPath('code', 'PRIVILEGE_ESCALATION');
        $this->putJson($this->adminUrl("api/v1/admin/admins/{$manager->id}/roles"), ['role_ids' => [$managerRole->id]])
            ->assertForbidden()->assertJsonPath('code', 'SELF_ESCALATION');
        $this->postJson($this->adminUrl('api/v1/admin/roles'), ['name' => 'sneaky', 'permission_ids' => [$catalogPermission]])
            ->assertForbidden()->assertJsonPath('code', 'PRIVILEGE_ESCALATION');
        $this->putJson($this->adminUrl("api/v1/admin/admins/{$target->id}/roles"), ['role_ids' => [$managerRole->id]])->assertOk(); // within own authority
    }

    public function test_sensitive_staff_changes_need_recent_mfa_and_revoke_target_sessions(): void
    {
        [$root, $s] = $this->staff('root@staff.example.test', Role::SUPER_ADMIN);
        [$target] = $this->staff('t@staff.example.test', Role::MODERATOR);
        $version = $target->fresh()->auth_version;

        $this->loginAdmin($root, $s);
        $this->putJson($this->adminUrl("api/v1/admin/admins/{$target->id}/roles"), ['role_ids' => []])->assertForbidden()->assertJsonPath('code', 'REAUTH_REQUIRED');
        $this->postJson($this->adminUrl("api/v1/admin/admins/{$target->id}/reset-mfa"), ['reason' => 'Lost phone'])->assertForbidden()->assertJsonPath('code', 'REAUTH_REQUIRED');

        $this->loginAdmin($root, $s, stepUp: true);
        $this->putJson($this->adminUrl("api/v1/admin/admins/{$target->id}/roles"), ['role_ids' => []])->assertOk()->assertJsonPath('data.roles', []);
        $this->assertSame($version + 1, $target->fresh()->auth_version, 'role change revokes the target sessions');

        $this->postJson($this->adminUrl("api/v1/admin/admins/{$target->id}/reset-mfa"), ['reason' => 'Lost phone'])->assertOk()->assertJsonPath('data.is_mfa_enabled', false);
        $this->assertNull($target->fresh()->mfa_secret_code);
        $this->postJson($this->adminUrl("api/v1/admin/admins/{$root->id}/reset-mfa"), ['reason' => 'self'])->assertForbidden();
    }

    public function test_the_last_active_super_admin_cannot_be_removed(): void
    {
        [$root] = $this->staff('root@staff.example.test', Role::SUPER_ADMIN);
        $role = $this->roleWith('staff_manager', ['admins.manage', 'roles.manage']);
        [$manager, $s] = $this->staff('mgr@staff.example.test');
        $manager->roles()->attach($role->id);

        $this->loginAdmin($manager, $s, stepUp: true);
        $this->postJson($this->adminUrl("api/v1/admin/admins/{$root->id}/suspend"), ['reason' => 'takeover'])->assertConflict()->assertJsonPath('code', 'LAST_SUPER_ADMIN');
        $this->putJson($this->adminUrl("api/v1/admin/admins/{$root->id}/roles"), ['role_ids' => [$role->id]])->assertConflict()->assertJsonPath('code', 'LAST_SUPER_ADMIN');
        $this->assertTrue($root->fresh()->is_active);
        $this->assertTrue($root->fresh()->isSuperAdmin());

        [$second] = $this->staff('root2@staff.example.test', Role::SUPER_ADMIN);
        $this->postJson($this->adminUrl("api/v1/admin/admins/{$root->id}/suspend"), ['reason' => 'Left the team'])->assertOk(); // another super-admin remains
        $this->assertTrue($second->fresh()->is_active);
    }

    public function test_builtin_super_admin_role_is_protected(): void
    {
        [$root, $s] = $this->staff('root@staff.example.test', Role::SUPER_ADMIN);
        $super = Role::query()->where('name', Role::SUPER_ADMIN)->firstOrFail();

        $this->loginAdmin($root, $s, stepUp: true);
        $this->patchJson($this->adminUrl("api/v1/admin/roles/{$super->id}"), ['permission_ids' => []])->assertForbidden()->assertJsonPath('code', 'PROTECTED_ROLE');
        $this->postJson($this->adminUrl("api/v1/admin/roles/{$super->id}/archive"))->assertForbidden();
        $this->getJson($this->adminUrl('api/v1/admin/permissions'))->assertOk()->assertJsonCount(17, 'data'); // incl. users.password, users.impersonate, users.manage
    }

    public function test_catalog_management_archives_instead_of_deleting_and_protects_used_rows(): void
    {
        [$root, $s] = $this->staff('root@staff.example.test', Role::SUPER_ADMIN);
        $this->loginAdmin($root, $s);

        $id = $this->postJson($this->adminUrl('api/v1/admin/catalog/categories'), ['name' => 'Rock Climbing', 'kind' => 'trip'])
            ->assertCreated()->assertJsonPath('data.slug', 'rock-climbing')->json('data.id');
        Activity::factory()->create(['activity_category_id' => $id]);
        $this->patchJson($this->adminUrl("api/v1/admin/catalog/categories/{$id}"), ['kind' => 'local'])->assertConflict()->assertJsonPath('code', 'CATEGORY_KIND_LOCKED');
        $this->patchJson($this->adminUrl("api/v1/admin/catalog/categories/{$id}"), ['name' => 'Climbing'])->assertOk();
        $this->postJson($this->adminUrl("api/v1/admin/catalog/categories/{$id}/archive"))->assertOk()->assertJsonPath('data.is_active', false);
        $this->deleteJson($this->adminUrl("api/v1/admin/catalog/categories/{$id}"))->assertStatus(405);
        $this->assertNotContains($id, array_column($this->getJson($this->userUrl('api/v1/public/catalog/categories'))->json('data'), 'id'));

        $place = Location::query()->where('slug', 'thamel-chowk')->firstOrFail();
        Activity::factory()->published()->create(['meeting_location_id' => $place->id]);
        $this->patchJson($this->adminUrl("api/v1/admin/catalog/locations/{$place->id}"), ['latitude' => 27.8])->assertConflict()->assertJsonPath('code', 'LOCATION_IN_USE');
        $this->patchJson($this->adminUrl("api/v1/admin/catalog/locations/{$place->id}"), ['name' => 'Thamel Chowk (north)'])->assertOk();
    }

    public function test_matching_versions_are_created_inactive_validated_and_activated_atomically(): void
    {
        [$root, $s] = $this->staff('root@staff.example.test', Role::SUPER_ADMIN);
        $this->loginAdmin($root, $s);

        $this->postJson($this->adminUrl('api/v1/admin/matching-settings'), ['mode' => 'friend', 'weights' => ['interests' => 0.9], 'thresholds' => []])
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
        $id = $this->postJson($this->adminUrl('api/v1/admin/matching-settings'), ['mode' => 'friend', 'weights' => ['interests' => 0.6, 'location' => 0.4], 'thresholds' => []])
            ->assertCreated()->assertJsonPath('data.version', 2)->assertJsonPath('data.is_active', false)->json('data.id');
        $this->postJson($this->adminUrl("api/v1/admin/matching-settings/{$id}/activate"))->assertOk()->assertJsonPath('data.is_active', true);

        $active = collect($this->getJson($this->adminUrl('api/v1/admin/matching-settings?mode=friend'))->json('data'))->where('is_active', true);
        $this->assertSame([2], $active->pluck('version')->values()->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'matching.version.activated', 'actor_admin_user_id' => $root->id]);
    }

    public function test_audit_log_is_filterable_and_redacted_and_user_admin_views_hide_credentials(): void
    {
        [$root, $s] = $this->staff('root@staff.example.test', Role::SUPER_ADMIN);
        $user = User::factory()->create();
        $this->loginAdmin($root, $s);

        $logs = $this->getJson($this->adminUrl('api/v1/admin/audit-logs?actor_type=admin&action=admin.login'))->assertOk()->json('data');
        $this->assertNotEmpty($logs);
        $this->assertSame(['type' => 'admin', 'id' => $root->id], $logs[0]['actor']);

        $view = $this->getJson($this->adminUrl("api/v1/admin/users/{$user->id}"))->assertOk()->getContent();
        // Password *metadata* (password_changed_at, password_must_change) is allowed; the secret itself never is.
        foreach (['"password"', '$2y$', '$argon2', 'mfa_secret_code', 'remember_token', 'auth_version', 'recovery'] as $secret) {
            $this->assertStringNotContainsString($secret, $view);
        }
        $this->assertSame(['password_changed_at', 'password_must_change'], array_values(array_filter(
            array_keys(json_decode($view, true)['data']), fn (string $k) => str_contains($k, 'password'))));
        $this->getJson($this->adminUrl('api/v1/admin/analytics'))->assertOk()->assertJsonStructure(['data' => ['ride_occupancy', 'reports_by_status', 'new_users_per_week']]);
    }

    public function test_admin_profile_edits_safe_fields_only(): void
    {
        [$admin, $s] = $this->staff('me@staff.example.test', Role::MODERATOR);
        $this->loginAdmin($admin, $s);

        $this->patchJson($this->adminUrl('api/v1/admin/profile'), ['first_name' => 'Gita', 'is_active' => false, 'email' => 'x@y.z'])
            ->assertOk()->assertJsonPath('data.first_name', 'Gita')->assertJsonPath('data.email', 'me@staff.example.test')->assertJsonPath('data.is_active', true);
    }

    public function test_analytics_aggregates_activities_by_kind_and_status(): void
    {
        [$root, $s] = $this->staff('analytics@staff.example.test', Role::SUPER_ADMIN);
        Activity::factory()->ofKind(CategoryKind::Local)->published()->create();
        Activity::factory()->ofKind(CategoryKind::Local)->create();
        Activity::factory()->ofKind(CategoryKind::Ride)->cancelled()->create();
        Activity::factory()->ofKind(CategoryKind::Local)->published()->create()->delete();
        $this->loginAdmin($root, $s);

        $this->getJson($this->adminUrl('api/v1/admin/analytics'))
            ->assertOk()
            ->assertJsonPath('data.activities_by_kind_and_status.local.published', 1)
            ->assertJsonPath('data.activities_by_kind_and_status.local.draft', 1)
            ->assertJsonPath('data.activities_by_kind_and_status.ride.cancelled', 1);
    }
}

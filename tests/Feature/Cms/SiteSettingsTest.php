<?php

declare(strict_types=1);

namespace Tests\Feature\Cms;

use App\Models\Audit\AuditLog;
use App\Models\Rbac\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

final class SiteSettingsTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    public function test_public_settings_have_safe_defaults_and_are_shared_with_pages(): void
    {
        $this->getJson($this->userUrl('api/v1/public/site-settings'))->assertOk()
            ->assertJsonPath('data.site_name', 'SathiConnect')
            ->assertJsonPath('data.registration_open', true)
            ->assertJsonPath('data.map.tile_url', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png')
            ->assertJsonPath('data.map.center', [27.7, 85.32])
            ->assertJsonMissingPath('data.updated_by_admin_user_id');

        $this->get($this->userUrl('/'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('site.site_name', 'SathiConnect')->where('site.map.zoom', 12));
    }

    public function test_only_settings_managers_can_update_and_changes_are_audited_and_visible(): void
    {
        [$manager, $managerSecret] = $this->staff('manager@example.test', Role::ADMIN_MANAGER);
        $this->loginAdmin($manager, $managerSecret);
        $this->getJson($this->adminUrl('api/v1/admin/site-settings'))->assertForbidden();

        [$admin, $secret] = $this->staff('root@example.test', Role::SUPER_ADMIN);
        $this->loginAdmin($admin, $secret);
        $this->putJson($this->adminUrl('api/v1/admin/site-settings'), [
            'site_name' => 'Sathi Demo',
            'announcement' => 'Pilot week!',
            'facebook_url' => 'https://facebook.com/sathi',
            'map_default_lat' => 27.68,
            'map_attribution' => '<script>x</script>&copy; OpenStreetMap',
        ])->assertOk()->assertJsonPath('data.site_name', 'Sathi Demo')
            ->assertJsonPath('data.map_attribution', 'x&copy; OpenStreetMap');

        $this->assertTrue(AuditLog::query()->where('action', 'site_settings.updated')->where('actor_admin_user_id', $admin->id)->exists());
        $this->getJson($this->userUrl('api/v1/public/site-settings'))
            ->assertJsonPath('data.site_name', 'Sathi Demo')->assertJsonPath('data.announcement', 'Pilot week!')
            ->assertJsonPath('data.social.facebook', 'https://facebook.com/sathi')->assertJsonPath('data.map.center.0', 27.68);
    }

    public function test_validation_blocks_unsafe_urls_and_unlisted_tile_hosts(): void
    {
        [$admin, $secret] = $this->staff('root@example.test', Role::SUPER_ADMIN);
        $this->loginAdmin($admin, $secret);

        $this->putJson($this->adminUrl('api/v1/admin/site-settings'), [
            'facebook_url' => 'javascript:alert(1)',
            'map_tile_url' => 'https://evil.example/{z}/{x}/{y}.png',
            'map_default_zoom' => 40,
        ])->assertUnprocessable()->assertJsonValidationErrors(['facebook_url', 'map_tile_url', 'map_default_zoom']);

        $this->putJson($this->adminUrl('api/v1/admin/site-settings'), ['map_tile_url' => 'http://tile.openstreetmap.org/{z}/{x}/{y}.png'])
            ->assertUnprocessable()->assertJsonValidationErrors(['map_tile_url']);
    }

    public function test_closing_registration_blocks_sign_up(): void
    {
        [$admin, $secret] = $this->staff('root@example.test', Role::SUPER_ADMIN);
        $this->loginAdmin($admin, $secret);
        $this->putJson($this->adminUrl('api/v1/admin/site-settings'), ['registration_open' => false])->assertOk();
        $this->postJson($this->adminUrl('api/v1/admin/auth/logout'));

        $this->postJson($this->userUrl('api/v1/user/auth/register'), [
            'first_name' => 'Asha', 'last_name' => 'Rai', 'username' => 'asha_r', 'email' => 'asha@example.test', 'mobile' => '9841111111',
            'password' => 'a long passphrase here', 'password_confirmation' => 'a long passphrase here', 'adult_confirmation' => true,
        ])->assertForbidden()->assertJsonPath('code', 'REGISTRATION_CLOSED');
    }

    public function test_logo_upload_is_reencoded_to_png_and_svg_is_refused(): void
    {
        Storage::fake('public');
        [$admin, $secret] = $this->staff('root@example.test', Role::SUPER_ADMIN);
        $this->loginAdmin($admin, $secret);

        $path = $this->post($this->adminUrl('api/v1/admin/site-settings/images/logo'), ['image' => UploadedFile::fake()->image('logo.jpg', 1600, 400)], ['Accept' => 'application/json'])
            ->assertOk()->json('data.logo_url');
        $this->assertStringEndsWith('.png', (string) $path);
        $stored = Storage::disk('public')->files('site');
        $this->assertCount(1, $stored);
        [$w] = getimagesizefromstring(Storage::disk('public')->get($stored[0]));
        $this->assertSame(800, $w, 'downscaled');

        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->post($this->adminUrl('api/v1/admin/site-settings/images/favicon'), ['image' => $svg], ['Accept' => 'application/json'])->assertUnprocessable();

        $this->deleteJson($this->adminUrl('api/v1/admin/site-settings/images/logo'))->assertOk()->assertJsonPath('data.logo_url', null);
    }

    public function test_geolocation_is_allowed_only_on_user_portal_pages(): void
    {
        $this->get($this->userUrl('/'))->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(self), payment=()');
        $this->getJson($this->userUrl('api/v1/public/site-settings'))->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $this->get($this->adminUrl('/dashboard'))->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
    }
}

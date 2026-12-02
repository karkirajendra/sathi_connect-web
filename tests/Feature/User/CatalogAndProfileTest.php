<?php

declare(strict_types=1);

namespace Tests\Feature\User;

use App\Models\Catalog\Interest;
use App\Models\Catalog\Location;
use App\Models\User\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

final class CatalogAndProfileTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed(CatalogSeeder::class);
    }

    public function test_public_catalogs_list_only_active_rows_without_auth(): void
    {
        Interest::query()->where('slug', 'cricket')->update(['is_active' => false]);

        $this->getJson($this->userUrl('api/v1/public/catalog/categories'))->assertOk()->assertJsonCount(7, 'data')
            ->assertJsonStructure(['data' => [['id', 'name', 'slug', 'kind']]]);
        $interests = $this->getJson($this->userUrl('api/v1/public/catalog/interests'))->assertOk()->assertJsonCount(14, 'data');
        $this->assertNotContains('cricket', array_column($interests->json('data'), 'slug'));

        $this->getJson($this->userUrl('api/v1/public/catalog/locations?q=chowk&district=Kathmandu&per_page=5'))->assertOk()
            ->assertJsonPath('meta.per_page', 5)->assertJsonStructure(['data', 'links', 'meta' => ['current_page', 'total']]);
        $this->getJson($this->userUrl('api/v1/public/catalog/locations?per_page=500'))->assertUnprocessable();
    }

    public function test_platform_returns_only_coarse_aggregates(): void
    {
        User::factory()->count(3)->create();

        $json = $this->getJson($this->userUrl('api/v1/public/platform'))->assertOk()
            ->assertJsonPath('data.counts.members', 3)->assertJsonPath('data.counts.meeting_points', 25)->json('data');
        $this->assertSame(['name', 'region', 'counts', 'notice'], array_keys($json));
    }

    public function test_public_api_is_not_served_on_the_admin_host(): void
    {
        $this->getJson($this->adminUrl('api/v1/public/platform'))->assertNotFound();
    }

    public function test_profile_requires_a_verified_session(): void
    {
        $this->getJson($this->userUrl('api/v1/user/profile'))->assertUnauthorized();

        $this->signedInUser(['email_verified_at' => null]);
        $this->getJson($this->userUrl('api/v1/user/profile'))->assertForbidden()->assertJsonPath('code', 'EMAIL_NOT_VERIFIED');
    }

    public function test_profile_update_is_partial_and_ignores_protected_fields(): void
    {
        $user = $this->signedInUser(['first_name' => 'Ram']);
        $location = Location::query()->firstOrFail();

        $this->patchJson($this->userUrl('api/v1/user/profile'), [
            'bio' => 'Weekend hiker', 'location_id' => $location->id, 'preferred_radius_km' => 5,
            'experience_level' => 'intermediate', 'timezone' => 'Asia/Kathmandu',
            // must be ignored:
            'email' => 'evil@example.test', 'is_active' => false, 'is_mfa_enabled' => true, 'discovery_enabled' => true, 'id' => 999,
        ])->assertOk()
            ->assertJsonPath('data.first_name', 'Ram')
            ->assertJsonPath('data.bio', 'Weekend hiker')
            ->assertJsonPath('data.location.id', $location->id)
            ->assertJsonPath('data.privacy.discovery_enabled', false)
            ->assertJsonMissingPath('data.password');

        $fresh = $user->fresh();
        $this->assertSame('member@example.test', $fresh->email);
        $this->assertTrue($fresh->is_active);
        $this->assertFalse($fresh->is_mfa_enabled);

        $this->patchJson($this->userUrl('api/v1/user/profile'), ['location_id' => 99999, 'preferred_radius_km' => 51, 'timezone' => 'Mars/Base'])
            ->assertJsonValidationErrors(['location_id', 'preferred_radius_km', 'timezone']);
    }

    public function test_username_uniqueness_and_interest_category_sync_use_active_catalog_only(): void
    {
        User::factory()->create(['username' => 'taken']);
        $this->signedInUser();
        $inactive = Interest::query()->where('slug', 'yoga')->firstOrFail();
        $inactive->forceFill(['is_active' => false])->save();
        $ids = Interest::query()->active()->limit(3)->pluck('id')->all();

        $this->patchJson($this->userUrl('api/v1/user/profile'), ['username' => 'TAKEN'])->assertJsonValidationErrors('username');
        $this->putJson($this->userUrl('api/v1/user/profile/interests'), ['interest_ids' => [...$ids, $inactive->id]])->assertJsonValidationErrors('interest_ids.3');
        $this->putJson($this->userUrl('api/v1/user/profile/interests'), ['interest_ids' => $ids])->assertOk()->assertJsonCount(3, 'data.interests');
        $this->putJson($this->userUrl('api/v1/user/profile/interests'), ['interest_ids' => []])->assertOk()->assertJsonCount(0, 'data.interests');
        $this->putJson($this->userUrl('api/v1/user/profile/categories'), ['category_ids' => [1, 1]])->assertJsonValidationErrors('category_ids.0');
    }

    public function test_adult_confirmation_gates_participation_but_not_profile_completion(): void
    {
        $user = $this->signedInUser();
        $user->profile->forceFill(['adult_confirmed_at' => null])->save();

        $this->getJson($this->userUrl('api/v1/user/profile'))->assertOk()->assertJsonPath('data.adult_confirmed', false);
        $this->getJson($this->userUrl('api/v1/user/people'))->assertForbidden()->assertJsonPath('code', 'ADULT_CONFIRMATION_REQUIRED');

        $this->patchJson($this->userUrl('api/v1/user/profile'), ['adult_confirmation' => true])->assertOk()->assertJsonPath('data.adult_confirmed', true);
        $this->getJson($this->userUrl('api/v1/user/people'))->assertOk();
    }

    public function test_avatar_is_reencoded_with_a_random_name_and_old_file_removed(): void
    {
        Storage::fake('public');
        $this->signedInUser();

        $first = $this->post($this->userUrl('api/v1/user/profile/avatar'), ['avatar' => UploadedFile::fake()->image('me.jpg', 300, 200)], ['Accept' => 'application/json'])
            ->assertOk()->json('data.avatar_url');
        $path = 'avatars/'.basename((string) parse_url($first, PHP_URL_PATH));
        $this->assertMatchesRegularExpression('#^avatars/[A-Za-z0-9]{40}\.webp$#', $path);
        Storage::disk('public')->assertExists($path);
        $this->assertSame([512, 512], array_slice(getimagesizefromstring(Storage::disk('public')->get($path)), 0, 2));

        $this->post($this->userUrl('api/v1/user/profile/avatar'), ['avatar' => UploadedFile::fake()->image('new.png', 200, 200)], ['Accept' => 'application/json'])->assertOk();
        Storage::disk('public')->assertMissing($path);

        $svg = UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->post($this->userUrl('api/v1/user/profile/avatar'), ['avatar' => $svg], ['Accept' => 'application/json'])->assertJsonValidationErrors('avatar');
        $this->post($this->userUrl('api/v1/user/profile/avatar'), ['avatar' => UploadedFile::fake()->image('big.jpg')->size(3000)], ['Accept' => 'application/json'])->assertJsonValidationErrors('avatar');

        $this->deleteJson($this->userUrl('api/v1/user/profile/avatar'))->assertOk()->assertJsonPath('data.avatar_url', null);
    }

    public function test_availability_is_private_utc_non_overlapping_and_replaced_atomically(): void
    {
        $user = $this->signedInUser();
        $day = now('Asia/Kathmandu')->addDays(2)->startOfDay();

        $this->putJson($this->userUrl('api/v1/user/profile/availability'), ['intervals' => [
            ['starts_at' => $day->copy()->setTime(6, 0)->toIso8601String(), 'ends_at' => $day->copy()->setTime(8, 0)->toIso8601String()],
            ['starts_at' => $day->copy()->setTime(17, 0)->toIso8601String(), 'ends_at' => $day->copy()->setTime(19, 0)->toIso8601String()],
        ]])->assertOk()->assertJsonCount(2, 'data')
            // 06:00 +05:45 is 00:15 UTC (security checklist S12).
            ->assertJsonPath('data.0.starts_at', $day->copy()->setTime(6, 0)->utc()->toIso8601ZuluString());
        $this->assertSame($day->copy()->setTime(6, 0)->utc()->toDateTimeString(), $user->availabilities()->orderBy('starts_at')->first()->getRawOriginal('starts_at'));

        $this->putJson($this->userUrl('api/v1/user/profile/availability'), ['intervals' => [
            ['starts_at' => $day->copy()->setTime(6, 0)->toIso8601String(), 'ends_at' => $day->copy()->setTime(9, 0)->toIso8601String()],
            ['starts_at' => $day->copy()->setTime(8, 0)->toIso8601String(), 'ends_at' => $day->copy()->setTime(10, 0)->toIso8601String()],
        ]])->assertUnprocessable()->assertJsonPath('code', 'AVAILABILITY_OVERLAP');
        $this->assertSame(2, $user->availabilities()->count(), 'rejected replace changed nothing');

        $this->putJson($this->userUrl('api/v1/user/profile/availability'), ['intervals' => [
            ['starts_at' => now()->subHour()->toIso8601String(), 'ends_at' => now()->addHour()->toIso8601String()],
        ]])->assertJsonValidationErrors('intervals.0.starts_at');
        $this->putJson($this->userUrl('api/v1/user/profile/availability'), ['intervals' => array_fill(0, 31, [])])->assertJsonValidationErrors('intervals');

        $this->putJson($this->userUrl('api/v1/user/profile/availability'), ['intervals' => []])->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_account_closure_requires_password_and_revokes_everything(): void
    {
        $user = $this->signedInUser();

        $this->postJson($this->userUrl('api/v1/user/profile/close-account'), ['password' => 'password'])->assertJsonValidationErrors('confirmation');
        $this->postJson($this->userUrl('api/v1/user/profile/close-account'), ['password' => 'nope', 'confirmation' => 'CLOSE'])->assertUnprocessable();
        $this->postJson($this->userUrl('api/v1/user/profile/close-account'), ['password' => 'password', 'confirmation' => 'CLOSE'])->assertNoContent();

        $closed = User::withTrashed()->findOrFail($user->id);
        $this->assertTrue($closed->trashed());
        $this->assertFalse($closed->is_active);
        $this->assertFalse($closed->profile->discovery_enabled);
        $this->getJson($this->userUrl('api/v1/user/profile'))->assertUnauthorized();
        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'member@example.test', 'password' => 'password'])->assertJsonPath('code', 'AUTH_FAILED');
    }
}

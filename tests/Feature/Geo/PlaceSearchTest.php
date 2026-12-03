<?php

declare(strict_types=1);

namespace Tests\Feature\Geo;

use App\Models\Cms\SiteSetting;
use App\Services\Cms\SiteSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

final class PlaceSearchTest extends TestCase
{
    use InteractsWithPortals;
    use RefreshDatabase;

    private const string GEOCODER = 'https://geocoder.test/search';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['sathi.maps.geocoder.url' => self::GEOCODER, 'sathi.maps.geocoder.per_second' => 100]);
    }

    private function fakeGeocoder(): void
    {
        Http::fake([self::GEOCODER.'*' => Http::response([
            ['name' => 'Patan Durbar Square', 'display_name' => 'Patan Durbar Square, Mangal Bazar, Lalitpur, Bagmati, Nepal', 'lat' => '27.6727', 'lon' => '85.3253', 'type' => 'attraction'],
            ['name' => '<b>bad</b>', 'display_name' => 'No coordinates', 'type' => 'x'],
            ['display_name' => 'Out of range, Somewhere', 'lat' => '123', 'lon' => '85'],
            ['name' => 'Patan Durbar Square', 'display_name' => 'Patan Durbar Square, Mangal Bazar, Lalitpur, Bagmati, Nepal', 'lat' => '27.6728', 'lon' => '85.3254'],
        ])]);
    }

    public function test_member_search_returns_clean_places_and_is_cached(): void
    {
        $this->fakeGeocoder();
        $this->signedInUser();

        $this->getJson($this->userUrl('api/v1/user/geo/places?q=Patan%20Durbar'))
            ->assertOk()
            ->assertJsonPath('meta.available', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Patan Durbar Square')
            ->assertJsonPath('data.0.detail', 'Mangal Bazar, Lalitpur, Bagmati')
            ->assertJsonPath('data.0.lat', 27.6727)
            ->assertJsonPath('data.0.lng', 85.3253);

        // Same text, different spacing/case: served from cache.
        $this->getJson($this->userUrl('api/v1/user/geo/places?q=%20patan%20%20DURBAR'))->assertOk()->assertJsonCount(1, 'data');

        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $r) => $r['q'] === 'patan durbar'
            && $r['countrycodes'] === 'np'
            && $r['viewbox'] === '84.82,28.2,85.82,27.2' // biased to the default map centre (27.7, 85.32)
            && str_starts_with($r->header('User-Agent')[0] ?? '', 'SathiConnect/'));
    }

    public function test_geocoder_failure_degrades_to_unavailable(): void
    {
        Http::fake([self::GEOCODER.'*' => Http::response('busy', 503)]);
        $this->signedInUser();

        $this->getJson($this->userUrl('api/v1/user/geo/places?q=Bhaktapur'))
            ->assertOk()->assertJsonPath('meta.available', false)->assertJsonCount(0, 'data');
    }

    public function test_global_rate_limit_protects_the_geocoder(): void
    {
        $this->fakeGeocoder();
        config(['sathi.maps.geocoder.per_second' => 1]);
        $this->signedInUser();

        $this->getJson($this->userUrl('api/v1/user/geo/places?q=first'))->assertOk()->assertJsonPath('meta.available', true);
        $this->getJson($this->userUrl('api/v1/user/geo/places?q=second'))->assertOk()->assertJsonPath('meta.available', false);
        Http::assertSentCount(1);
    }

    public function test_switch_off_blocks_members_but_not_staff_and_guests_are_rejected(): void
    {
        $this->fakeGeocoder();
        $this->getJson($this->userUrl('api/v1/user/geo/places?q=Patan'))->assertUnauthorized();

        $setting = app(SiteSettingService::class)->current();
        $setting->forceFill(['place_search_enabled' => false])->save();
        Cache::flush();
        $this->assertInstanceOf(SiteSetting::class, $setting);

        $this->signedInUser();
        $this->getJson($this->userUrl('api/v1/user/geo/places?q=Patan'))->assertForbidden()->assertJsonPath('code', 'PLACE_SEARCH_DISABLED');
        $this->getJson($this->userUrl('api/v1/user/geo/places?q=P'))->assertForbidden();

        $this->postJson($this->userUrl('api/v1/user/auth/logout'));
        $this->signedInAdmin();
        $this->getJson($this->adminUrl('api/v1/admin/geo/places?q=Patan'))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($this->adminUrl('api/v1/admin/geo/places?q=P'))->assertUnprocessable();
    }
}

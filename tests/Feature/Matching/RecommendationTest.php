<?php

declare(strict_types=1);

namespace Tests\Feature\Matching;

use App\Enums\Catalog\CategoryKind;
use App\Enums\Matching\MatchingMode;
use App\Exceptions\ApiException;
use App\Models\Activity\Activity;
use App\Models\Activity\ActivityMember;
use App\Models\Catalog\ActivityCategory;
use App\Models\Catalog\Interest;
use App\Models\Catalog\Location;
use App\Models\Matching\MatchingSetting;
use App\Models\Ride\Ride;
use App\Models\Social\Block;
use App\Models\Social\Connection;
use App\Models\User\Availability;
use App\Models\User\User;
use App\Services\Matching\MatchingConfigService;
use Carbon\CarbonImmutable;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\MatchingSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

final class RecommendationTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed([CatalogSeeder::class, MatchingSettingSeeder::class]);
        $this->viewer = $this->person('viewer@example.test', ['hiking', 'cycling', 'photography'], 'ratna-park');
        $this->viewer->profile->forceFill(['preferred_radius_km' => 5])->save();
    }

    /** @param list<string> $interests slugs */
    private function person(string $email, array $interests, ?string $area = null, bool $discoverable = true, array $attrs = []): User
    {
        $user = User::factory()->create(['email' => $email] + $attrs);
        $user->profile->forceFill([
            'discovery_enabled' => $discoverable, 'show_area' => $area !== null,
            'location_id' => $area ? Location::query()->where('slug', $area)->value('id') : null,
            'experience_level' => null, 'budget_max_minor' => null,
        ])->save();
        $user->interests()->sync(Interest::query()->whereIn('slug', $interests)->pluck('id'));

        return $user;
    }

    private function activity(string $category, string $meeting, int $days, array $tags = [], array $attrs = []): Activity
    {
        $host = $attrs['host'] ?? User::factory()->create();
        unset($attrs['host']);
        $start = CarbonImmutable::now()->addDays($days)->startOfHour();
        $activity = Activity::factory()->published()->create($attrs + [
            'host_user_id' => $host->id,
            'activity_category_id' => ActivityCategory::query()->where('slug', $category)->value('id'),
            'meeting_location_id' => Location::query()->where('slug', $meeting)->value('id'),
            'starts_at' => $start, 'ends_at' => $start->addHours(2), 'capacity' => 5,
        ]);
        $activity->interests()->sync(Interest::query()->whereIn('slug', $tags)->pluck('id'));

        return $activity;
    }

    // ================================================================ people

    public function test_people_are_ranked_by_preference_with_strict_exclusions_and_safe_explanations(): void
    {
        $best = $this->person('best@example.test', ['hiking', 'cycling', 'photography'], 'thamel-chowk');
        $some = $this->person('some@example.test', ['hiking', 'football', 'music']);
        $none = $this->person('none@example.test', ['cricket']);
        $blocked = $this->person('blocked@example.test', ['hiking', 'cycling', 'photography']);
        $optOut = $this->person('optout@example.test', ['hiking', 'cycling', 'photography'], discoverable: false);
        $connected = $this->person('friend@example.test', ['hiking', 'cycling', 'photography']);
        $inactive = $this->person('off@example.test', ['hiking'], attrs: ['is_active' => false]);
        Block::query()->forceCreate(['blocker_user_id' => $blocked->id, 'blocked_user_id' => $this->viewer->id]);
        [$low, $high] = Connection::canonicalPair($this->viewer->id, $connected->id);
        Connection::query()->forceCreate(['user_low_id' => $low, 'user_high_id' => $high, 'requested_by_user_id' => $low, 'status' => 'pending']);

        $this->loginAs($this->viewer);
        $response = $this->getJson($this->userUrl('api/v1/user/recommendations/people'))->assertOk()
            ->assertJsonPath('meta.configuration_version', 1)
            ->assertJsonPath('meta.truncated', false)
            ->assertJsonPath('meta.candidate_limit', 500);

        $this->assertSame([$best->id, $some->id, $none->id], array_column($response->json('data'), 'id'));
        $top = $response->json('data.0');
        $this->assertEquals(1.0, $top['match']['components']['interests']);
        $this->assertSame('preference match', $top['match']['label']);
        $this->assertContains('Shared interests: Cycling, Hiking and Photography', $top['match']['reasons']);
        $this->assertTrue(collect($top['match']['reasons'])->contains(fn ($r) => str_contains($r, 'km from your area')));
        foreach ([$blocked, $optOut, $connected, $inactive] as $excluded) {
            $this->assertNotContains($excluded->id, array_column($response->json('data'), 'id'));
        }
        $this->assertStringNotContainsString('@example.test', $response->getContent(), 'no emails in recommendations');
    }

    public function test_unknown_inputs_are_neutral_and_flagged_and_ties_break_by_id(): void
    {
        $first = $this->person('a@example.test', []);
        $second = $this->person('b@example.test', []);
        $this->viewer->interests()->sync([]);

        $this->loginAs($this->viewer);
        $data = $this->getJson($this->userUrl('api/v1/user/recommendations/people'))->json('data');

        $this->assertSame([$first->id, $second->id], array_column($data, 'id'), 'identical candidates ordered by id');
        $this->assertSame($data[0]['match']['score'], $data[1]['match']['score']);
        $this->assertNull($data[0]['match']['components']['interests']);
        $this->assertEquals(0.0, $data[0]['match']['known_coverage']);
        $this->assertTrue($data[0]['match']['limited_data']);
        $this->assertEquals(50.0, $data[0]['match']['score'], 'all-neutral = 50');
        $this->assertTrue(collect($data[0]['match']['reasons'])->contains(fn ($r) => str_starts_with($r, 'Not provided:')));
    }

    public function test_availability_overlap_feeds_the_time_feature_without_revealing_times(): void
    {
        $overlap = $this->person('overlap@example.test', ['hiking']);
        $disjoint = $this->person('disjoint@example.test', ['hiking']);
        $day = CarbonImmutable::now()->addDays(2)->startOfDay();
        foreach ([[$this->viewer, 6, 9], [$overlap, 7, 10], [$disjoint, 17, 19]] as [$u, $from, $to]) {
            Availability::query()->forceCreate(['user_id' => $u->id, 'starts_at' => $day->setTime($from, 0), 'ends_at' => $day->setTime($to, 0)]);
        }

        $this->loginAs($this->viewer);
        $data = collect($this->getJson($this->userUrl('api/v1/user/recommendations/people'))->json('data'))->keyBy('id');

        $this->assertEqualsWithDelta(0.5, $data[$overlap->id]['match']['components']['time'], 0.001); // 2h ∩ / 4h ∪
        $this->assertEquals(0.0, $data[$disjoint->id]['match']['components']['time']);
        $this->assertGreaterThan($data[$disjoint->id]['match']['score'], $data[$overlap->id]['match']['score']);
        $this->assertStringNotContainsString($day->setTime(7, 0)->toIso8601ZuluString(), json_encode($data->all()));
    }

    public function test_activating_a_new_configuration_version_changes_weights_and_reported_version(): void
    {
        $interestTwin = $this->person('twin@example.test', ['hiking', 'cycling', 'photography']);
        $categoryTwin = $this->person('cat@example.test', ['cricket']);
        $hike = ActivityCategory::query()->where('slug', 'hiking')->value('id');
        $this->viewer->preferredCategories()->sync([$hike]);
        $categoryTwin->preferredCategories()->sync([$hike]);

        $this->loginAs($this->viewer);
        $this->assertSame($interestTwin->id, $this->getJson($this->userUrl('api/v1/user/recommendations/people'))->json('data.0.id'));

        $configs = app(MatchingConfigService::class);
        $v2 = $configs->createVersion(MatchingMode::Friend, ['category_preference' => 1.0], ['candidate_limit' => 500, 'neutral_feature_value' => 0.5], null);
        $this->assertFalse($v2->fresh()->is_active, 'new versions start inactive');
        $configs->activate($v2, null);

        $response = $this->getJson($this->userUrl('api/v1/user/recommendations/people'))->assertJsonPath('meta.configuration_version', 2);
        $this->assertSame($categoryTwin->id, $response->json('data.0.id'));
        $this->assertSame(1, MatchingSetting::query()->where('mode', 'friend')->where('is_active', true)->count());
    }

    public function test_missing_configuration_is_reported_not_guessed(): void
    {
        MatchingSetting::query()->where('mode', 'friend')->update(['is_active' => false]);
        $this->loginAs($this->viewer);

        $this->getJson($this->userUrl('api/v1/user/recommendations/people'))->assertStatus(503)->assertJsonPath('code', 'MATCHING_NOT_CONFIGURED');
    }

    public function test_invalid_weights_cannot_be_versioned(): void
    {
        $this->expectException(ApiException::class);
        app(MatchingConfigService::class)->createVersion(MatchingMode::Friend, ['interests' => 0.7], [], null);
    }

    // ============================================================ activities

    public function test_activity_recommendations_apply_hard_filters_before_ranking(): void
    {
        $this->viewer->profile->forceFill(['budget_max_minor' => 100_000])->save();
        $match = $this->activity('hiking', 'thamel-chowk', 3, ['hiking', 'photography']);
        $weak = $this->activity('hiking', 'koteshwor-chowk', 2, ['cricket']);
        $expensive = $this->activity('hiking', 'thamel-chowk', 3, ['hiking'], ['estimated_cost_minor' => 500_000]);
        $advanced = $this->activity('hiking', 'thamel-chowk', 3, ['hiking'], ['experience_required' => 'advanced']);
        $farWalk = $this->activity('morning-walk', 'bhaktapur-durbar-square', 2, ['hiking']);   // local, > 5 km radius
        $nearWalk = $this->activity('morning-walk', 'thamel-chowk', 2, ['hiking']);
        $full = $this->activity('hiking', 'thamel-chowk', 3, ['hiking'], ['capacity' => 2]);
        ActivityMember::query()->forceCreate(['activity_id' => $full->id, 'user_id' => User::factory()->create()->id, 'role' => 'participant', 'status' => 'active', 'joined_at' => now()]);
        $blockedHost = User::factory()->create();
        $blockedHostActivity = $this->activity('hiking', 'thamel-chowk', 3, ['hiking'], ['host' => $blockedHost]);
        Block::query()->forceCreate(['blocker_user_id' => $this->viewer->id, 'blocked_user_id' => $blockedHost->id]);
        $own = $this->activity('hiking', 'thamel-chowk', 3, ['hiking'], ['host' => $this->viewer]);

        $this->loginAs($this->viewer);
        $response = $this->getJson($this->userUrl('api/v1/user/recommendations/activities'))->assertOk()
            ->assertJsonPath('meta.configuration_versions.trip', 1);
        $ids = array_column($response->json('data'), 'id');

        $this->assertEqualsCanonicalizing([$match->id, $weak->id, $nearWalk->id], $ids);
        foreach ([$expensive, $advanced, $farWalk, $full, $blockedHostActivity, $own] as $excluded) {
            $this->assertNotContains($excluded->id, $ids);
        }
        $scores = collect($response->json('data'))->keyBy('id');
        $this->assertGreaterThan($scores[$weak->id]['match']['score'], $scores[$match->id]['match']['score']);
        $this->assertContains('Matches your interests: Hiking and Photography', $scores[$match->id]['match']['reasons']);
        $this->assertSame('local', $scores[$nearWalk->id]['category']['kind']);
    }

    public function test_weighted_ranking_differs_from_chronological_baseline(): void
    {
        // Baseline (blueprint §28): category + location filter, chronological.
        $early = $this->activity('hiking', 'thamel-chowk', 1, ['cricket']);
        $late = $this->activity('hiking', 'thamel-chowk', 6, ['hiking', 'cycling', 'photography']);

        $baseline = Activity::query()->where('status', 'published')->where('meeting_location_id', $early->meeting_location_id)
            ->where('activity_category_id', $early->activity_category_id)->orderBy('starts_at')->pluck('id')->all();
        $this->assertSame([$early->id, $late->id], $baseline);

        $this->loginAs($this->viewer);
        $ranked = array_column($this->getJson($this->userUrl('api/v1/user/recommendations/activities?kind=trip'))->json('data'), 'id');
        $this->assertSame([$late->id, $early->id], $ranked, 'interest-matching trip outranks the merely earlier one');

        // category filter arrives as a query-string value (regression: was a 500)
        $this->getJson($this->userUrl("api/v1/user/recommendations/activities?category_id={$early->activity_category_id}&page=1&per_page=12"))
            ->assertOk()->assertJsonPath('data.0.id', $late->id);
    }

    // ================================================================= rides

    public function test_ride_recommendations_keep_direction_filter_and_rank_by_pickup_timing(): void
    {
        $slugs = ['koteshwor-chowk', 'tinkune', 'new-baneshwor-chowk', 'ratna-park'];
        $locs = Location::query()->whereIn('slug', $slugs)->get()->sortBy(fn ($l) => array_search($l->slug, $slugs))->values();
        $base = CarbonImmutable::now()->addDays(2)->startOfDay()->setTime(3, 0);
        $make = function (array $locations, CarbonImmutable $start, int $seats = 2) {
            $ride = Ride::factory()->withRoute($locations, 10)->create([
                'passenger_seats' => $seats,
                'activity_id' => Activity::factory()->ofKind(CategoryKind::Ride)->published()->create([
                    'capacity' => $seats + 1, 'starts_at' => $start, 'ends_at' => $start->addMinutes(10 * (count($locations) - 1)),
                ])->id,
            ]);

            return $ride;
        };
        $centred = $make($locs->all(), $base->subMinutes(10));          // pickup at B = window midpoint
        $edge = $make($locs->all(), $base->subMinutes(55));             // pickup near window start
        $reverse = $make($locs->reverse()->values()->all(), $base);     // D→A: wrong direction for B→D

        $this->loginAs($this->viewer);
        $response = $this->getJson($this->userUrl('api/v1/user/recommendations/rides?'.http_build_query([
            'pickup_location_id' => $locs[1]->id, 'dropoff_location_id' => $locs[3]->id,
            'earliest_pickup' => $base->subHour()->toIso8601String(), 'latest_pickup' => $base->addHour()->toIso8601String(),
        ])))->assertOk()->assertJsonPath('meta.configuration_version', 1);

        $this->assertSame([$centred->id, $edge->id], array_column(array_column($response->json('data'), 'ride'), 'id'));
        $this->assertNotContains($reverse->id, array_column(array_column($response->json('data'), 'ride'), 'id'));
        $this->assertEquals(1.0, $response->json('data.0.match.components.time'));
        $this->assertSame('ordered_route_match', $response->json('data.0.route_match.reason'));
        $this->assertContains('Free planned carpool', $response->json('data.0.match.reasons'));
    }
}

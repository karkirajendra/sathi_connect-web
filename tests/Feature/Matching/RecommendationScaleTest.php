<?php

declare(strict_types=1);

namespace Tests\Feature\Matching;

use App\Models\Catalog\Interest;
use App\Models\Catalog\Location;
use App\Models\User\User;
use App\Services\Matching\RecommendationService;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\MatchingSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Blueprint §19/§28: bounded candidate pool (500) with a truncation flag, and
 * the stated local goal of p95 < 2 s at that size (a test goal, not a guarantee).
 */
final class RecommendationScaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_candidate_pool_is_capped_truncation_reported_and_latency_within_goal(): void
    {
        $this->seed([CatalogSeeder::class, MatchingSettingSeeder::class]);
        $interests = Interest::query()->pluck('id')->all();
        $locations = Location::query()->pluck('id')->all();

        $viewer = User::factory()->create();
        $viewer->interests()->sync(array_slice($interests, 0, 4));
        $viewer->profile->forceFill(['location_id' => $locations[0], 'discovery_enabled' => true])->save();

        User::factory()->count(505)->create()->each(function (User $u, int $i) use ($interests, $locations): void {
            $u->profile->forceFill(['discovery_enabled' => true, 'show_area' => true, 'location_id' => $locations[$i % count($locations)]])->save();
            $u->interests()->sync(array_slice($interests, $i % 10, 3));
        });

        $service = app(RecommendationService::class);
        $durations = [];
        foreach (range(1, 5) as $_) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $start = hrtime(true);
            $result = $service->people($viewer->fresh());
            $durations[] = (hrtime(true) - $start) / 1e6;
            $queryCount = count(DB::getQueryLog());
            DB::disableQueryLog();
        }

        $this->assertTrue($result['meta']['truncated']);
        $this->assertCount(500, $result['items']);
        $this->assertLessThan(20, $queryCount, 'query count must not grow with candidates (no N+1)');
        sort($durations);
        $this->assertLessThan(2000, end($durations), sprintf('slowest of 5 runs: %.1f ms', end($durations)));
        fwrite(STDERR, sprintf("[scale] 500 candidates: min %.1f ms, max %.1f ms, %d queries\n", $durations[0], end($durations), $queryCount));
    }
}

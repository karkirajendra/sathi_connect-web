<?php

declare(strict_types=1);

namespace Tests\Feature\Performance;

use App\Models\Activity\Activity;
use App\Models\Activity\ActivityMember;
use App\Models\Chat\ConversationMember;
use App\Models\Ride\Ride;
use App\Models\Ride\RideStop;
use App\Models\User\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\CmsSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\MatchingSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

/**
 * Query budgets for the screens members and staff open most often, measured
 * on the demo data set. A budget fails when an endpoint starts issuing a query
 * per row (N+1) or otherwise grows; it is a regression guard, not a benchmark.
 * Run with `PERF_REPORT=1` to print the measured counts and timings.
 */
final class QueryBudgetTest extends TestCase
{
    use InteractsWithPortals;
    use RefreshDatabase;

    private const int USER_BUDGET = 25;

    private const int ADMIN_BUDGET = 20;

    protected function setUp(): void
    {
        parent::setUp();
        putenv('DEMO_USER_PASSWORD=password');
        $this->seed([CatalogSeeder::class, MatchingSettingSeeder::class, CmsSeeder::class, DemoSeeder::class]);
        putenv('DEMO_USER_PASSWORD');
    }

    public function test_member_endpoints_stay_within_query_budget(): void
    {
        $member = ActivityMember::query()->whereNull('left_at')->firstOrFail();
        $user = User::query()->findOrFail($member->user_id);
        $activity = Activity::query()->findOrFail($member->activity_id);
        $ride = Ride::query()->firstOrFail();
        $conversationId = ConversationMember::query()->where('user_id', $user->id)->value('conversation_id');
        $stops = RideStop::query()->where('ride_id', $ride->id)->orderBy('position')->pluck('location_id');
        $rideQuery = "pickup_location_id={$stops->first()}&dropoff_location_id={$stops->last()}";
        $other = User::query()->whereKeyNot($user->id)->firstOrFail();

        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => $user->email, 'password' => 'password'])->assertOk();

        $this->measure('user', self::USER_BUDGET, [
            'api/v1/user/auth/me',
            'api/v1/user/dashboard',
            'api/v1/user/activities',
            'api/v1/user/activities?sort=newest',
            'api/v1/user/activities/mine',
            "api/v1/user/activities/{$activity->id}",
            "api/v1/user/activities/{$activity->id}/members",
            "api/v1/user/rides/{$ride->id}",
            'api/v1/user/rides/reservations/mine',
            'api/v1/user/people',
            "api/v1/user/people/{$other->id}",
            'api/v1/user/recommendations/people',
            'api/v1/user/recommendations/activities',
            "api/v1/user/recommendations/rides?{$rideQuery}",
            "api/v1/user/rides?{$rideQuery}",
            'api/v1/user/connections',
            'api/v1/user/join-requests',
            'api/v1/user/conversations',
            "api/v1/user/conversations/{$conversationId}/messages",
            'api/v1/user/notifications',
            'api/v1/user/profile',
            'api/v1/public/catalog/locations',
            'api/v1/public/cms/home',
        ]);
    }

    public function test_admin_endpoints_stay_within_query_budget(): void
    {
        $this->signedInAdmin();
        $user = User::query()->firstOrFail();
        $activity = Activity::query()->firstOrFail();

        $this->measure('admin', self::ADMIN_BUDGET, [
            'api/v1/admin/dashboard',
            'api/v1/admin/analytics',
            'api/v1/admin/users',
            "api/v1/admin/users/{$user->id}",
            'api/v1/admin/activities',
            "api/v1/admin/activities/{$activity->id}",
            'api/v1/admin/rides',
            'api/v1/admin/reports',
            'api/v1/admin/reviews',
            'api/v1/admin/audit-logs',
            'api/v1/admin/identity-verifications',
            'api/v1/admin/admins',
            'api/v1/admin/cms/posts',
            'api/v1/admin/notifications',
        ], admin: true);
    }

    /** @param list<string> $paths */
    private function measure(string $label, int $budget, array $paths, bool $admin = false): void
    {
        $report = [];
        $over = [];
        foreach ($paths as $path) {
            $url = $admin ? $this->adminUrl($path) : $this->userUrl($path);
            $this->getJson($url)->assertOk(); // warm caches the way a second visit would see them

            DB::flushQueryLog();
            DB::enableQueryLog();
            $start = hrtime(true);
            $this->getJson($url)->assertOk();
            $ms = (hrtime(true) - $start) / 1e6;
            $queries = DB::getQueryLog();
            DB::disableQueryLog();

            $report[] = sprintf('%-62s %3d q %7.1f ms', $path, count($queries), $ms);
            if (count($queries) > $budget) {
                $over[] = "{$path} ran ".count($queries)." queries:\n".implode("\n", array_slice(array_column($queries, 'query'), 0, 40));
            }
        }

        if (getenv('PERF_REPORT')) {
            fwrite(STDERR, "\n[{$label}]\n".implode("\n", $report)."\n");
        }
        $this->assertSame([], $over, implode("\n\n", $over));
    }
}

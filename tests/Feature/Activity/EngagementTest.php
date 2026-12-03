<?php

declare(strict_types=1);

namespace Tests\Feature\Activity;

use App\Models\Activity\Activity;
use App\Models\Catalog\ActivityCategory;
use App\Models\Catalog\Location;
use App\Models\Ride\RideAlert;
use App\Models\Social\Block;
use App\Models\User\User;
use App\Notifications\Activity\ActivityNotification;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

/** Route alerts, waitlists, reminders and "people you've met". */
final class EngagementTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    private User $host;

    /** @var array<string, int> */
    private array $loc = [];

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed(CatalogSeeder::class);
        $this->host = $this->member('host@example.test');
        foreach (['A' => 'koteshwor-chowk', 'B' => 'tinkune', 'C' => 'new-baneshwor-chowk', 'D' => 'ratna-park'] as $k => $slug) {
            $this->loc[$k] = (int) Location::query()->where('slug', $slug)->value('id');
        }
    }

    private function publishRide(): int
    {
        $this->loginAs($this->host);
        $id = $this->postJson($this->userUrl('api/v1/user/rides'), [
            'title' => 'Morning carpool to Ratna Park',
            'description' => 'Planned commute, public meeting points only.',
            'vehicle_type' => 'car',
            'passenger_seats' => 2,
            'contribution_minor' => 0,
            'stops' => [
                ['location_id' => $this->loc['A'], 'estimated_at' => $this->ktm(2, 8, 30)],
                ['location_id' => $this->loc['B'], 'estimated_at' => $this->ktm(2, 8, 40)],
                ['location_id' => $this->loc['C'], 'estimated_at' => $this->ktm(2, 8, 50)],
                ['location_id' => $this->loc['D'], 'estimated_at' => $this->ktm(2, 9, 5)],
            ],
        ])->assertCreated()->json('data.id');
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/publish"))->assertOk();

        return $id;
    }

    /** Plan with room for the host + $participants. */
    private function publishPlan(int $participants = 1): int
    {
        $this->loginAs($this->host);
        $id = $this->postJson($this->userUrl('api/v1/user/activities'), [
            'category_id' => ActivityCategory::query()->where('slug', 'hiking')->value('id'),
            'title' => 'Shivapuri sunrise hike',
            'description' => 'Fictional test hike from the public temple gate.',
            'meeting_location_id' => Location::query()->where('slug', 'budhanilkantha-temple')->value('id'),
            'starts_at' => $this->ktm(3, 6),
            'ends_at' => $this->ktm(3, 12),
            'capacity' => $participants + 1,
        ])->assertCreated()->json('data.id');
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/publish"))->assertOk();

        return $id;
    }

    private function join(User $user, int $activityId): void
    {
        $this->loginAs($user);
        $requestId = $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/requests"))->assertCreated()->json('data.id');
        $this->loginAs($this->host);
        $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/requests/{$requestId}/accept"))->assertOk();
    }

    private function saveAlert(User $user, string $from, string $to, float $radius = 1.5): void
    {
        $this->loginAs($user);
        $this->postJson($this->userUrl('api/v1/user/rides/alerts'), [
            'pickup_location_id' => $this->loc[$from], 'dropoff_location_id' => $this->loc[$to], 'radius_km' => $radius,
        ])->assertCreated();
    }

    private function notifiedWith(User $user, string $event): bool
    {
        return Notification::sent($user, ActivityNotification::class)->contains(fn (ActivityNotification $n) => $n->event === $event);
    }

    // ------------------------------------------------------------- alerts

    public function test_publishing_a_ride_notifies_saved_routes_in_the_right_direction_only(): void
    {
        $match = $this->member('match@example.test');
        $reverse = $this->member('reverse@example.test');
        $blocked = $this->member('blocked@example.test');
        $this->saveAlert($match, 'B', 'D');
        $this->saveAlert($reverse, 'D', 'B');
        $this->saveAlert($blocked, 'B', 'D');
        Block::query()->forceCreate(['blocker_user_id' => $this->host->id, 'blocked_user_id' => $blocked->id]);

        $this->publishRide();

        $this->assertTrue($this->notifiedWith($match, 'ride_alert_matched'));
        $this->assertFalse($this->notifiedWith($reverse, 'ride_alert_matched'));
        $this->assertFalse($this->notifiedWith($blocked, 'ride_alert_matched'));
        $this->assertFalse($this->notifiedWith($this->host, 'ride_alert_matched'));
        $this->assertSame(1, RideAlert::query()->where('user_id', $match->id)->value('match_count'));
    }

    public function test_alerts_are_renewed_not_duplicated_and_capped(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $user = $this->member('alerts@example.test');
        $this->saveAlert($user, 'B', 'D');
        $this->postJson($this->userUrl('api/v1/user/rides/alerts'), ['pickup_location_id' => $this->loc['B'], 'dropoff_location_id' => $this->loc['D'], 'radius_km' => 3])
            ->assertOk()->assertJsonPath('data.radius_km', 3);
        $this->postJson($this->userUrl('api/v1/user/rides/alerts'), ['pickup_location_id' => $this->loc['B'], 'dropoff_location_id' => $this->loc['B']])
            ->assertJsonValidationErrors('dropoff_location_id');

        $others = Location::query()->whereNotIn('id', [$this->loc['B'], $this->loc['D']])->limit(10)->pluck('id');
        foreach ($others->take(9) as $to) {
            $this->postJson($this->userUrl('api/v1/user/rides/alerts'), ['pickup_location_id' => $this->loc['B'], 'dropoff_location_id' => $to])->assertSuccessful();
        }
        $this->postJson($this->userUrl('api/v1/user/rides/alerts'), ['pickup_location_id' => $this->loc['C'], 'dropoff_location_id' => $this->loc['D']])
            ->assertStatus(409)->assertJsonPath('code', 'ALERT_LIMIT');

        $id = $this->getJson($this->userUrl('api/v1/user/rides/alerts'))->assertJsonCount(10, 'data')->json('data.0.id');
        $this->loginAs($this->member('other@example.test'));
        $this->deleteJson($this->userUrl("api/v1/user/rides/alerts/{$id}"))->assertNotFound(); // not theirs
    }

    // ----------------------------------------------------------- waitlist

    public function test_waitlist_notifies_next_in_line_when_a_spot_opens(): void
    {
        $activityId = $this->publishPlan(1);
        $first = $this->member('first@example.test');
        $second = $this->member('second@example.test');
        $third = $this->member('third@example.test');

        $this->loginAs($first);
        $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/waitlist"))->assertStatus(409)->assertJsonPath('code', 'NOT_FULL');
        $this->join($first, $activityId);

        $this->loginAs($second);
        $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/waitlist"))->assertCreated()->assertJsonPath('data.position', 1);
        $this->loginAs($third);
        $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/waitlist"))->assertCreated()->assertJsonPath('data.position', 2);
        $this->getJson($this->userUrl("api/v1/user/activities/{$activityId}"))->assertJsonPath('data.viewer.waitlist.position', 2);

        $this->loginAs($first);
        $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/leave"))->assertSuccessful();

        $this->assertTrue($this->notifiedWith($second, 'waitlist_spot_open'));
        $this->assertFalse($this->notifiedWith($third, 'waitlist_spot_open'));

        $this->join($second, $activityId); // accepted → out of the line
        $this->assertSame([$third->id], DB::table('activity_waitlist')->where('activity_id', $activityId)->pluck('user_id')->all());

        $this->loginAs($third);
        $this->deleteJson($this->userUrl("api/v1/user/activities/{$activityId}/waitlist"))->assertOk();
        $this->assertSame(0, DB::table('activity_waitlist')->where('activity_id', $activityId)->count());
    }

    // ---------------------------------------------------------- reminders

    public function test_reminders_are_sent_once_and_hosts_are_asked_to_complete(): void
    {
        $activityId = $this->publishPlan(2);
        $member = $this->member('remind@example.test');
        $this->join($member, $activityId);

        DB::table('activities')->where('id', $activityId)->update(['starts_at' => now()->addHours(10), 'ends_at' => now()->addHours(14)]);
        $this->artisan('sathi:activities:remind')->assertSuccessful();
        $this->assertTrue($this->notifiedWith($member, 'reminder_day'));
        $this->assertTrue($this->notifiedWith($this->host, 'reminder_day'));

        DB::table('activities')->where('id', $activityId)->update(['starts_at' => now()->addMinutes(40)]);
        $this->artisan('sathi:activities:remind')->assertSuccessful();
        $this->artisan('sathi:activities:remind')->assertSuccessful();
        $this->assertSame(1, Notification::sent($member, ActivityNotification::class)->filter(fn ($n) => $n->event === 'reminder_soon')->count());

        // Rescheduling through the model re-arms the reminders.
        $activity = Activity::query()->findOrFail($activityId);
        $activity->forceFill(['starts_at' => now()->addHours(5)])->save();
        $this->assertNull($activity->fresh()->reminded_day_at);

        DB::table('activities')->where('id', $activityId)->update(['starts_at' => now()->subHours(3), 'ends_at' => now()->subHour()]);
        $this->artisan('sathi:activities:remind')->assertSuccessful();
        $this->artisan('sathi:activities:remind')->assertSuccessful();
        $this->assertSame(1, Notification::sent($this->host, ActivityNotification::class)->filter(fn ($n) => $n->event === 'complete_nudge')->count());
        $this->assertFalse($this->notifiedWith($member, 'complete_nudge'));
    }

    // --------------------------------------------------------- people met

    public function test_people_met_on_completed_plans_are_suggested_until_connected(): void
    {
        $activityId = $this->publishPlan(2);
        $alice = $this->member('alice@example.test');
        $bob = $this->member('bob@example.test');
        $bob->profile->forceFill(['discovery_enabled' => true])->save();
        $this->join($alice, $activityId);
        $this->join($bob, $activityId);

        $this->loginAs($alice);
        $this->getJson($this->userUrl('api/v1/user/recommendations/met'))->assertOk()->assertJsonCount(0, 'data'); // not completed yet

        DB::table('activities')->where('id', $activityId)->update(['status' => 'completed', 'completed_at' => now()]);
        $this->host->profile->forceFill(['discovery_enabled' => true])->save();
        $data = $this->getJson($this->userUrl('api/v1/user/recommendations/met'))->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([$this->host->id, $bob->id], array_column(array_column($data, 'user'), 'id'));
        $this->assertSame('Shivapuri sunrise hike', $data[0]['last_plan']);

        $this->postJson($this->userUrl('api/v1/user/connections'), ['target_user_id' => $bob->id])->assertSuccessful();
        $this->getJson($this->userUrl('api/v1/user/recommendations/met'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.user.id', $this->host->id);
    }
}

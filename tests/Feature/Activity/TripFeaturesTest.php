<?php

declare(strict_types=1);

namespace Tests\Feature\Activity;

use App\Models\Activity\Activity;
use App\Models\Catalog\Location;
use App\Models\Ride\RideSeries;
use App\Models\User\User;
use App\Notifications\Activity\ActivityNotification;
use App\Services\Ride\TripShareService;
use Carbon\CarbonImmutable;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

/** Repeating rides and one-tap trip status updates. */
final class TripFeaturesTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    private User $driver;

    /** @var array<string, int> */
    private array $loc = [];

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seed(CatalogSeeder::class);
        $this->driver = $this->member('driver@example.test');
        foreach (['A' => 'koteshwor-chowk', 'B' => 'tinkune', 'D' => 'ratna-park'] as $k => $slug) {
            $this->loc[$k] = (int) Location::query()->where('slug', $slug)->value('id');
        }
    }

    /** @return array<string, mixed> */
    private function ride(int $day = 2, array $extra = []): array
    {
        return $extra + [
            'title' => 'Office commute to Ratna Park',
            'description' => 'Daily commute, public meeting points only.',
            'vehicle_type' => 'car',
            'passenger_seats' => 2,
            'contribution_minor' => 0,
            'quiet_ride' => true,
            'stops' => [
                ['location_id' => $this->loc['A'], 'estimated_at' => $this->ktm($day, 8, 30)],
                ['location_id' => $this->loc['B'], 'estimated_at' => $this->ktm($day, 8, 40)],
                ['location_id' => $this->loc['D'], 'estimated_at' => $this->ktm($day, 9, 5)],
            ],
        ];
    }

    private function localDate(Activity $a): string
    {
        return $a->starts_at->copy()->setTimezone('Asia/Kathmandu')->format('Y-m-d H:i');
    }

    // ------------------------------------------------------------ series

    public function test_repeating_ride_publishes_two_weeks_ahead_at_the_same_local_time(): void
    {
        $this->loginAs($this->driver);
        $until = now('Asia/Kathmandu')->addDays(40)->toDateString();
        $res = $this->postJson($this->userUrl('api/v1/user/rides/series'), $this->ride(2) + ['repeat' => ['weekdays' => range(1, 7), 'until' => $until]])
            ->assertCreated();
        $this->assertSame(13, $res->json('data.published')); // day 2 … day 14

        $rides = Activity::query()->where('ride_series_id', $res->json('data.id'))->orderBy('starts_at')->get();
        $this->assertCount(13, $rides);
        $this->assertTrue($rides->every(fn (Activity $a) => $a->status->value === 'published'));
        $this->assertTrue($rides->every(fn (Activity $a) => str_ends_with($this->localDate($a), '08:30')));
        $this->assertSame(1, DB::table('rides')->whereIn('activity_id', $rides->pluck('id'))->where('quiet_ride', true)->distinct()->count('quiet_ride'));

        // Idempotent; then a week later the next week is added.
        $this->artisan('sathi:rides:generate-series')->assertSuccessful();
        $this->assertSame(13, Activity::query()->where('ride_series_id', $res->json('data.id'))->count());
        $this->travel(7)->days();
        $this->artisan('sathi:rides:generate-series')->assertSuccessful();
        $this->assertSame(20, Activity::query()->where('ride_series_id', $res->json('data.id'))->count());
        $this->loginAs($this->driver); // the session expired during the time jump

        $this->getJson($this->userUrl('api/v1/user/rides/series'))->assertJsonPath('data.0.depart_time', '08:30')
            ->assertJsonPath('data.0.route', ['Koteshwor Chowk', 'Tinkune', 'Ratna Park']);
    }

    public function test_only_chosen_weekdays_and_limits_are_enforced(): void
    {
        $this->loginAs($this->driver);
        $first = CarbonImmutable::parse($this->ktm(2, 8, 30))->setTimezone('Asia/Kathmandu');
        $days = [$first->dayOfWeekIso];
        $res = $this->postJson($this->userUrl('api/v1/user/rides/series'), $this->ride(2) + ['repeat' => ['weekdays' => $days, 'until' => $first->addDays(30)->toDateString()]])->assertCreated();
        $dates = Activity::query()->where('ride_series_id', $res->json('data.id'))->get()->map(fn (Activity $a) => $a->starts_at->setTimezone('Asia/Kathmandu')->dayOfWeekIso)->unique()->values()->all();
        $this->assertSame($days, $dates);

        $this->postJson($this->userUrl('api/v1/user/rides/series'), $this->ride(2) + ['repeat' => ['weekdays' => [1], 'until' => $first->addDays(120)->toDateString()]])
            ->assertJsonValidationErrors('repeat.until');
        $this->postJson($this->userUrl('api/v1/user/rides/series'), $this->ride(2) + ['repeat' => ['weekdays' => [], 'until' => $first->addDays(10)->toDateString()]])
            ->assertJsonValidationErrors('repeat.weekdays');
        $this->postJson($this->userUrl('api/v1/user/rides/series'), $this->ride(2, ['contribution_minor' => 500]) + ['repeat' => ['weekdays' => [1], 'until' => $first->addDays(10)->toDateString()]])
            ->assertJsonValidationErrors('contribution_minor');
    }

    public function test_stopping_cancels_empty_future_rides_and_keeps_booked_ones(): void
    {
        $this->loginAs($this->driver);
        $id = $this->postJson($this->userUrl('api/v1/user/rides/series'), $this->ride(2) + ['repeat' => ['weekdays' => range(1, 7), 'until' => now('Asia/Kathmandu')->addDays(5)->toDateString()]])
            ->assertCreated()->json('data.id');
        $rides = Activity::query()->where('ride_series_id', $id)->orderBy('starts_at')->get();
        $booked = $rides->first();
        $rideId = (int) DB::table('rides')->where('activity_id', $booked->id)->value('id');
        $stops = DB::table('ride_stops')->where('ride_id', $rideId)->orderBy('position')->pluck('id');

        $passenger = $this->member('p@example.test');
        $this->loginAs($passenger);
        $this->postJson($this->userUrl("api/v1/user/rides/{$rideId}/requests"), [
            'pickup_ride_stop_id' => $stops[1], 'dropoff_ride_stop_id' => $stops[2],
            'requested_pickup_from' => $this->ktm(2, 8, 30), 'requested_pickup_to' => $this->ktm(2, 9),
        ])->assertCreated();

        $this->loginAs($this->member('stranger@example.test'));
        $this->postJson($this->userUrl("api/v1/user/rides/series/{$id}/stop"))->assertNotFound();

        $this->loginAs($this->driver);
        $this->postJson($this->userUrl("api/v1/user/rides/series/{$id}/stop"))->assertOk()
            ->assertJsonPath('data.kept', 1)->assertJsonPath('data.cancelled', $rides->count() - 1);
        $this->assertSame('published', $booked->fresh()->status->value);
        $this->assertSame('stopped', RideSeries::query()->find($id)->status);
        $this->artisan('sathi:rides:generate-series')->assertSuccessful();
        $this->assertSame($rides->count(), Activity::query()->where('ride_series_id', $id)->count());
    }

    // ------------------------------------------------------------ status

    public function test_trip_updates_reach_the_others_on_the_ride_only_around_the_trip(): void
    {
        $this->loginAs($this->driver);
        $created = $this->postJson($this->userUrl('api/v1/user/rides'), $this->ride(1))->assertCreated();
        $activityId = $created->json('data.id');
        $rideId = $created->json('data.ride.id');
        $stops = array_column($created->json('data.ride.stops'), 'id');
        $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/publish"))->assertOk();

        $passenger = $this->member('rider@example.test');
        $this->loginAs($passenger);
        $requestId = $this->postJson($this->userUrl("api/v1/user/rides/{$rideId}/requests"), [
            'pickup_ride_stop_id' => $stops[1], 'dropoff_ride_stop_id' => $stops[2],
            'requested_pickup_from' => $this->ktm(1, 8, 30), 'requested_pickup_to' => $this->ktm(1, 9),
        ])->assertCreated()->json('data.join_request_id');
        $this->loginAs($this->driver);
        $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/requests/{$requestId}/accept"))->assertOk();

        // Too early.
        $this->postJson($this->userUrl("api/v1/user/rides/{$rideId}/status"), ['status' => 'leaving'])->assertStatus(409)->assertJsonPath('code', 'NOT_TRIP_TIME');

        $this->travelTo(CarbonImmutable::parse($this->ktm(1, 8, 15)));
        $this->loginAs($this->driver); // the session expired during the time jump
        $this->postJson($this->userUrl("api/v1/user/rides/{$rideId}/status"), ['status' => 'late', 'delay_minutes' => 10])->assertCreated()
            ->assertJsonPath('data.delay_minutes', 10)->assertJsonPath('data.role', 'driver');
        $this->postJson($this->userUrl("api/v1/user/rides/{$rideId}/status"), ['status' => 'late', 'delay_minutes' => 10])->assertStatus(409)->assertJsonPath('code', 'TOO_SOON');
        $this->postJson($this->userUrl("api/v1/user/rides/{$rideId}/status"), ['status' => 'late', 'delay_minutes' => 7])->assertJsonValidationErrors('delay_minutes');
        $this->postJson($this->userUrl("api/v1/user/rides/{$rideId}/status"), ['status' => 'at_stop', 'ride_stop_id' => 999999])->assertJsonValidationErrors('ride_stop_id');

        $sent = Notification::sent($passenger, ActivityNotification::class)->last();
        $this->assertSame('ride_status', $sent->event);
        $this->assertSame('Driver is running about 10 min late', $sent->reason);
        $this->assertFalse(Notification::sent($this->driver, ActivityNotification::class)->contains(fn ($n) => $n->event === 'ride_status'));

        $this->loginAs($passenger);
        $this->postJson($this->userUrl("api/v1/user/rides/{$rideId}/status"), ['status' => 'leaving'])->assertJsonValidationErrors('status');
        $timeline = $this->postJson($this->userUrl("api/v1/user/rides/{$rideId}/status"), ['status' => 'here'])->assertCreated()->json('data');
        $this->assertSame('passenger', $timeline['role']);
        $this->assertSame('Tinkune', end($timeline['updates'])['stop']['name']);
        $this->assertStringContainsString('is waiting at Tinkune', end($timeline['updates'])['text']);
        $this->assertTrue(Notification::sent($this->driver, ActivityNotification::class)->contains(fn ($n) => $n->event === 'ride_status'));

        $this->loginAs($this->member('outsider@example.test'));
        $this->getJson($this->userUrl("api/v1/user/rides/{$rideId}/status"))->assertNotFound();
        $this->postJson($this->userUrl("api/v1/user/rides/{$rideId}/status"), ['status' => 'here'])->assertNotFound();
    }

    // ------------------------------------------------------- share + trust

    public function test_share_link_shows_the_trip_to_anyone_with_it_until_revoked_or_expired(): void
    {
        $this->loginAs($this->driver);
        $created = $this->postJson($this->userUrl('api/v1/user/rides'), $this->ride(1, ['vehicle_model' => 'Hyundai i20', 'plate_suffix' => '4821']))->assertCreated();
        $rideId = $created->json('data.ride.id');
        $this->postJson($this->userUrl("api/v1/user/activities/{$created->json('data.id')}/publish"))->assertOk();

        $this->loginAs($this->member('stranger@example.test'));
        $this->postJson($this->userUrl("api/v1/user/rides/{$rideId}/share"))->assertNotFound();

        $this->loginAs($this->driver);
        $url = $this->postJson($this->userUrl("api/v1/user/rides/{$rideId}/share"))->assertCreated()->json('data.url');
        $token = substr($url, strrpos($url, '/') + 1);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{40}$/', $token);
        $this->assertDatabaseMissing('trip_shares', ['token_hash' => $token]); // stored hashed

        $this->postJson($this->userUrl('api/v1/user/auth/logout'));
        $trip = $this->getJson($this->userUrl("api/v1/public/trips/{$token}"))->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertJsonPath('data.car.plate_suffix', '4821')
            ->assertJsonPath('data.sharer.role', 'driver')
            ->assertJsonCount(3, 'data.stops')->json('data');
        $this->assertStringNotContainsString('@', json_encode($trip));       // no emails
        $this->assertArrayNotHasKey('id', $trip['driver']);                    // no user ids

        // Sharing again replaces the link; the old one stops working.
        $this->loginAs($this->driver);
        $newUrl = $this->postJson($this->userUrl("api/v1/user/rides/{$rideId}/share"))->assertCreated()->json('data.url');
        $this->getJson($this->userUrl("api/v1/public/trips/{$token}"))->assertNotFound();
        $newToken = substr($newUrl, strrpos($newUrl, '/') + 1);
        $this->deleteJson($this->userUrl("api/v1/user/rides/{$rideId}/share"))->assertOk();
        $this->getJson($this->userUrl("api/v1/public/trips/{$newToken}"))->assertNotFound();

        $this->postJson($this->userUrl("api/v1/user/rides/{$rideId}/share"))->assertCreated();
        $this->travel(2)->days();
        $this->assertNull(app(TripShareService::class)->view($newToken));
        $this->getJson($this->userUrl('api/v1/public/trips/not-a-token'))->assertNotFound();
    }

    public function test_rides_carry_the_drivers_trust_signals(): void
    {
        $this->loginAs($this->driver);
        $created = $this->postJson($this->userUrl('api/v1/user/rides'), $this->ride(2))->assertCreated();
        $this->postJson($this->userUrl("api/v1/user/activities/{$created->json('data.id')}/publish"))->assertOk();
        DB::table('activities')->insert(DB::table('activities')->where('id', $created->json('data.id'))->get()->map(fn ($a) => array_merge((array) $a, [
            'id' => null, 'title' => 'An older ride', 'status' => 'completed', 'completed_at' => now()->subWeek(), 'ride_series_id' => null,
        ]))->all());

        $this->loginAs($this->member('looking@example.test'));
        $this->getJson($this->userUrl("api/v1/user/rides/{$created->json('data.ride.id')}"))
            ->assertJsonPath('data.host_stats.completed', 1)
            ->assertJsonPath('data.host_stats.rating', null)
            ->assertJsonPath('data.host_stats.member_since', $this->driver->created_at->toDateString());
        $this->getJson($this->userUrl('api/v1/user/rides?'.http_build_query(['pickup_location_id' => $this->loc['B'], 'dropoff_location_id' => $this->loc['D']])))
            ->assertJsonPath('data.0.host_stats.completed', 1);
    }
}

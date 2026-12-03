<?php

declare(strict_types=1);

namespace Tests\Feature\Activity;

use App\Models\Activity\Activity;
use App\Models\Catalog\Location;
use App\Models\Chat\Conversation;
use App\Models\Ride\Ride;
use App\Models\User\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

/**
 * Blueprint viva scenario: A→B→C→D two-seat ride; B→D matches, D→B does not.
 * A = Koteshwor, B = Tinkune, C = New Baneshwor, D = Ratna Park.
 */
final class RideSharingTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    private User $driver;

    /** @var array<string, int> */
    private array $loc = [];

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed(CatalogSeeder::class);
        $this->driver = $this->member('driver@example.test');
        foreach (['A' => 'koteshwor-chowk', 'B' => 'tinkune', 'C' => 'new-baneshwor-chowk', 'D' => 'ratna-park'] as $k => $slug) {
            $this->loc[$k] = (int) Location::query()->where('slug', $slug)->value('id');
        }
    }

    /** @return array<string, mixed> */
    private function ridePayload(int $seats = 2, array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Morning carpool to Ratna Park',
            'description' => 'Planned commute, public meeting points only.',
            'vehicle_type' => 'car',
            'passenger_seats' => $seats,
            'contribution_minor' => 0,
            'stops' => [
                ['location_id' => $this->loc['A'], 'estimated_at' => $this->ktm(2, 8, 30)],
                ['location_id' => $this->loc['B'], 'estimated_at' => $this->ktm(2, 8, 40)],
                ['location_id' => $this->loc['C'], 'estimated_at' => $this->ktm(2, 8, 50)],
                ['location_id' => $this->loc['D'], 'estimated_at' => $this->ktm(2, 9, 5)],
            ],
        ];
    }

    /** @return array{0: int, 1: int, 2: array<string, int>} ride id, activity id, stop ids by letter */
    private function publishedRide(int $seats = 2, array $options = []): array
    {
        $this->loginAs($this->driver);
        $response = $this->postJson($this->userUrl('api/v1/user/rides'), $options + $this->ridePayload($seats))->assertCreated();
        $activityId = $response->json('data.id');
        $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/publish"))->assertOk();

        $stops = [];
        foreach ($response->json('data.ride.stops') as $i => $stop) {
            $stops[['A', 'B', 'C', 'D'][$i]] = $stop['id'];
        }

        return [$response->json('data.ride.id'), $activityId, $stops];
    }

    private function seatRequest(User $passenger, int $rideId, int $pickup, int $dropoff, int $hour = 8, int $minute = 40): TestResponse
    {
        $this->loginAs($passenger);

        return $this->postJson($this->userUrl("api/v1/user/rides/{$rideId}/requests"), [
            'pickup_ride_stop_id' => $pickup,
            'dropoff_ride_stop_id' => $dropoff,
            'requested_pickup_from' => $this->ktm(2, $hour, $minute - 15),
            'requested_pickup_to' => $this->ktm(2, $hour, $minute + 15),
        ]);
    }

    public function test_ride_creation_derives_bounds_and_capacity_from_route(): void
    {
        $this->loginAs($this->driver);
        $data = $this->postJson($this->userUrl('api/v1/user/rides'), $this->ridePayload(2) + ['capacity' => 30, 'starts_at' => $this->ktm(9, 1)])
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.capacity', 3)
            ->assertJsonPath('data.category.kind', 'ride')
            ->assertJsonPath('data.meeting_location.id', $this->loc['A'])
            ->assertJsonPath('data.destination_location.id', $this->loc['D'])
            ->assertJsonPath('data.ride.seats_available', 2)
            ->assertJsonCount(4, 'data.ride.stops')
            ->json('data');

        $this->assertSame(now('Asia/Kathmandu')->startOfDay()->addDays(2)->setTime(8, 30)->utc()->toIso8601ZuluString(), $data['starts_at']);
    }

    public function test_ride_validation_free_only_ordered_times_distinct_stops(): void
    {
        $this->loginAs($this->driver);
        $payload = $this->ridePayload();

        $this->postJson($this->userUrl('api/v1/user/rides'), ['contribution_minor' => 5000] + $payload)->assertJsonValidationErrors('contribution_minor');
        $this->postJson($this->userUrl('api/v1/user/rides'), ['passenger_seats' => 7] + $payload)->assertJsonValidationErrors('passenger_seats');

        $reversed = $payload;
        $reversed['stops'][2]['estimated_at'] = $this->ktm(2, 8, 35);
        $this->postJson($this->userUrl('api/v1/user/rides'), $reversed)->assertUnprocessable()->assertJsonPath('code', 'ROUTE_TIMES_INVALID');

        $loop = $payload;
        $loop['stops'][3]['location_id'] = $this->loc['A'];
        $this->postJson($this->userUrl('api/v1/user/rides'), $loop)->assertJsonValidationErrors('stops.0.location_id');

        $this->postJson($this->userUrl('api/v1/user/rides'), ['stops' => [$payload['stops'][0]]] + $payload)->assertJsonValidationErrors('stops');
    }

    public function test_search_matches_ordered_segment_only(): void
    {
        [$rideId] = $this->publishedRide();
        $this->loginAs($this->member('searcher@example.test'));
        $search = fn (string $from, string $to, array $extra = []) => $this->getJson($this->userUrl('api/v1/user/rides?'.http_build_query($extra + [
            'pickup_location_id' => $this->loc[$from], 'dropoff_location_id' => $this->loc[$to],
            'earliest_pickup' => $this->ktm(2, 7), 'latest_pickup' => $this->ktm(2, 10),
        ])))->assertOk();

        $match = $search('B', 'D')->assertJsonCount(1, 'data')->json('data.0');
        $this->assertSame($rideId, $match['ride']['id']);
        $this->assertSame('ordered_route_match', $match['route_match']['reason']);
        $this->assertSame(now('Asia/Kathmandu')->startOfDay()->addDays(2)->setTime(8, 40)->utc()->toIso8601ZuluString(), $match['route_match']['estimated_pickup_at']);

        $search('D', 'B')->assertJsonCount(0, 'data');   // reverse direction
        $search('A', 'B', ['latest_pickup' => $this->ktm(2, 8)])->assertJsonCount(0, 'data');  // pickup after window
        $search('B', 'D', ['seats' => 3])->assertJsonCount(0, 'data');   // not enough seats

        $this->loginAs($this->driver);
        $this->getJson($this->userUrl('api/v1/user/rides?'.http_build_query(['pickup_location_id' => $this->loc['B'], 'dropoff_location_id' => $this->loc['D']])))
            ->assertJsonCount(0, 'data'); // own ride excluded
    }

    public function test_seat_request_validates_route_and_window_then_accept_confirms_seat_member_and_chat(): void
    {
        [$rideId, $activityId, $s] = $this->publishedRide();
        $passenger = $this->member('p@example.test');

        $this->seatRequest($passenger, $rideId, $s['D'], $s['B'])->assertUnprocessable()->assertJsonPath('code', 'WRONG_DIRECTION');
        $this->seatRequest($passenger, $rideId, $s['B'], $s['D'], 10, 30)->assertUnprocessable()->assertJsonPath('code', 'PICKUP_TIME_OUTSIDE_WINDOW');
        [, , $otherStops] = $this->publishedRide();
        $this->seatRequest($passenger, $rideId, $otherStops['B'], $s['D'])->assertUnprocessable()->assertJsonPath('code', 'STOP_NOT_ON_RIDE');

        $reservation = $this->seatRequest($passenger, $rideId, $s['B'], $s['D'])->assertCreated()
            ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.pickup.id', $s['B'])->json('data');

        // Generic join endpoint can never bypass reservation logic for rides.
        $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/requests"))->assertUnprocessable()->assertJsonPath('code', 'USE_RIDE_ENDPOINT');

        $this->loginAs($this->driver);
        $this->getJson($this->userUrl("api/v1/user/rides/{$rideId}/reservations"))->assertJsonCount(1, 'data')->assertJsonPath('data.0.passenger.id', $passenger->id);
        $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/requests/{$reservation['join_request_id']}/accept"))->assertOk()
            ->assertJsonPath('data.reservation.status', 'confirmed');

        $this->assertSame(1, DB::table('activity_members')->where('activity_id', $activityId)->where('user_id', $passenger->id)->where('status', 'active')->count());
        $this->assertTrue(Conversation::query()->where('activity_id', $activityId)->firstOrFail()->members()->where('user_id', $passenger->id)->whereNull('left_at')->exists());
        $this->getJson($this->userUrl("api/v1/user/rides/{$rideId}"))->assertJsonPath('data.ride.seats_available', 1);

        $this->loginAs($passenger);
        $this->getJson($this->userUrl('api/v1/user/rides/reservations/mine'))->assertJsonPath('data.0.status', 'confirmed')->assertJsonPath('data.0.ride.id', $rideId);
    }

    public function test_full_ride_rejects_further_seats_and_leaving_releases_the_seat(): void
    {
        [$rideId, $activityId, $s] = $this->publishedRide(1);
        $first = $this->member('first@example.test');
        $second = $this->member('second@example.test');
        $r1 = $this->seatRequest($first, $rideId, $s['A'], $s['D'], 8, 30)->assertCreated()->json('data.join_request_id');
        $r2 = $this->seatRequest($second, $rideId, $s['B'], $s['C'])->assertCreated()->json('data.join_request_id');

        $this->loginAs($this->driver);
        $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/requests/{$r1}/accept"))->assertOk();
        $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/requests/{$r2}/accept"))->assertConflict()->assertJsonPath('code', 'ACTIVITY_FULL');
        $this->assertSame(1, DB::table('ride_reservations')->where('ride_id', $rideId)->where('status', 'confirmed')->count());

        $this->loginAs($first);
        $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/leave"))->assertNoContent();
        $this->assertSame('cancelled', DB::table('ride_reservations')->where('join_request_id', $r1)->value('status'));

        $this->loginAs($this->driver);
        $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/requests/{$r2}/accept"))->assertOk();
    }

    public function test_route_locks_once_seats_are_requested_and_seats_cannot_drop_below_confirmed(): void
    {
        [$rideId, $activityId, $s] = $this->publishedRide(2);
        $this->loginAs($this->driver);
        $newRoute = ['stops' => [
            ['location_id' => $this->loc['A'], 'estimated_at' => $this->ktm(2, 9)],
            ['location_id' => $this->loc['D'], 'estimated_at' => $this->ktm(2, 9, 30)],
        ]];
        $this->patchJson($this->userUrl("api/v1/user/rides/{$rideId}"), $newRoute)->assertOk()->assertJsonCount(2, 'data.ride.stops');

        [$rideId, $activityId, $s] = $this->publishedRide(2);
        $requestId = $this->seatRequest($this->member('p@example.test'), $rideId, $s['B'], $s['D'])->json('data.join_request_id');
        $this->loginAs($this->driver);
        $this->patchJson($this->userUrl("api/v1/user/rides/{$rideId}"), $newRoute)->assertConflict()->assertJsonPath('code', 'ROUTE_LOCKED');

        $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/requests/{$requestId}/accept"))->assertOk();
        $this->patchJson($this->userUrl("api/v1/user/rides/{$rideId}"), ['passenger_seats' => 1])->assertOk()->assertJsonPath('data.capacity', 2);
        $this->patchJson($this->userUrl("api/v1/user/rides/{$rideId}"), ['passenger_seats' => 0])->assertJsonValidationErrors('passenger_seats');
        $this->patchJson($this->userUrl("api/v1/user/activities/{$activityId}"), ['starts_at' => $this->ktm(3, 8), 'ends_at' => $this->ktm(3, 9)])
            ->assertConflict()->assertJsonPath('code', 'USE_RIDE_ENDPOINT');
    }

    public function test_cancelling_a_ride_cancels_confirmed_and_pending_seats(): void
    {
        [$rideId, $activityId, $s] = $this->publishedRide(2);
        $confirmed = $this->seatRequest($this->member('a@example.test'), $rideId, $s['A'], $s['D'], 8, 30)->json('data.join_request_id');
        $pending = $this->seatRequest($this->member('b@example.test'), $rideId, $s['B'], $s['D'])->json('data.join_request_id');
        $this->loginAs($this->driver);
        $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/requests/{$confirmed}/accept"))->assertOk();

        $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/cancel"), ['reason' => 'Car breakdown'])->assertOk();

        $this->assertSame(['cancelled', 'cancelled'], DB::table('ride_reservations')->where('ride_id', $rideId)->orderBy('id')->pluck('status')->all());
        $this->assertSame('cancelled', DB::table('join_requests')->where('id', $pending)->value('status'));
    }

    public function test_draft_rides_are_hidden_from_others(): void
    {
        $this->loginAs($this->driver);
        $rideId = $this->postJson($this->userUrl('api/v1/user/rides'), $this->ridePayload())->json('data.ride.id');

        $this->loginAs($this->member('x@example.test'));
        $this->getJson($this->userUrl("api/v1/user/rides/{$rideId}"))->assertNotFound();
        $this->getJson($this->userUrl("api/v1/user/rides/{$rideId}/reservations"))->assertNotFound();
        $this->assertNotNull(Ride::query()->find($rideId));
        $this->assertSame('draft', Activity::query()->findOrFail(Ride::query()->findOrFail($rideId)->activity_id)->status->value);
    }

    public function test_search_by_nearby_point_returns_walking_distance_and_match_score(): void
    {
        [$rideId] = $this->publishedRide();
        $this->loginAs($this->member('near@example.test'));
        $query = fn (array $extra) => $this->getJson($this->userUrl('api/v1/user/rides?'.http_build_query($extra + [
            // ~350 m north of Tinkune, exactly at Ratna Park.
            'pickup_lat' => 27.6900, 'pickup_lng' => 85.3487,
            'dropoff_lat' => 27.7061, 'dropoff_lng' => 85.3150,
            'earliest_pickup' => $this->ktm(2, 8, 30), 'latest_pickup' => $this->ktm(2, 9),
        ])))->assertOk();

        $match = $query([])->assertJsonCount(1, 'data')->json('data.0');
        $this->assertSame($rideId, $match['ride']['id']);
        $this->assertSame('nearby_route_match', $match['route_match']['reason']);
        $this->assertSame($this->loc['B'], $match['route_match']['pickup_location_id']);
        $this->assertSame($this->loc['D'], $match['route_match']['dropoff_location_id']);
        $this->assertGreaterThan(200, $match['route_match']['pickup_walk_m']);
        $this->assertLessThan(800, $match['route_match']['pickup_walk_m']);
        $this->assertSame(0, $match['route_match']['dropoff_walk_m']);
        $this->assertGreaterThan(0, $match['route_match']['match_percent']);
        $this->assertLessThan(100, $match['route_match']['match_percent']);

        $query(['radius_km' => 0.2])->assertJsonCount(0, 'data'); // too far to walk with a tight radius
    }

    public function test_search_filters_on_ride_preferences(): void
    {
        $this->publishedRide(2, ['instant_booking' => true, 'pets_allowed' => false, 'smoking_allowed' => false, 'luggage' => 'small', 'quiet_ride' => true]);
        $this->loginAs($this->member('filters@example.test'));
        $count = fn (array $filters) => count($this->getJson($this->userUrl('api/v1/user/rides?'.http_build_query($filters + [
            'pickup_location_id' => $this->loc['B'], 'dropoff_location_id' => $this->loc['D'],
            'earliest_pickup' => $this->ktm(2, 7), 'latest_pickup' => $this->ktm(2, 10),
        ])))->assertOk()->json('data'));

        $this->assertSame(1, $count(['instant' => 1, 'no_smoking' => 1, 'quiet' => 1, 'luggage' => 'small']));
        $this->assertSame(0, $count(['pets' => 1]));
        $this->assertSame(0, $count(['luggage' => 'large']));
        $this->getJson($this->userUrl('api/v1/user/rides?'.http_build_query(['pickup_location_id' => $this->loc['B'], 'dropoff_location_id' => $this->loc['B']])))
            ->assertJsonValidationErrors('dropoff_location_id');
    }

    public function test_plate_digits_are_only_shown_to_driver_and_confirmed_passengers(): void
    {
        [$rideId, $activityId, $s] = $this->publishedRide(2, ['vehicle_model' => 'Hyundai i20', 'vehicle_colour' => 'White', 'plate_suffix' => '4821']);
        $this->getJson($this->userUrl("api/v1/user/rides/{$rideId}"))->assertJsonPath('data.ride.plate_suffix', '4821');

        $passenger = $this->member('plate@example.test');
        $this->loginAs($passenger);
        $this->getJson($this->userUrl("api/v1/user/rides/{$rideId}"))
            ->assertJsonPath('data.ride.vehicle_model', 'Hyundai i20')
            ->assertJsonPath('data.ride.plate_suffix', null);

        $requestId = $this->seatRequest($passenger, $rideId, $s['B'], $s['D'])->assertCreated()->json('data.join_request_id');
        $this->loginAs($this->driver);
        $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/requests/{$requestId}/accept"))->assertOk();

        $this->loginAs($passenger);
        $this->getJson($this->userUrl("api/v1/user/rides/{$rideId}"))->assertJsonPath('data.ride.plate_suffix', '4821');

        $this->loginAs($this->driver);
        $this->postJson($this->userUrl('api/v1/user/rides'), $this->ridePayload(2, ['plate_suffix' => 'BA 1']))->assertJsonValidationErrors('plate_suffix');
    }

    public function test_instant_booking_confirms_the_seat_without_the_driver(): void
    {
        [$rideId, $activityId, $s] = $this->publishedRide(1, ['instant_booking' => true]);
        $passenger = $this->member('instant@example.test');

        $this->seatRequest($passenger, $rideId, $s['B'], $s['D'])->assertCreated()->assertJsonPath('data.status', 'confirmed');
        $this->assertSame(1, DB::table('activity_members')->where('activity_id', $activityId)->where('user_id', $passenger->id)->where('status', 'active')->count());
        $this->assertTrue(DB::table('audit_logs')->where('action', 'activity.request.instant_booked')->exists());

        // Ride now full: the next instant request is refused outright, never left over-booked.
        $this->seatRequest($this->member('late@example.test'), $rideId, $s['B'], $s['D'])->assertStatus(409);
        $this->assertSame(1, DB::table('ride_reservations')->where('ride_id', $rideId)->where('status', 'confirmed')->count());
    }
}

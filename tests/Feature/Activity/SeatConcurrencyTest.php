<?php

declare(strict_types=1);

namespace Tests\Feature\Activity;

use App\DTOs\Activity\ActivityData;
use App\DTOs\Ride\SeatRequestData;
use App\Enums\Catalog\CategoryKind;
use App\Models\Activity\Activity;
use App\Models\Activity\ActivityMember;
use App\Models\Catalog\ActivityCategory;
use App\Models\Catalog\Location;
use App\Models\Ride\Ride;
use App\Models\User\User;
use App\Services\Activity\ActivityService;
use App\Services\Activity\MembershipService;
use Carbon\CarbonImmutable;
use Database\Seeders\CatalogSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Phase 4 acceptance (blueprint §16.2, §27): REAL concurrency on MySQL.
 * Two OS processes with independent connections race to accept for the last
 * seat. Fixtures are COMMITTED (no RefreshDatabase transaction); the schema
 * is rebuilt before and after so other tests stay isolated.
 */
final class SeatConcurrencyTest extends TestCase
{
    private const int DELAY_MS = 300;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate:fresh', ['--force' => true]);
        $this->seed(CatalogSeeder::class);
        Notification::fake();
    }

    protected function tearDown(): void
    {
        Artisan::call('migrate:fresh', ['--force' => true]);
        parent::tearDown();
    }

    public function test_two_passengers_racing_for_the_final_seat_only_one_wins(): void
    {
        [$host, $activity, $ride] = $this->rideWithSeats(1);
        $r1 = $this->seatRequest($ride, $this->passenger('p1@example.test'));
        $r2 = $this->seatRequest($ride, $this->passenger('p2@example.test'));

        $results = $this->race($host, $activity, [$r1, $r2]);

        $this->assertSame(1, count(array_filter($results, fn ($r) => $r['ok'])), json_encode($results));
        $this->assertSame(['ACTIVITY_FULL'], array_values(array_filter(array_column($results, 'code'))));
        $this->assertSame(1, DB::table('ride_reservations')->where('ride_id', $ride->id)->where('status', 'confirmed')->count());
        $this->assertSame(2, ActivityMember::query()->where('activity_id', $activity->id)->where('status', 'active')->count(), 'host + one passenger');
        $this->assertSerialized($results);
    }

    public function test_double_accept_of_the_same_request_creates_no_duplicates(): void
    {
        [$host, $activity, $ride] = $this->rideWithSeats(2);
        $request = $this->seatRequest($ride, $this->passenger('p1@example.test'));

        $results = $this->race($host, $activity, [$request, $request]);

        $this->assertSame(1, count(array_filter($results, fn ($r) => $r['ok'])), json_encode($results));
        $this->assertSame(['REQUEST_NOT_PENDING'], array_values(array_filter(array_column($results, 'code'))));
        $this->assertSame(1, DB::table('activity_members')->where('activity_id', $activity->id)->where('role', 'participant')->count());
        $this->assertSame(1, DB::table('ride_reservations')->where('status', 'confirmed')->count());
    }

    public function test_local_activity_last_spot_race(): void
    {
        $host = $this->passenger('host@example.test');
        $activity = app(ActivityService::class)->create($host, ActivityData::fromArray([
            'category_id' => ActivityCategory::query()->where('slug', 'morning-walk')->value('id'),
            'title' => 'Race walk', 'description' => 'Concurrency fixture walk.',
            'meeting_location_id' => Location::query()->value('id'),
            'starts_at' => now()->addDays(2)->toIso8601String(), 'ends_at' => now()->addDays(2)->addHour()->toIso8601String(),
            'capacity' => 2,
        ]));
        app(ActivityService::class)->publish($host, $activity);
        $memberships = app(MembershipService::class);
        $r1 = $memberships->requestToJoin($this->passenger('a@example.test'), $activity, null)->id;
        $r2 = $memberships->requestToJoin($this->passenger('b@example.test'), $activity, null)->id;

        $results = $this->race($host, $activity, [$r1, $r2]);

        $this->assertSame(1, count(array_filter($results, fn ($r) => $r['ok'])), json_encode($results));
        $this->assertSame(2, ActivityMember::query()->where('activity_id', $activity->id)->where('status', 'active')->count());
        $this->assertSerialized($results);
    }

    // ---------------------------------------------------------------- helpers

    /**
     * Runs one worker per request id in parallel, released at the same instant.
     *
     * @param  list<int>  $requestIds
     * @return list<array{ok: bool, code: ?string, started: float, finished: float}>
     */
    private function race(User $host, Activity $activity, array $requestIds): array
    {
        $startAt = microtime(true) + 1.5;
        $env = array_merge(getenv(), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'sathiconnect_testing',
            'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array', 'BROADCAST_CONNECTION' => 'null',
        ]);

        $processes = [];
        foreach ($requestIds as $requestId) {
            $cmd = [PHP_BINARY, base_path('tests/Support/accept_worker.php'), base_path(),
                (string) $host->id, (string) $activity->id, (string) $requestId, (string) $startAt, (string) self::DELAY_MS];
            $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            $processes[] = [$proc, $pipes];
        }

        $results = [];
        foreach ($processes as [$proc, $pipes]) {
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            proc_close($proc);
            $decoded = json_decode(trim((string) $out), true);
            $this->assertIsArray($decoded, "Worker failed: {$out} {$err}");
            $results[] = $decoded;
        }

        return $results;
    }

    /** Lock evidence: the loser could only proceed after the winner committed (≈ 2× delay). */
    private function assertSerialized(array $results): void
    {
        $start = min(array_column($results, 'started'));
        $lastFinish = max(array_column($results, 'finished'));
        $this->assertGreaterThan(2 * self::DELAY_MS / 1000 * 0.9, $lastFinish - $start, 'accepts were not serialized by the row lock');
        $this->assertLessThan(0.25, abs($results[0]['started'] - $results[1]['started']), 'workers did not start together');
    }

    private function passenger(string $email): User
    {
        $user = User::factory()->create(['email' => $email]);
        $user->profile->forceFill(['experience_level' => 'intermediate'])->save();

        return $user;
    }

    /** @return array{0: User, 1: Activity, 2: Ride} */
    private function rideWithSeats(int $seats): array
    {
        $host = $this->passenger('driver@example.test');
        $locations = Location::query()->orderBy('id')->limit(3)->get();
        $start = CarbonImmutable::now()->addDays(2)->startOfHour();

        $ride = Ride::factory()->withRoute($locations->all(), 15)->create([
            'passenger_seats' => $seats,
            'activity_id' => Activity::factory()->ofKind(CategoryKind::Ride)->create([
                'host_user_id' => $host->id, 'capacity' => $seats + 1, 'starts_at' => $start, 'ends_at' => $start->addMinutes(30),
                'meeting_location_id' => $locations[0]->id, 'destination_location_id' => $locations[2]->id,
            ])->id,
        ]);
        $activity = $ride->activity()->firstOrFail();
        app(ActivityService::class)->publish($host, $activity);

        return [$host, $activity->fresh(), $ride];
    }

    private function seatRequest(Ride $ride, User $passenger): int
    {
        $stops = $ride->stops()->get();

        return (int) app(MembershipService::class)->requestSeat($passenger, $ride, new SeatRequestData(
            $stops[0]->id, $stops[2]->id,
            $stops[0]->estimated_at->toImmutable()->subMinutes(10), $stops[0]->estimated_at->toImmutable()->addMinutes(10), null,
        ))->join_request_id;
    }
}

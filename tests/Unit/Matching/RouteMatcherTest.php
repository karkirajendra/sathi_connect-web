<?php

declare(strict_types=1);

namespace Tests\Unit\Matching;

use App\Services\Matching\RouteMatcher;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** A4 ordered route matching: pure, deterministic, no database. */
final class RouteMatcherTest extends TestCase
{
    /** Route A(1)→B(2)→C(3)→D(4), 10 minutes apart from 08:00 UTC. */
    private function stops(): array
    {
        $t = CarbonImmutable::parse('2026-12-05T08:00:00Z');

        return array_map(fn (int $i) => ['id' => 100 + $i, 'location_id' => $i + 1, 'position' => $i, 'estimated_at' => $t->addMinutes(10 * $i)], range(0, 3));
    }

    /** @return iterable<string, array{int, int, string, string, bool, string}> */
    public static function cases(): iterable
    {
        yield 'B→D forward' => [2, 4, '08:00', '08:30', true, 'ordered_route_match'];
        yield 'A→B first hop' => [1, 2, '08:00', '08:00', true, 'ordered_route_match'];   // zero-width window, exact
        yield 'D→B reverse' => [4, 2, '08:00', '09:00', false, 'wrong_direction'];
        yield 'B→B same stop' => [2, 2, '08:00', '09:00', false, 'pickup_equals_dropoff'];
        yield 'pickup missing' => [9, 4, '08:00', '09:00', false, 'pickup_not_on_route'];
        yield 'dropoff missing' => [1, 9, '08:00', '09:00', false, 'dropoff_not_on_route'];
        yield 'window before pickup' => [3, 4, '08:00', '08:19', false, 'pickup_time_outside_window'];
        yield 'window boundary inclusive' => [3, 4, '08:20', '08:20', true, 'ordered_route_match'];
        yield 'inverted window' => [1, 4, '09:00', '08:00', false, 'invalid_window'];
    }

    #[DataProvider('cases')]
    public function test_match(int $pickup, int $dropoff, string $from, string $to, bool $eligible, string $reason): void
    {
        $result = (new RouteMatcher)->match(
            $this->stops(), $pickup, $dropoff,
            CarbonImmutable::parse("2026-12-05T{$from}:00Z"), CarbonImmutable::parse("2026-12-05T{$to}:00Z"),
        );

        $this->assertSame($eligible, $result['eligible']);
        $this->assertSame($reason, $result['reason']);
    }

    public function test_match_returns_the_exact_stops(): void
    {
        $result = (new RouteMatcher)->match($this->stops(), 2, 4, CarbonImmutable::parse('2026-12-05T08:00:00Z'), CarbonImmutable::parse('2026-12-05T09:00:00Z'));

        $this->assertSame(101, $result['pickup']['id']);
        $this->assertSame(103, $result['dropoff']['id']);
    }

    /** Route locations 1→2→3→4; "near" maps location id → walking metres. */
    private function pair(array $pickupNear, array $dropoffNear, string $from = '08:00', string $to = '09:00', ?string $preferred = null): array
    {
        $at = fn (string $hm) => CarbonImmutable::parse("2026-12-05T{$hm}:00Z");

        return (new RouteMatcher)->bestPair($this->stops(), $pickupNear, $dropoffNear, $at($from), $at($to), $preferred ? $at($preferred) : null);
    }

    public function test_best_pair_prefers_the_shortest_walk_in_route_order(): void
    {
        // Pickup could be at 1 (600 m) or 2 (100 m); dropoff at 3 (900 m) or 4 (0 m).
        $r = $this->pair([1 => 600, 2 => 100], [3 => 900, 4 => 0], '08:00', '09:00', '08:10');
        $this->assertTrue($r['eligible']);
        $this->assertSame(2, $r['pickup']['location_id']);
        $this->assertSame(4, $r['dropoff']['location_id']);
        $this->assertSame('nearby_route_match', $r['reason']);
    }

    public function test_best_pair_never_drops_off_before_pickup(): void
    {
        // Only nearby pickup is at the end, only dropoff at the start: wrong direction.
        $this->assertSame('wrong_direction', $this->pair([4 => 0], [1 => 0])['reason']);
        // A stop near both ends cannot be pickup and dropoff at once.
        $this->assertFalse($this->pair([2 => 0], [2 => 0])['eligible']);
    }

    public function test_best_pair_explains_why_nothing_matched(): void
    {
        $this->assertSame('pickup_not_on_route', $this->pair([], [4 => 0])['reason']);
        $this->assertSame('dropoff_not_on_route', $this->pair([1 => 0], [])['reason']);
        $this->assertSame('pickup_time_outside_window', $this->pair([1 => 0], [4 => 0], '08:05', '08:09')['reason']);
        $this->assertSame('invalid_window', $this->pair([1 => 0], [4 => 0], '09:00', '08:00')['reason']);
    }

    public function test_best_pair_trades_walking_against_waiting(): void
    {
        // Same walk at stop 1 and 2; the one closer to the preferred time wins.
        $this->assertSame(2, $this->pair([1 => 200, 2 => 200], [4 => 0], '08:00', '09:00', '08:10')['pickup']['location_id']);
        $this->assertSame(1, $this->pair([1 => 200, 2 => 200], [4 => 0], '08:00', '09:00', '08:00')['pickup']['location_id']);
    }

    public function test_match_percent_is_bounded(): void
    {
        $this->assertSame(100, RouteMatcher::matchPercent(0, 0, 0, 1.5, 60));
        $worst = RouteMatcher::matchPercent(1500, 1500, 60, 1.5, 60);
        $this->assertGreaterThanOrEqual(0, $worst);
        $this->assertLessThan(20, $worst);
    }
}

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
}

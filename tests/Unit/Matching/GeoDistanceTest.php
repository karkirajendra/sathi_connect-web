<?php

declare(strict_types=1);

namespace Tests\Unit\Matching;

use App\Services\Matching\GeoDistance;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class GeoDistanceTest extends TestCase
{
    private GeoDistance $geo;

    protected function setUp(): void
    {
        $this->geo = new GeoDistance;
    }

    public function test_known_reference_distances(): void
    {
        // Independent references with R = 6371 km.
        $this->assertEqualsWithDelta(343.56, $this->geo->haversineKm(51.5074, -0.1278, 48.8566, 2.3522), 0.5);   // London → Paris
        $this->assertEqualsWithDelta(111.195, $this->geo->haversineKm(0, 0, 1, 0), 0.001);                     // 1° of latitude
        $this->assertEqualsWithDelta(M_PI * 6371, $this->geo->haversineKm(0, 0, 0, 180), 0.001);              // antipodal (clamped)
        $this->assertSame(0.0, $this->geo->haversineKm(27.7061, 85.3150, 27.7061, 85.3150));                   // same point
    }

    public function test_kathmandu_catalog_pair_is_plausible_and_symmetric(): void
    {
        // Ratna Park → Koteshwor Chowk (approximate catalog coordinates): ≈ 4 km straight line.
        $d = $this->geo->haversineKm(27.706100, 85.315000, 27.678900, 85.349400);
        $this->assertEqualsWithDelta(4.5, $d, 0.5);
        $this->assertEqualsWithDelta($d, $this->geo->haversineKm(27.678900, 85.349400, 27.706100, 85.315000), 1e-9);
    }

    public function test_proximity_score(): void
    {
        $this->assertSame(1.0, $this->geo->proximityScore(0, 3));
        $this->assertEqualsWithDelta(0.5, $this->geo->proximityScore(1.5, 3), 1e-12);
        $this->assertSame(0.0, $this->geo->proximityScore(3, 3));
        $this->assertSame(0.0, $this->geo->proximityScore(10, 3));
    }

    public function test_invalid_inputs(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->geo->proximityScore(1, 0);
    }

    public function test_invalid_coordinates(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->geo->haversineKm(91, 0, 0, 0);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Matching;

use App\Services\Matching\TimeOverlap;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class TimeOverlapTest extends TestCase
{
    private const int H = 3600;

    private TimeOverlap $t;

    protected function setUp(): void
    {
        $this->t = new TimeOverlap;
    }

    public function test_half_open_overlap_boundaries(): void
    {
        $this->assertSame(0, $this->t->overlapSeconds(0, 10, 10, 20));   // touching
        $this->assertSame(5, $this->t->overlapSeconds(0, 10, 5, 20));    // partial
        $this->assertSame(4, $this->t->overlapSeconds(0, 10, 3, 7));     // contained
        $this->assertSame(0, $this->t->overlapSeconds(0, 10, 20, 30));   // disjoint
    }

    public function test_merge_sorts_and_joins_overlapping_and_touching(): void
    {
        $this->assertSame([[0, 30], [40, 50]], $this->t->merge([[40, 50], [10, 30], [0, 10], [5, 12]]));
        $this->assertSame(40, $this->t->totalSeconds([[0, 30], [20, 40]]));
    }

    public function test_time_jaccard(): void
    {
        // A = [0,4h), B = [2h,6h): intersection 2h, union 6h.
        $this->assertEqualsWithDelta(1 / 3, $this->t->jaccard([[0, 4 * self::H]], [[2 * self::H, 6 * self::H]]), 1e-12);
        $this->assertSame(1.0, $this->t->jaccard([[0, 10]], [[0, 10]]));
        $this->assertSame(0.0, $this->t->jaccard([[0, 10]], [[10, 20]]));
        $this->assertNull($this->t->jaccard([], [[0, 10]]), 'unknown availability is not a match');
        // Multi-interval sweep: A = [0,2)+[4,6), B = [1,5): ∩ = 1+1 = 2, ∪ = 4+4−2 = 6.
        $this->assertEqualsWithDelta(2 / 6, $this->t->jaccard([[0, 2], [4, 6]], [[1, 5]]), 1e-12);
    }

    public function test_coverage_of_fixed_activity(): void
    {
        // 30-minute overlap is a quarter of a two-hour activity (blueprint §19 A3).
        $this->assertSame(0.25, $this->t->coverage(0, 2 * self::H, [[90 * 60, 5 * self::H]]));
        $this->assertSame(1.0, $this->t->coverage(0, 2 * self::H, [[-self::H, 3 * self::H]]));
        $this->assertNull($this->t->coverage(0, 10, []));
    }

    public function test_pickup_proximity(): void
    {
        $this->assertSame(1.0, $this->t->proximity(50, 0, 100));    // midpoint
        $this->assertSame(0.5, $this->t->proximity(25, 0, 100));
        $this->assertSame(0.0, $this->t->proximity(0, 0, 100));     // window edge
        $this->assertSame(0.0, $this->t->proximity(101, 0, 100));   // outside
        $this->assertSame(1.0, $this->t->proximity(7, 7, 7));       // zero width: exact
        $this->assertSame(0.0, $this->t->proximity(8, 7, 7));
    }

    public function test_invalid_intervals_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->t->overlapSeconds(10, 10, 0, 5);
    }
}

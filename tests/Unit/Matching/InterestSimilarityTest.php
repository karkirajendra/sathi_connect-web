<?php

declare(strict_types=1);

namespace Tests\Unit\Matching;

use App\Services\Matching\InterestSimilarity;
use PHPUnit\Framework\TestCase;

final class InterestSimilarityTest extends TestCase
{
    private InterestSimilarity $j;

    protected function setUp(): void
    {
        $this->j = new InterestSimilarity;
    }

    public function test_blueprint_example_is_three_fifths(): void
    {
        // {hike, cycle, photo, football} vs {hike, cycle, photo, camp} = 3/5
        $this->assertSame(0.6, $this->j->jaccard(['hike', 'cycle', 'photo', 'football'], ['hike', 'cycle', 'photo', 'camp']));
    }

    public function test_identical_disjoint_and_symmetric(): void
    {
        $this->assertSame(1.0, $this->j->jaccard([1, 2, 3], [3, 2, 1]));
        $this->assertSame(0.0, $this->j->jaccard([1, 2], [3, 4]));
        $this->assertSame($this->j->jaccard([1, 2, 5], [2, 9]), $this->j->jaccard([2, 9], [1, 2, 5]));
    }

    public function test_empty_sets_are_unknown_not_perfect(): void
    {
        $this->assertNull($this->j->jaccard([], []));
        $this->assertSame(0.0, $this->j->jaccard([], [1]));
        $this->assertSame(0.0, $this->j->jaccard([1], []));
    }

    public function test_duplicates_are_ignored_and_shared_is_sorted(): void
    {
        $this->assertEqualsWithDelta(1 / 3, $this->j->jaccard([1, 1, 2, 2], [2, 3]), 1e-12); // {1,2} vs {2,3}
        $this->assertSame([2, 7], $this->j->shared([7, 2, 9], [2, 7, 7]));
    }
}

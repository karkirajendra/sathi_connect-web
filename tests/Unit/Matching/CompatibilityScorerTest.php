<?php

declare(strict_types=1);

namespace Tests\Unit\Matching;

use App\Services\Matching\CompatibilityScorer;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CompatibilityScorerTest extends TestCase
{
    private const array TRIP = ['interests' => 0.25, 'location' => 0.10, 'time' => 0.20, 'budget' => 0.20, 'experience' => 0.25];

    public function test_blueprint_hike_example_scores_94(): void
    {
        $result = (new CompatibilityScorer)->score(
            ['interests' => 0.8, 'location' => 0.9, 'time' => 1.0, 'budget' => 1.0, 'experience' => 1.0], self::TRIP, 1,
        );

        $this->assertEqualsWithDelta(94.0, $result->score, 1e-9);
        $this->assertSame(1.0, $result->knownCoverage);
        $this->assertSame(94.0, $result->toArray()['score']);
        $this->assertSame('preference match', $result->toArray()['label']);
    }

    public function test_unknown_features_are_neutral_and_reduce_coverage(): void
    {
        $result = (new CompatibilityScorer)->score(['interests' => 1.0, 'location' => null, 'time' => null, 'budget' => 1.0, 'experience' => 1.0], self::TRIP, 3);

        // 0.25 + 0.10·0.5 + 0.20·0.5 + 0.20 + 0.25 = 0.85
        $this->assertEqualsWithDelta(85.0, $result->score, 1e-9);
        $this->assertEqualsWithDelta(0.70, $result->knownCoverage, 1e-12);
        $this->assertNull($result->components['location']);
        $this->assertSame(3, $result->configurationVersion);
    }

    public function test_zero_weight_features_are_ignored(): void
    {
        $result = (new CompatibilityScorer)->score(['location' => 1.0, 'time' => 0.0, 'interests' => 0.2], ['location' => 0.4, 'time' => 0.6, 'interests' => 0.0], 1);

        $this->assertEqualsWithDelta(40.0, $result->score, 1e-9);
        $this->assertArrayNotHasKey('interests', $result->components);
    }

    public function test_score_bounds(): void
    {
        $scorer = new CompatibilityScorer;
        $this->assertSame(0.0, $scorer->score(array_fill_keys(array_keys(self::TRIP), 0.0), self::TRIP, 1)->score);
        $this->assertEqualsWithDelta(100.0, $scorer->score(array_fill_keys(array_keys(self::TRIP), 1.0), self::TRIP, 1)->score, 1e-9);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidWeights(): iterable
    {
        yield 'empty' => [[]];
        yield 'not summing to 1' => [['interests' => 0.5, 'time' => 0.4]];
        yield 'negative' => [['interests' => 1.2, 'time' => -0.2]];
        yield 'unsupported feature' => [['interests' => 0.5, 'safety' => 0.5]];
        yield 'non-numeric' => [['interests' => '1']];
    }

    #[DataProvider('invalidWeights')]
    public function test_invalid_configurations_are_rejected(array $weights): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CompatibilityScorer)->assertWeights($weights);
    }

    public function test_out_of_range_feature_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CompatibilityScorer)->score(['interests' => 1.5], ['interests' => 1.0], 1);
    }
}

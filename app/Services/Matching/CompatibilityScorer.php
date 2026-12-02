<?php

declare(strict_types=1);

namespace App\Services\Matching;

use App\DTOs\Matching\MatchResult;
use InvalidArgumentException;

/**
 * A5 — weighted multi-criteria score (blueprint §19):
 *   score = 100 × Σ wᵢ·fᵢ, with fᵢ ∈ [0,1].
 * Unknown optional features (null) use an explicit neutral value (0.5 by
 * configuration) and lower `known_coverage` = Σ known weights / Σ weights.
 * Zero-weight features do not contribute. Full precision internally; callers
 * display one decimal. O(k) for k features.
 */
final class CompatibilityScorer
{
    public const array FEATURES = ['interests', 'location', 'time', 'budget', 'experience', 'category_preference'];

    private const float TOLERANCE = 1e-6;

    /**
     * @param  array<string, float|null>  $features
     * @param  array<string, float>  $weights
     * @param  list<string>  $reasons
     */
    public function score(array $features, array $weights, int $version, array $reasons = [], float $neutral = 0.5): MatchResult
    {
        $this->assertWeights($weights);

        $score = 0.0;
        $known = 0.0;
        $total = 0.0;
        $components = [];

        foreach ($weights as $feature => $weight) {
            $value = $features[$feature] ?? null;
            if ($value !== null && ($value < 0 || $value > 1)) {
                throw new InvalidArgumentException("Feature {$feature} must be within [0, 1].");
            }
            if ($weight <= 0) {
                continue;
            }

            $components[$feature] = $value;
            $score += $weight * ($value ?? $neutral);
            $total += $weight;
            $known += $value === null ? 0 : $weight;
        }

        return new MatchResult(
            score: 100 * $score,
            knownCoverage: $total > 0 ? $known / $total : 0.0,
            configurationVersion: $version,
            components: $components,
            reasons: $reasons,
        );
    }

    /**
     * Configuration validation (also used by admin activation, Phase 7):
     * supported features only, non-negative, summing to 1 within tolerance.
     *
     * @param  array<string, mixed>  $weights
     */
    public function assertWeights(array $weights): void
    {
        if ($weights === []) {
            throw new InvalidArgumentException('At least one weight is required.');
        }

        foreach ($weights as $feature => $weight) {
            if (! in_array($feature, self::FEATURES, true)) {
                throw new InvalidArgumentException("Unsupported feature: {$feature}.");
            }
            if (! is_int($weight) && ! is_float($weight) || $weight < 0) {
                throw new InvalidArgumentException("Weight for {$feature} must be a non-negative number.");
            }
        }

        if (abs(array_sum($weights) - 1.0) > self::TOLERANCE) {
            throw new InvalidArgumentException('Weights must sum to 1.');
        }
    }
}

<?php

declare(strict_types=1);

namespace App\DTOs\Matching;

/** Explainable A5 outcome (blueprint §19.1). Not a probability or a safety signal. */
final readonly class MatchResult
{
    /**
     * @param  array<string, float|null>  $components  feature → value in [0,1], null = not provided
     * @param  list<string>  $reasons  coarse, privacy-safe explanations
     */
    public function __construct(
        public float $score,
        public float $knownCoverage,
        public int $configurationVersion,
        public array $components,
        public array $reasons,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'score' => round($this->score, 1),
            'known_coverage' => round($this->knownCoverage, 3),
            'limited_data' => $this->knownCoverage < 0.5,
            'configuration_version' => $this->configurationVersion,
            'reasons' => $this->reasons,
            'components' => array_map(static fn (?float $v) => $v === null ? null : round($v, 3), $this->components),
            'label' => 'preference match',
        ];
    }
}

<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Matching\MatchingMode;
use App\Models\Matching\MatchingSetting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Version-1 matching configurations (blueprint A5 table), one per mode, each
 * summing to 1. Ordered-route matching is a hard filter, not a weight.
 * Skips a mode that already has a version 1 (configurations are immutable).
 */
class MatchingSettingSeeder extends Seeder
{
    /** @return array<string, array{weights: array<string, float>, thresholds: array<string, int|float|bool>}> */
    public static function versionOne(): array
    {
        $common = ['candidate_limit' => 500, 'neutral_feature_value' => 0.5];

        return [
            MatchingMode::Friend->value => [
                'weights' => ['interests' => 0.50, 'location' => 0.20, 'time' => 0.20, 'category_preference' => 0.10],
                'thresholds' => $common + ['min_score' => 0],
            ],
            MatchingMode::Local->value => [
                'weights' => ['interests' => 0.20, 'location' => 0.40, 'time' => 0.40],
                'thresholds' => $common + ['min_score' => 0, 'radius_is_hard_limit' => true],
            ],
            MatchingMode::Trip->value => [
                'weights' => ['interests' => 0.25, 'location' => 0.10, 'time' => 0.20, 'budget' => 0.20, 'experience' => 0.25],
                'thresholds' => $common + ['min_score' => 0, 'radius_is_hard_limit' => false, 'trip_proximity_radius_km' => 25],
            ],
            MatchingMode::Ride->value => [
                'weights' => ['location' => 0.40, 'time' => 0.50, 'budget' => 0.10],
                'thresholds' => $common + ['min_score' => 0, 'route_is_hard_filter' => true],
            ],
        ];
    }

    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (self::versionOne() as $mode => $config) {
                if (MatchingSetting::query()->where('mode', $mode)->where('version', 1)->exists()) {
                    continue;
                }

                $hasActive = MatchingSetting::query()->where('mode', $mode)->where('is_active', true)->lockForUpdate()->exists();

                $setting = new MatchingSetting;
                $setting->forceFill([
                    'mode' => $mode,
                    'version' => 1,
                    'weights' => $config['weights'],
                    'thresholds' => $config['thresholds'],
                    'is_active' => ! $hasActive,
                    'activated_at' => $hasActive ? null : now(),
                ])->save();
            }
        });
    }
}

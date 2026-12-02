<?php

declare(strict_types=1);

namespace App\Services\Matching;

use App\Enums\Matching\MatchingMode;
use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\Matching\MatchingSetting;
use App\Services\Audit\AuditLogger;
use App\Support\Database\Tx;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Versioned matching configuration (blueprint §19 A5): weights come from the
 * database, never from the client. Versions are immutable; activation swaps
 * the active version per mode inside a locked transaction (the DB also
 * guarantees one active row per mode).
 */
final class MatchingConfigService
{
    public function __construct(
        private readonly CompatibilityScorer $scorer,
        private readonly AuditLogger $audit,
    ) {}

    public function active(MatchingMode $mode): MatchingSetting
    {
        $setting = MatchingSetting::query()->activeFor($mode)->first();

        if ($setting === null) {
            throw new ApiException('Recommendations are not configured yet.', 'MATCHING_NOT_CONFIGURED', Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return $setting;
    }

    /**
     * @param  array<string, float>  $weights
     * @param  array<string, mixed>  $thresholds
     */
    public function createVersion(MatchingMode $mode, array $weights, array $thresholds, ?AdminUser $admin): MatchingSetting
    {
        try {
            $this->scorer->assertWeights($weights);
        } catch (InvalidArgumentException $e) {
            throw ApiException::invalid('weights', $e->getMessage());
        }

        $limit = $thresholds['candidate_limit'] ?? 500;
        $neutral = $thresholds['neutral_feature_value'] ?? 0.5;
        if (! is_int($limit) || $limit < 10 || $limit > 2000 || ! is_numeric($neutral) || $neutral < 0 || $neutral > 1) {
            throw ApiException::invalid('thresholds', 'candidate_limit must be 10–2000 and neutral_feature_value within [0, 1].');
        }

        return Tx::run(function () use ($mode, $weights, $thresholds, $admin): MatchingSetting {
            $next = (int) MatchingSetting::query()->where('mode', $mode->value)->lockForUpdate()->max('version') + 1;

            $setting = new MatchingSetting;
            $setting->forceFill([
                'mode' => $mode, 'version' => $next, 'weights' => $weights, 'thresholds' => $thresholds,
                'is_active' => false, 'created_by_admin_user_id' => $admin?->id,
            ])->save();

            $this->audit->record('matching.version.created', $admin, $setting, ['mode' => $mode->value, 'version' => $next]);

            return $setting;
        });
    }

    public function activate(MatchingSetting $setting, ?AdminUser $admin): MatchingSetting
    {
        return Tx::run(function () use ($setting, $admin): MatchingSetting {
            $rows = MatchingSetting::query()->where('mode', $setting->mode->value)->lockForUpdate()->get();
            $target = $rows->firstWhere('id', $setting->id) ?? throw new ApiException('Resource not found.', 'NOT_FOUND', 404);

            $this->scorer->assertWeights($target->weights);

            foreach ($rows->where('is_active', true) as $current) {
                $current->forceFill(['is_active' => false])->save();
            }
            $target->forceFill(['is_active' => true, 'activated_at' => now()])->save();

            $this->audit->record('matching.version.activated', $admin, $target, ['mode' => $target->mode->value, 'version' => $target->version]);

            return $target;
        });
    }
}

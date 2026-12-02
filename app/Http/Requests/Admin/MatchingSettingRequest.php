<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\Matching\MatchingMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** New, inactive configuration version. Weight semantics are validated by CompatibilityScorer. */
final class MatchingSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'mode' => ['required', Rule::enum(MatchingMode::class)],
            'weights' => ['required', 'array', 'min:1'],
            'weights.*' => ['numeric', 'min:0', 'max:1'],
            'thresholds' => ['present', 'array'],
            'thresholds.candidate_limit' => ['sometimes', 'integer', 'between:10,2000'],
            'thresholds.neutral_feature_value' => ['sometimes', 'numeric', 'between:0,1'],
            'thresholds.radius_is_hard_limit' => ['sometimes', 'boolean'],
            'thresholds.trip_proximity_radius_km' => ['sometimes', 'numeric', 'between:1,100'],
            'thresholds.min_score' => ['sometimes', 'numeric', 'between:0,100'],
        ];
    }
}

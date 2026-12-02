<?php

declare(strict_types=1);

namespace App\Http\Requests\Safety;

use App\DTOs\Safety\ReportData;
use App\Enums\Safety\ReportReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $targets = ['reported_user_id', 'activity_id', 'message_id'];
        $rules = [
            'reason_code' => ['required', Rule::enum(ReportReason::class)],
            'details' => ['nullable', 'string', 'max:1000'],
        ];
        foreach ($targets as $t) {
            $others = implode(',', array_diff($targets, [$t]));
            $rules[$t] = ['nullable', 'integer', 'min:1', "required_without_all:{$others}", "prohibits:{$others}"];
        }

        return $rules;
    }

    public function toDto(): ReportData
    {
        return ReportData::fromArray($this->validated());
    }
}

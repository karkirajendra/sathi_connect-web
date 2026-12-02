<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Safety\Report;
use Illuminate\Foundation\Http\FormRequest;

/** Every moderation action needs a reason; it may be linked to a report case. */
final class ModerationReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'report_id' => ['nullable', 'integer', 'exists:reports,id'],
        ];
    }

    public function reason(): string
    {
        return trim((string) $this->validated('reason'));
    }

    public function report(): ?Report
    {
        $id = $this->validated('report_id');

        return $id !== null ? Report::query()->find((int) $id) : null;
    }
}

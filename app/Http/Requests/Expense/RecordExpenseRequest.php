<?php

declare(strict_types=1);

namespace App\Http\Requests\Expense;

use Illuminate\Foundation\Http\FormRequest;

/** Either custom `shares[]` or `participant_ids[]` for an equal split; explicit consent required. */
final class RecordExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:2', 'max:120'],
            'amount_minor' => ['required', 'integer', 'min:1', 'max:100000000'],
            'paid_by_user_id' => ['required', 'integer'],
            'shares' => ['required_without:participant_ids', 'prohibits:participant_ids', 'array', 'min:1'],
            'shares.*.user_id' => ['required', 'integer', 'distinct'],
            'shares.*.amount_minor' => ['required', 'integer', 'min:0'],
            'participant_ids' => ['required_without:shares', 'array', 'min:1'],
            'participant_ids.*' => ['integer', 'distinct'],
            'consent_confirmed' => ['accepted'],
        ];
    }

    /** @return array<int, int>|null */
    public function shares(): ?array
    {
        $rows = $this->validated('shares');

        return $rows === null ? null : collect($rows)->mapWithKeys(fn ($r) => [(int) $r['user_id'] => (int) $r['amount_minor']])->all();
    }
}

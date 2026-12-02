<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

/** POST /connections and /blocks: `target_user_id` (existence/visibility decided by the service). */
final class TargetUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['target_user_id' => ['required', 'integer', 'min:1']];
    }

    public function targetId(): int
    {
        return (int) $this->validated('target_user_id');
    }
}

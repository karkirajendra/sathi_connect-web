<?php

declare(strict_types=1);

namespace App\Http\Requests\Chat;

use App\DTOs\Chat\SendMessageData;
use Illuminate\Foundation\Http\FormRequest;

/** Plain text only (≤ 2000 characters); the client UUID makes retries idempotent. */
final class SendMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('body'))) {
            $this->merge(['body' => trim($this->input('body'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'client_message_id' => ['required', 'uuid'],
            'body' => ['required', 'string', 'min:1', 'max:2000'],
        ];
    }

    public function toDto(): SendMessageData
    {
        return SendMessageData::fromArray($this->validated());
    }
}

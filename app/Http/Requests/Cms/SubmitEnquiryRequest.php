<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Support\Validation\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Public contact form. `website` is a honeypot: real browsers leave it empty
 * (it is visually hidden); bots that fill it are rejected.
 */
final class SubmitEnquiryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:191'],
            'phone' => ['nullable', 'string', 'regex:'.PhoneNumber::REGEX],
            'subject' => ['required', 'string', 'min:3', 'max:200'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'website' => ['prohibited'],
        ];
    }

    /** @return array{name: string, email: string, phone: ?string, subject: string, message: string} */
    public function payload(): array
    {
        $v = $this->validated();

        return [
            'name' => trim($v['name']),
            'email' => mb_strtolower(trim($v['email'])),
            'phone' => filled($v['phone'] ?? null) ? PhoneNumber::normalize($v['phone']) : null,
            'subject' => trim($v['subject']),
            'message' => trim($v['message']),
        ];
    }
}

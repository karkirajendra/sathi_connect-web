<?php

declare(strict_types=1);

namespace App\Http\Requests\Identity;

use App\DTOs\Identity\IdentitySubmissionData;
use App\Enums\Identity\IdentityDocumentType;
use App\Support\Validation\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** POST /identity-verification (multipart). Images are re-encoded server-side; the client type is not trusted. */
final class IdentitySubmissionRequest extends FormRequest
{
    public const array RELATIONS = ['father', 'mother', 'spouse', 'sibling', 'child', 'relative', 'friend', 'guardian'];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $image = ['file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:6144'];
        $name = ['required', 'string', 'min:2', 'max:120'];

        return [
            'document_type' => ['required', Rule::enum(IdentityDocumentType::class)],
            'document_number' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Za-z0-9\/\-. ]+$/'],
            'issuing_district' => ['nullable', 'string', 'max:80'],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now()->subYears(18)->toDateString(), 'after:1900-01-01'],
            'father_name' => $name,
            'mother_name' => $name,
            'grandfather_name' => $name,
            'spouse_name' => ['nullable', 'string', 'min:2', 'max:120'],
            'emergency_contact_name' => $name,
            'emergency_contact_relation' => ['required', Rule::in(self::RELATIONS)],
            'emergency_contact_phone' => PhoneNumber::rules(),
            'mobile' => PhoneNumber::rules(),
            'document_front' => ['required', ...$image],
            'document_back' => [Rule::requiredIf(fn () => in_array($this->input('document_type'), ['citizenship', 'national_id', 'driving_licence'], true)), 'nullable', ...$image],
            'selfie' => ['required', ...$image],
            'consent' => ['accepted'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'date_of_birth.before_or_equal' => 'You must be 18 or older to use SathiConnect.',
            'mobile.regex' => 'Enter a Nepali mobile number, e.g. 98XXXXXXXX.',
            'emergency_contact_phone.regex' => 'Enter a Nepali mobile number, e.g. 98XXXXXXXX.',
            'document_number.regex' => 'Use letters, numbers, spaces, dots, dashes and slashes only.',
            'consent.accepted' => 'Please confirm the details are yours and agree to the review.',
            'document_back.required' => 'Upload the back of the document too.',
        ];
    }

    public function toDto(): IdentitySubmissionData
    {
        return IdentitySubmissionData::fromArray($this->validated(), [
            'document_front' => $this->file('document_front'),
            'document_back' => $this->file('document_back'),
            'selfie' => $this->file('selfie'),
        ]);
    }
}

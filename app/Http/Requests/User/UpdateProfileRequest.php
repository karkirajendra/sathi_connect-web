<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use App\DTOs\User\UpdateProfileData;
use App\Enums\Activity\ExperienceLevel;
use App\Support\Validation\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** PATCH /profile — no auth flags, email, activation or privacy fields here. */
final class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('mobile'))) {
            $this->merge(['mobile' => trim($this->input('mobile'))]);
        }
        if (is_string($this->input('username'))) {
            $this->merge(['username' => mb_strtolower(trim($this->input('username')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'first_name' => ['sometimes', 'required', 'string', 'max:80'],
            'middle_name' => ['sometimes', 'nullable', 'string', 'max:80'],
            'last_name' => ['sometimes', 'required', 'string', 'max:80'],
            'username' => ['sometimes', 'required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9_.]+$/',
                Rule::unique('users', 'username')->ignore($this->user()->getKey())],
            'mobile' => ['sometimes', ...PhoneNumber::rules()],
            'bio' => ['sometimes', 'nullable', 'string', 'max:500'],
            'location_id' => ['sometimes', 'nullable', 'integer', Rule::exists('locations', 'id')->where('is_active', true)],
            'timezone' => ['sometimes', 'required', 'timezone:all'],
            'experience_level' => ['sometimes', 'nullable', Rule::enum(ExperienceLevel::class)],
            'preferred_radius_km' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:50'],
            'budget_max_minor' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000'],
            'adult_confirmation' => ['sometimes', 'accepted'],
        ];
    }

    public function toDto(): UpdateProfileData
    {
        return UpdateProfileData::fromArray($this->validated());
    }
}

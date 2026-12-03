<?php

declare(strict_types=1);

namespace App\DTOs\User;

use App\Support\Validation\PhoneNumber;

/**
 * Partial profile update: only keys present in the request are applied
 * (`present` lists them), so PATCH never blanks omitted fields.
 */
final readonly class UpdateProfileData
{
    /**
     * @param  array<string, mixed>  $identity  users-table fields
     * @param  array<string, mixed>  $profile  profiles-table fields
     */
    public function __construct(
        public array $identity,
        public array $profile,
        public bool $confirmAdult,
    ) {}

    /** @param array<string, mixed> $data validated input */
    public static function fromArray(array $data): self
    {
        $identityKeys = ['first_name', 'middle_name', 'last_name', 'username', 'mobile'];
        if (array_key_exists('mobile', $data)) {
            $data['mobile'] = PhoneNumber::normalize((string) $data['mobile']);
        }
        $profileKeys = ['bio', 'location_id', 'timezone', 'experience_level', 'preferred_radius_km', 'budget_max_minor'];

        return new self(
            identity: array_intersect_key($data, array_flip($identityKeys)),
            profile: array_intersect_key($data, array_flip($profileKeys)),
            confirmAdult: (bool) ($data['adult_confirmation'] ?? false),
        );
    }
}

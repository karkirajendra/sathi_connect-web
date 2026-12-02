<?php

declare(strict_types=1);

namespace App\DTOs\Auth;

final readonly class RegisterUserData
{
    public function __construct(
        public string $firstName,
        public ?string $middleName,
        public string $lastName,
        public string $username,
        public string $email,
        #[\SensitiveParameter] public string $password,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            firstName: (string) $data['first_name'],
            middleName: filled($data['middle_name'] ?? null) ? (string) $data['middle_name'] : null,
            lastName: (string) $data['last_name'],
            username: (string) $data['username'],
            email: (string) $data['email'],
            password: (string) $data['password'],
        );
    }
}

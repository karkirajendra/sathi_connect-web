<?php

declare(strict_types=1);

namespace App\DTOs\Auth;

final readonly class ChangeEmailData
{
    public function __construct(
        public string $newEmail,
        #[\SensitiveParameter] public string $password,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(newEmail: (string) $data['email'], password: (string) $data['password']);
    }
}

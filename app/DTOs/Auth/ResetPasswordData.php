<?php

declare(strict_types=1);

namespace App\DTOs\Auth;

final readonly class ResetPasswordData
{
    public function __construct(
        public string $email,
        #[\SensitiveParameter] public string $token,
        #[\SensitiveParameter] public string $password,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(email: (string) $data['email'], token: (string) $data['token'], password: (string) $data['password']);
    }

    /** @return array<string, string> broker credential shape */
    public function credentials(): array
    {
        return [
            'email' => $this->email,
            'token' => $this->token,
            'password' => $this->password,
            'password_confirmation' => $this->password,
        ];
    }
}

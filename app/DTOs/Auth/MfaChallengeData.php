<?php

declare(strict_types=1);

namespace App\DTOs\Auth;

/** Exactly one of a TOTP code or a recovery code. */
final readonly class MfaChallengeData
{
    public function __construct(
        #[\SensitiveParameter] public ?string $code,
        #[\SensitiveParameter] public ?string $recoveryCode,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            code: filled($data['code'] ?? null) ? (string) $data['code'] : null,
            recoveryCode: filled($data['recovery_code'] ?? null) ? (string) $data['recovery_code'] : null,
        );
    }
}

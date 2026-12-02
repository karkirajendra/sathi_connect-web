<?php

declare(strict_types=1);

namespace App\DTOs\Chat;

final readonly class SendMessageData
{
    public function __construct(public string $clientMessageId, public string $body) {}

    /** @param array<string, mixed> $d */
    public static function fromArray(array $d): self
    {
        return new self(strtolower((string) $d['client_message_id']), (string) $d['body']);
    }
}

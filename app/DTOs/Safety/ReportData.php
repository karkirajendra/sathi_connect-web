<?php

declare(strict_types=1);

namespace App\DTOs\Safety;

use App\Enums\Safety\ReportReason;

/** Exactly one of the three targets is set (validated by the request and enforced by a DB CHECK). */
final readonly class ReportData
{
    public function __construct(
        public ?int $reportedUserId,
        public ?int $activityId,
        public ?int $messageId,
        public ReportReason $reason,
        public ?string $details,
    ) {}

    /** @param array<string, mixed> $d */
    public static function fromArray(array $d): self
    {
        $int = static fn (string $k): ?int => isset($d[$k]) ? (int) $d[$k] : null;

        return new self($int('reported_user_id'), $int('activity_id'), $int('message_id'), ReportReason::from($d['reason_code']),
            filled($d['details'] ?? null) ? trim((string) $d['details']) : null);
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Models\AdminUser\AdminUser;
use App\Models\Audit\AuditLog;
use App\Models\User\User;
use App\Support\Http\RequestId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Writes append-only audit events with a typed actor (blueprint §4.3).
 * `safe_changes` passes through a deny-list redactor: credentials, tokens,
 * codes, secrets and message bodies are never stored even if a caller passes
 * them by mistake. Events are written after the surrounding transaction
 * commits, so a rolled-back action leaves no audit row.
 */
final class AuditLogger
{
    private const string REDACT_PATTERN = '/pass(word)?|token|secret|code|recovery|otp|body|remember/i';

    /** @param array<string, mixed> $safeChanges */
    public function record(string $action, User|AdminUser|null $actor = null, ?Model $subject = null, array $safeChanges = []): void
    {
        $request = request();

        $row = [
            'actor_user_id' => $actor instanceof User ? $actor->getKey() : null,
            'actor_admin_user_id' => $actor instanceof AdminUser ? $actor->getKey() : null,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'safe_changes' => $this->redact($safeChanges) ?: null,
            'request_id' => RequestId::of($request),
            'ip_address' => $request?->ip(),
            'occurred_at' => now(),
        ];

        DB::afterCommit(static fn () => AuditLog::query()->create($row));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function redact(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            if (preg_match(self::REDACT_PATTERN, (string) $key) === 1) {
                continue;
            }
            $clean[$key] = is_array($value) ? $this->redact($value) : $value;
        }

        return $clean;
    }
}

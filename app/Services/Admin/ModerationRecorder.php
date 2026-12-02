<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\Safety\ModerationActionType;
use App\Models\Activity\Activity;
use App\Models\AdminUser\AdminUser;
use App\Models\Safety\ModerationAction;
use App\Models\Safety\Report;
use App\Models\Safety\Review;
use App\Models\User\User;
use App\Services\Audit\AuditLogger;

/** Append-only moderation history (exactly one target) + matching audit event. */
final class ModerationRecorder
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function record(
        AdminUser $admin,
        ModerationActionType $action,
        User|Activity|Review $target,
        string $reason,
        ?string $previous,
        ?string $new,
        ?Report $report = null,
    ): ModerationAction {
        $row = ModerationAction::query()->forceCreate([
            'report_id' => $report?->id,
            'admin_user_id' => $admin->id,
            'target_user_id' => $target instanceof User ? $target->id : null,
            'target_activity_id' => $target instanceof Activity ? $target->id : null,
            'target_review_id' => $target instanceof Review ? $target->id : null,
            'action' => $action,
            'reason' => $reason,
            'previous_state' => $previous,
            'new_state' => $new,
            'occurred_at' => now(),
        ]);

        $this->audit->record('moderation.'.$action->value, $admin, $target, ['report_id' => $report?->id, 'reason' => $reason]);

        return $row;
    }
}

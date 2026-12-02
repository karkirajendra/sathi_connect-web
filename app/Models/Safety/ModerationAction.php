<?php

declare(strict_types=1);

namespace App\Models\Safety;

use App\Enums\Safety\ModerationActionType;
use App\Models\Activity\Activity;
use App\Models\AdminUser\AdminUser;
use App\Models\Concerns\AppendOnly;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only record of an admin action against exactly one target. */
class ModerationAction extends Model
{
    use AppendOnly;

    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'action' => ModerationActionType::class,
            'occurred_at' => 'datetime',
        ];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'admin_user_id');
    }

    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    public function targetActivity(): BelongsTo
    {
        return $this->belongsTo(Activity::class, 'target_activity_id');
    }

    public function targetReview(): BelongsTo
    {
        return $this->belongsTo(Review::class, 'target_review_id');
    }
}

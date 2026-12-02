<?php

declare(strict_types=1);

namespace App\Models\Safety;

use App\Enums\Safety\ReportReason;
use App\Enums\Safety\ReportStatus;
use App\Models\Activity\Activity;
use App\Models\AdminUser\AdminUser;
use App\Models\Chat\Message;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Private case with exactly one target (user, activity or message). The
 * reported user never sees the reporter identity or details.
 */
class Report extends Model
{
    protected $fillable = ['reason_code', 'details'];

    protected function casts(): array
    {
        return [
            'reason_code' => ReportReason::class,
            'status' => ReportStatus::class,
            'resolved_at' => 'datetime',
        ];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }

    public function reportedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_user_id');
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function assignedAdmin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'assigned_admin_user_id');
    }

    public function moderationActions(): HasMany
    {
        return $this->hasMany(ModerationAction::class);
    }
}

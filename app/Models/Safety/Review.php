<?php

declare(strict_types=1);

namespace App\Models\Safety;

use App\Enums\Safety\ReviewStatus;
use App\Models\Activity\Activity;
use App\Models\AdminUser\AdminUser;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Participant feedback. Not a safety or trust signal: never used for
 * eligibility or "safe user" labels.
 */
class Review extends Model
{
    protected $fillable = ['rating', 'comment'];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'status' => ReviewStatus::class,
        ];
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_user_id');
    }

    public function reviewee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewee_user_id');
    }

    public function moderatedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'moderated_by_admin_user_id');
    }
}

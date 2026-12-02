<?php

declare(strict_types=1);

namespace App\Models\Activity;

use App\Enums\Activity\MemberRole;
use App\Enums\Activity\MemberStatus;
use App\Models\User\User;
use Database\Factories\Activity\ActivityMemberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Group membership (also mirrors confirmed ride passengers for chat).
 * `host_activity_id` is a DB-generated column guaranteeing one host per
 * activity; it is read-only.
 */
class ActivityMember extends Model
{
    /** @use HasFactory<ActivityMemberFactory> */
    use HasFactory;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'role' => MemberRole::class,
            'status' => MemberStatus::class,
            'joined_at' => 'datetime',
            'left_at' => 'datetime',
        ];
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

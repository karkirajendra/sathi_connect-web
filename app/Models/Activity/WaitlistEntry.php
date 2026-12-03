<?php

declare(strict_types=1);

namespace App\Models\Activity;

use App\Models\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A member's place in line for a full plan or ride. */
final class WaitlistEntry extends Model
{
    protected $table = 'activity_waitlist';

    protected $fillable = ['activity_id', 'user_id'];

    protected function casts(): array
    {
        return ['notified_at' => 'datetime'];
    }

    /** @return BelongsTo<Activity, $this> */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

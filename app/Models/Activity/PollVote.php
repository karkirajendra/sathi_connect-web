<?php

declare(strict_types=1);

namespace App\Models\Activity;

use App\Models\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PollVote extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'activity_poll_votes';

    protected $fillable = ['poll_id', 'option_id', 'user_id'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

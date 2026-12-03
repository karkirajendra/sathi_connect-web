<?php

declare(strict_types=1);

namespace App\Models\Activity;

use App\Models\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A photo a member shared after a plan. Files live on the private disk. */
final class ActivityPhoto extends Model
{
    protected $fillable = ['activity_id', 'user_id', 'path', 'thumb_path', 'width', 'height', 'caption'];

    protected $hidden = ['path', 'thumb_path'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

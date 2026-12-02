<?php

declare(strict_types=1);

namespace App\Models\Social;

use App\Models\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Directional block; the row is deleted on unblock (audit log keeps history). */
class Block extends Model
{
    protected $guarded = ['*'];

    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocker_user_id');
    }

    public function blocked(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_user_id');
    }

    /** Either direction: used for discovery exclusion and contact denial. @param Builder<self> $query */
    public function scopeBetween(Builder $query, int $a, int $b): void
    {
        $query->where(static fn (Builder $q) => $q
            ->where(static fn (Builder $x) => $x->where('blocker_user_id', $a)->where('blocked_user_id', $b))
            ->orWhere(static fn (Builder $x) => $x->where('blocker_user_id', $b)->where('blocked_user_id', $a)));
    }
}

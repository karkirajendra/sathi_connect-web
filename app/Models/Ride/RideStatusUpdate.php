<?php

declare(strict_types=1);

namespace App\Models\Ride;

use App\Models\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A one-tap trip update. Holds a status only — never a location. */
final class RideStatusUpdate extends Model
{
    public const null UPDATED_AT = null;

    protected $fillable = ['ride_id', 'user_id', 'status', 'delay_minutes', 'ride_stop_id'];

    protected function casts(): array
    {
        return ['delay_minutes' => 'integer', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<RideStop, $this> */
    public function stop(): BelongsTo
    {
        return $this->belongsTo(RideStop::class, 'ride_stop_id');
    }
}

<?php

declare(strict_types=1);

namespace App\Models\Ride;

use App\Models\Catalog\Location;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A member's saved route: "tell me when a ride from here to there is published". */
final class RideAlert extends Model
{
    public const int MAX_PER_USER = 10;

    public const int LIFETIME_DAYS = 30;

    protected $fillable = ['user_id', 'pickup_location_id', 'dropoff_location_id', 'radius_km', 'seats', 'expires_at'];

    protected function casts(): array
    {
        return [
            'radius_km' => 'float',
            'seats' => 'integer',
            'match_count' => 'integer',
            'expires_at' => 'datetime',
            'last_notified_at' => 'datetime',
        ];
    }

    /** @param Builder<self> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('expires_at', '>', now());
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function pickupLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'pickup_location_id');
    }

    /** @return BelongsTo<Location, $this> */
    public function dropoffLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'dropoff_location_id');
    }
}

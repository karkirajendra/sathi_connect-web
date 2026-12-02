<?php

declare(strict_types=1);

namespace App\Models\Ride;

use App\Enums\Ride\ReservationStatus;
use App\Models\Activity\JoinRequest;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One full-ride seat per passenger. Created and transitioned only by
 * ReservationService inside the activity/ride lock; never mass assigned.
 */
class RideReservation extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => ReservationStatus::class,
            'requested_pickup_from' => 'datetime',
            'requested_pickup_to' => 'datetime',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }

    public function joinRequest(): BelongsTo
    {
        return $this->belongsTo(JoinRequest::class);
    }

    public function passenger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'passenger_user_id');
    }

    public function pickupStop(): BelongsTo
    {
        return $this->belongsTo(RideStop::class, 'pickup_ride_stop_id');
    }

    public function dropoffStop(): BelongsTo
    {
        return $this->belongsTo(RideStop::class, 'dropoff_ride_stop_id');
    }
}

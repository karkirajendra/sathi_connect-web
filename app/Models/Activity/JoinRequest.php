<?php

declare(strict_types=1);

namespace App\Models\Activity;

use App\Enums\Activity\JoinRequestStatus;
use App\Models\Ride\RideReservation;
use App\Models\User\User;
use Database\Factories\Activity\JoinRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** One row per (activity, requester); resubmission resets this row. */
class JoinRequest extends Model
{
    /** @use HasFactory<JoinRequestFactory> */
    use HasFactory;

    protected $fillable = ['message'];

    protected function casts(): array
    {
        return [
            'status' => JoinRequestStatus::class,
            'decided_at' => 'datetime',
        ];
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_user_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_user_id');
    }

    public function rideReservation(): HasOne
    {
        return $this->hasOne(RideReservation::class);
    }
}

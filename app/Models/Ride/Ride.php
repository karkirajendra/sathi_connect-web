<?php

declare(strict_types=1);

namespace App\Models\Ride;

use App\Enums\Ride\Luggage;
use App\Enums\Ride\ReservationStatus;
use App\Enums\Ride\VehicleType;
use App\Models\Activity\Activity;
use Database\Factories\Ride\RideFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Planned carpool extension (1:1) of a ride-category activity. Seat
 * occupancy = count of confirmed reservations; activity capacity =
 * passenger_seats + 1 (driver).
 */
class Ride extends Model
{
    /** @use HasFactory<RideFactory> */
    use HasFactory;

    /** Options a driver can change after posting (route and seats have their own rules). */
    public const array OPTIONS = ['instant_booking', 'vehicle_model', 'vehicle_colour', 'plate_suffix', 'smoking_allowed', 'pets_allowed', 'luggage', 'quiet_ride'];

    protected $fillable = ['vehicle_type', 'passenger_seats', 'contribution_minor', 'notes', 'instant_booking', 'vehicle_model', 'vehicle_colour', 'plate_suffix', 'smoking_allowed', 'pets_allowed', 'luggage', 'quiet_ride'];

    protected function casts(): array
    {
        return [
            'vehicle_type' => VehicleType::class,
            'passenger_seats' => 'integer',
            'contribution_minor' => 'integer',
            'instant_booking' => 'boolean',
            'smoking_allowed' => 'boolean',
            'pets_allowed' => 'boolean',
            'quiet_ride' => 'boolean',
            'luggage' => Luggage::class,
        ];
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function stops(): HasMany
    {
        return $this->hasMany(RideStop::class)->orderBy('position');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(RideReservation::class);
    }

    public function confirmedReservations(): HasMany
    {
        return $this->reservations()->where('status', ReservationStatus::Confirmed->value);
    }
}

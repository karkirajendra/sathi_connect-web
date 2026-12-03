<?php

declare(strict_types=1);

namespace App\Models\Ride;

use App\Models\Activity\Activity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A repeating ride: the template + which weekdays, between which dates. */
final class RideSeries extends Model
{
    protected $table = 'ride_series';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'stops' => 'array',
            'weekdays' => 'integer',
            'passenger_seats' => 'integer',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'generated_until' => 'immutable_date',
        ];
    }

    /** @return list<int> ISO weekdays (1 = Monday … 7 = Sunday) */
    public function weekdayList(): array
    {
        return array_values(array_filter(range(1, 7), fn (int $d): bool => ($this->weekdays & (1 << ($d - 1))) !== 0));
    }

    /** @param list<int> $days */
    public static function maskFor(array $days): int
    {
        return array_reduce($days, static fn (int $mask, int $d): int => $mask | (1 << ($d - 1)), 0);
    }

    /** @return HasMany<Activity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class, 'ride_series_id');
    }
}

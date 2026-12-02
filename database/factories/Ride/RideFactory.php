<?php

declare(strict_types=1);

namespace Database\Factories\Ride;

use App\Enums\Catalog\CategoryKind;
use App\Enums\Ride\VehicleType;
use App\Models\Activity\Activity;
use App\Models\Catalog\Location;
use App\Models\Ride\Ride;
use App\Models\Ride\RideStop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Ride for a ride-category activity. Use withRoute() to create ordered stops.
 *
 * @extends Factory<Ride>
 */
class RideFactory extends Factory
{
    protected $model = Ride::class;

    public function definition(): array
    {
        return [
            'activity_id' => Activity::factory()->ofKind(CategoryKind::Ride)->state(['capacity' => 3]),
            'vehicle_type' => VehicleType::Car,
            'passenger_seats' => 2,
            'contribution_minor' => 0,
            'notes' => null,
        ];
    }

    /**
     * Ordered stops at positions 0..n-1, `minutesApart` minutes apart from
     * the activity start.
     *
     * @param  list<Location|int>  $locations
     */
    public function withRoute(array $locations, int $minutesApart = 10): static
    {
        return $this->afterCreating(function (Ride $ride) use ($locations, $minutesApart): void {
            $start = $ride->activity()->value('starts_at');

            foreach (array_values($locations) as $position => $location) {
                RideStop::query()->forceCreate([
                    'ride_id' => $ride->id,
                    'location_id' => $location instanceof Location ? $location->id : $location,
                    'position' => $position,
                    'estimated_at' => now()->parse($start)->addMinutes($position * $minutesApart),
                ]);
            }
        });
    }
}

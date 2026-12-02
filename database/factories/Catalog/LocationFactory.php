<?php

declare(strict_types=1);

namespace Database\Factories\Catalog;

use App\Models\Catalog\Location;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Random public point inside the Kathmandu Valley bounding box (tests only;
 * real catalog rows come from CatalogSeeder).
 *
 * @extends Factory<Location>
 */
class LocationFactory extends Factory
{
    protected $model = Location::class;

    public function definition(): array
    {
        $name = 'Test Point '.fake()->unique()->numerify('####');

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'district' => fake()->randomElement(['Kathmandu', 'Lalitpur', 'Bhaktapur']),
            'latitude' => fake()->randomFloat(6, 27.60, 27.78),
            'longitude' => fake()->randomFloat(6, 85.25, 85.45),
            'is_active' => true,
        ];
    }

    public function archived(): static
    {
        return $this->state(['is_active' => false]);
    }
}

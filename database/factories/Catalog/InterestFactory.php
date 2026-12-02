<?php

declare(strict_types=1);

namespace Database\Factories\Catalog;

use App\Models\Catalog\Interest;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Interest>
 */
class InterestFactory extends Factory
{
    protected $model = Interest::class;

    public function definition(): array
    {
        $name = 'Interest '.fake()->unique()->lexify('??????');

        return ['name' => $name, 'slug' => Str::slug($name), 'is_active' => true];
    }
}

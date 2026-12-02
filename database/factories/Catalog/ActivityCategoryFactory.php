<?php

declare(strict_types=1);

namespace Database\Factories\Catalog;

use App\Enums\Catalog\CategoryKind;
use App\Models\Catalog\ActivityCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ActivityCategory>
 */
class ActivityCategoryFactory extends Factory
{
    protected $model = ActivityCategory::class;

    public function definition(): array
    {
        $name = 'Category '.fake()->unique()->lexify('??????');

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'kind' => CategoryKind::Local,
            'is_active' => true,
        ];
    }

    public function kind(CategoryKind $kind): static
    {
        return $this->state(['kind' => $kind]);
    }
}

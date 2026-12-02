<?php

declare(strict_types=1);

namespace Database\Factories\Rbac;

use App\Models\Rbac\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    protected $model = Role::class;

    public function definition(): array
    {
        return [
            'name' => 'role_'.fake()->unique()->lexify('????????'),
            'description' => 'Test role',
            'is_system' => false,
            'is_active' => true,
        ];
    }

    public function archived(): static
    {
        return $this->state(['is_active' => false]);
    }
}

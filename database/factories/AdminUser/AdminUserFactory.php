<?php

declare(strict_types=1);

namespace Database\Factories\AdminUser;

use App\Models\AdminUser\AdminUser;
use Database\Factories\Concerns\FictionalNepaliNames;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * TEST fixtures only. Real administrators are provisioned by the protected
 * CLI / invitation flow (Phase 2); seeders never create admin passwords.
 *
 * @extends Factory<AdminUser>
 */
class AdminUserFactory extends Factory
{
    protected $model = AdminUser::class;

    protected static ?string $password = null;

    public function definition(): array
    {
        $first = fake()->randomElement(FictionalNepaliNames::FIRST);
        $last = fake()->randomElement(FictionalNepaliNames::LAST);
        $handle = 'staff.'.Str::lower(Str::ascii($first)).'.'.fake()->unique()->numberBetween(100, 99999);

        return [
            'first_name' => $first,
            'last_name' => $last,
            'username' => str_replace('.', '_', $handle),
            'email' => $handle.'@staff.example.test',
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'is_active' => true,
            'is_mfa_enabled' => false,
            'auth_version' => 1,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}

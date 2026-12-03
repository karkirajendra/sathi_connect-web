<?php

declare(strict_types=1);

namespace Database\Factories\User;

use App\Models\User\Profile;
use App\Models\User\User;
use Database\Factories\Concerns\FictionalNepaliNames;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password = null;

    public function definition(): array
    {
        $first = fake()->randomElement(FictionalNepaliNames::FIRST);
        $last = fake()->randomElement(FictionalNepaliNames::LAST);
        $handle = Str::lower(Str::ascii($first.'.'.$last)).'.'.fake()->unique()->numberBetween(100, 99999);

        return [
            'first_name' => $first,
            'middle_name' => null,
            'last_name' => $last,
            'username' => str_replace('.', '_', $handle),
            'email' => $handle.'@example.test',
            'email_verified_at' => now(),
            'identity_verified_at' => now(),
            'mobile' => '+97798'.fake()->numerify('########'),
            'password' => static::$password ??= Hash::make('password'),
            'is_active' => true,
            'is_mfa_enabled' => false,
            'password_changed_at' => now(),
            'auth_version' => 1,
            'remember_token' => null,
        ];
    }

    /** Registration always creates a profile; fixtures mirror that. */
    public function configure(): static
    {
        return $this->afterCreating(function (User $user): void {
            if (! $user->profile()->exists()) {
                Profile::factory()->for($user)->create();
            }
        });
    }

    public function unverified(): static
    {
        return $this->state(['email_verified_at' => null]);
    }

    /** Signed up but identity documents not (yet) approved by staff. */
    public function identityUnverified(): static
    {
        return $this->state(['identity_verified_at' => null]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    /** Use instead of the default profile (e.g. discoverable or not adult-confirmed). */
    public function withProfile(ProfileFactory $profile): static
    {
        return $this->has($profile, 'profile');
    }
}

<?php

declare(strict_types=1);

namespace Database\Factories\Social;

use App\Enums\Social\ConnectionStatus;
use App\Models\Social\Connection;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Prefer between() so the canonical low/high ordering is always respected.
 *
 * @extends Factory<Connection>
 */
class ConnectionFactory extends Factory
{
    protected $model = Connection::class;

    public function definition(): array
    {
        return [
            'status' => ConnectionStatus::Pending,
            'responded_at' => null,
        ];
    }

    public function between(User $requester, User $recipient): static
    {
        [$low, $high] = Connection::canonicalPair((int) $requester->id, (int) $recipient->id);

        return $this->state([
            'user_low_id' => $low,
            'user_high_id' => $high,
            'requested_by_user_id' => $requester->id,
        ]);
    }

    public function accepted(): static
    {
        return $this->state(['status' => ConnectionStatus::Accepted, 'responded_at' => now()]);
    }
}

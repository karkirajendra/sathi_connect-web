<?php

declare(strict_types=1);

namespace App\Models\Social;

use App\Enums\Social\ConnectionStatus;
use App\Models\Chat\Conversation;
use App\Models\User\User;
use Database\Factories\Social\ConnectionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use InvalidArgumentException;

/**
 * Mutual connection stored as a canonical pair (user_low_id < user_high_id);
 * `requested_by_user_id` records who initiated. Never mass assigned.
 */
class Connection extends Model
{
    /** @use HasFactory<ConnectionFactory> */
    use HasFactory;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => ConnectionStatus::class,
            'responded_at' => 'datetime',
        ];
    }

    /**
     * @return array{0: int, 1: int} [low, high]
     */
    public static function canonicalPair(int $a, int $b): array
    {
        if ($a === $b) {
            throw new InvalidArgumentException('A user cannot connect with themselves.');
        }

        return $a < $b ? [$a, $b] : [$b, $a];
    }

    public function userLow(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_low_id');
    }

    public function userHigh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_high_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function conversation(): HasOne
    {
        return $this->hasOne(Conversation::class);
    }

    public function otherUserId(int $userId): int
    {
        return match ($userId) {
            (int) $this->user_low_id => (int) $this->user_high_id,
            (int) $this->user_high_id => (int) $this->user_low_id,
            default => throw new InvalidArgumentException('User is not an endpoint of this connection.'),
        };
    }

    /** @param Builder<self> $query */
    public function scopeInvolving(Builder $query, int $userId): void
    {
        $query->where(static fn (Builder $q) => $q->where('user_low_id', $userId)->orWhere('user_high_id', $userId));
    }

    /** @param Builder<self> $query */
    public function scopeBetween(Builder $query, int $a, int $b): void
    {
        [$low, $high] = self::canonicalPair($a, $b);
        $query->where('user_low_id', $low)->where('user_high_id', $high);
    }
}

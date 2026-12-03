<?php

declare(strict_types=1);

namespace App\Services\Social;

use App\Models\User\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may take part in social features: active, not deleted (model scope),
 * email verified, 18+ confirmed and identity approved by staff (owner
 * decision 2026-12-03). Staff review lowers risk; it is not a safety guarantee.
 */
final class UserEligibility
{
    public static function canParticipate(User $user): bool
    {
        return $user->is_active
            && ! $user->trashed()
            && $user->hasVerifiedEmail()
            && $user->identity_verified_at !== null
            && $user->profile()->whereNotNull('adult_confirmed_at')->exists();
    }

    /** @param Builder<User> $query */
    public static function scope(Builder $query): void
    {
        $query->where('users.is_active', true)
            ->whereNotNull('users.email_verified_at')
            ->whereNotNull('users.identity_verified_at')
            ->whereHas('profile', fn (Builder $p) => $p->whereNotNull('adult_confirmed_at'));
    }
}

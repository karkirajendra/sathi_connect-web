<?php

declare(strict_types=1);

namespace App\Services\Social;

use App\Models\User\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may take part in social features: active, not deleted (model scope),
 * email verified and 18+ confirmed. Verification is not identity proof.
 */
final class UserEligibility
{
    public static function canParticipate(User $user): bool
    {
        return $user->is_active
            && ! $user->trashed()
            && $user->hasVerifiedEmail()
            && $user->profile()->whereNotNull('adult_confirmed_at')->exists();
    }

    /** @param Builder<User> $query */
    public static function scope(Builder $query): void
    {
        $query->where('users.is_active', true)
            ->whereNotNull('users.email_verified_at')
            ->whereHas('profile', fn (Builder $p) => $p->whereNotNull('adult_confirmed_at'));
    }
}

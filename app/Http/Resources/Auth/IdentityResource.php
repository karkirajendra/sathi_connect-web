<?php

declare(strict_types=1);

namespace App\Http\Resources\Auth;

use App\Models\AdminUser\AdminUser;
use App\Models\User\User;
use Illuminate\Http\Resources\Json\JsonResource;

final class IdentityResource
{
    public static function for(User|AdminUser $identity): JsonResource
    {
        return $identity instanceof AdminUser
            ? new AdminIdentityResource($identity)
            : new UserIdentityResource($identity->loadMissing('profile'));
    }
}

<?php

declare(strict_types=1);

use App\Models\User\User;
use Illuminate\Support\Facades\Broadcast;

/*
 * One private channel per PUBLIC user (blueprint §20.1). Events on it carry
 * only IDs and a type; clients fetch content over authorised HTTP. Admins
 * (different guard and class) can never subscribe, even with the same numeric ID.
 */
Broadcast::channel('user.{id}', function ($user, int $id): bool {
    return $user instanceof User
        && $user->is_active
        && ! $user->trashed()
        && (int) $user->id === $id;
}, ['guards' => ['web']]);

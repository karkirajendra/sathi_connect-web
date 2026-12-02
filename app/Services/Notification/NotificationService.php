<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\User\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Notifications\DatabaseNotification;
use Symfony\Component\HttpFoundation\Response;

/** Own notifications only — always queried through the identity's own morph relation. */
final class NotificationService
{
    public function list(User|AdminUser $identity, ?string $filter, int $perPage): LengthAwarePaginator
    {
        return $identity->notifications()
            ->when($filter === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->when($filter === 'read', fn ($q) => $q->whereNotNull('read_at'))
            ->paginate($perPage)->withQueryString();
    }

    public function markRead(User|AdminUser $identity, string $id): DatabaseNotification
    {
        $notification = $identity->notifications()->whereKey($id)->first()
            ?? throw new ApiException('Resource not found.', 'NOT_FOUND', Response::HTTP_NOT_FOUND);
        $notification->markAsRead();

        return $notification;
    }

    public function markAllRead(User|AdminUser $identity): int
    {
        return $identity->unreadNotifications()->update(['read_at' => now()]);
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Push;

use App\Models\Push\PushSubscription;

/** Delivers an encrypted payload to browser push services. */
interface PushSender
{
    public function enabled(): bool;

    /**
     * @param  iterable<PushSubscription>  $subscriptions
     * @param  array<string, mixed>  $payload
     * @return list<int> ids of subscriptions the push service reported as gone (expired or revoked)
     */
    public function send(iterable $subscriptions, array $payload): array;
}

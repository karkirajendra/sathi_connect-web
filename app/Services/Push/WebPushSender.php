<?php

declare(strict_types=1);

namespace App\Services\Push;

use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/** minishlink/web-push implementation, signed with the VAPID keys from config/services.php. */
final class WebPushSender implements PushSender
{
    public function enabled(): bool
    {
        return filled(config('services.webpush.public_key')) && filled(config('services.webpush.private_key'));
    }

    public function send(iterable $subscriptions, array $payload): array
    {
        if (! $this->enabled()) {
            return [];
        }

        $webPush = new WebPush([
            'VAPID' => [
                'subject' => (string) config('services.webpush.subject'),
                'publicKey' => (string) config('services.webpush.public_key'),
                'privateKey' => (string) config('services.webpush.private_key'),
            ],
        ], ['TTL' => (int) config('services.webpush.ttl', 3600), 'urgency' => 'normal', 'topic' => substr((string) ($payload['tag'] ?? ''), 0, 32) ?: null]);

        $byEndpoint = [];
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        foreach ($subscriptions as $subscription) {
            $byEndpoint[$subscription->endpoint] = (int) $subscription->id;
            $webPush->queueNotification(Subscription::create([
                'endpoint' => $subscription->endpoint,
                'publicKey' => $subscription->public_key,
                'authToken' => $subscription->auth_token,
                'contentEncoding' => $subscription->content_encoding,
            ]), $body);
        }

        $gone = [];
        foreach ($webPush->flush() as $report) {
            $id = $byEndpoint[$report->getEndpoint()] ?? null;
            if ($report->isSuccess() || $id === null) {
                continue;
            }
            if ($report->isSubscriptionExpired()) {
                $gone[] = $id;
            } else {
                // Reason only: never the endpoint or keys (capability secrets).
                Log::warning('Web push delivery failed.', ['subscription_id' => $id, 'status' => $report->getResponse()?->getStatusCode()]);
            }
        }

        return $gone;
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\Push;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A browser's PushSubscription.toJSON(). The server later POSTs to the
 * endpoint, so only HTTPS endpoints at the browsers' own push services are
 * accepted — never an arbitrary or internal address (no SSRF).
 */
final class StorePushSubscriptionRequest extends FormRequest
{
    /** Push services of Chrome/Edge (FCM), Firefox, Safari and Windows. */
    public const array ALLOWED_HOSTS = [
        'fcm.googleapis.com',
        'android.googleapis.com',
        '*.push.services.mozilla.com',
        'updates.push.services.mozilla.com',
        'web.push.apple.com',
        '*.push.apple.com',
        '*.notify.windows.com',
    ];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'endpoint' => ['required', 'string', 'max:2048', 'url:https', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! self::allowedEndpoint($value)) {
                    $fail('This browser push service is not supported.');
                }
            }],
            'keys' => ['required', 'array'],
            'keys.p256dh' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_\-+\/=]+$/'],
            'keys.auth' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_\-+\/=]+$/'],
            'content_encoding' => ['nullable', 'string', 'in:aes128gcm,aesgcm'],
        ];
    }

    public static function allowedEndpoint(string $endpoint): bool
    {
        $parts = parse_url($endpoint);
        if (($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return false;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        foreach (self::ALLOWED_HOSTS as $allowed) {
            if ($host === $allowed || (str_starts_with($allowed, '*.') && str_ends_with($host, substr($allowed, 1)))) {
                return true;
            }
        }

        return false;
    }

    /** @return array{endpoint: string, public_key: string, auth_token: string, content_encoding: string|null} */
    public function subscription(): array
    {
        return [
            'endpoint' => (string) $this->validated('endpoint'),
            'public_key' => (string) $this->validated('keys.p256dh'),
            'auth_token' => (string) $this->validated('keys.auth'),
            'content_encoding' => $this->validated('content_encoding'),
        ];
    }
}

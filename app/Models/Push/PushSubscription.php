<?php

declare(strict_types=1);

namespace App\Models\Push;

use App\Models\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One browser/device a member allowed to receive push notifications on.
 * The endpoint and keys are capability secrets of that browser: never
 * returned by the API, never logged.
 */
class PushSubscription extends Model
{
    protected $fillable = ['endpoint', 'endpoint_hash', 'public_key', 'auth_token', 'content_encoding', 'device_label', 'last_used_at'];

    protected $hidden = ['endpoint', 'endpoint_hash', 'public_key', 'auth_token'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function hashEndpoint(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }
}

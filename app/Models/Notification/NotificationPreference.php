<?php

declare(strict_types=1);

namespace App\Models\Notification;

use Illuminate\Database\Eloquent\Model;

/** One row per member: channel per notification category + quiet hours. */
final class NotificationPreference extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = ['user_id', 'channels', 'quiet_start', 'quiet_end', 'weekly_digest', 'digest_sent_at'];

    protected function casts(): array
    {
        return ['channels' => 'array', 'weekly_digest' => 'boolean', 'digest_sent_at' => 'datetime'];
    }
}

<?php

declare(strict_types=1);

namespace App\Models\Chat;

use App\Models\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Plain-text message (max 2000 chars). `client_message_id` makes retries
 * idempotent per sender. Bodies are never broadcast or written to logs.
 */
class Message extends Model
{
    use SoftDeletes;

    protected $guarded = ['*'];

    protected $hidden = ['body'];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }
}

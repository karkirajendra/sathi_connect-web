<?php

declare(strict_types=1);

namespace App\Models\Audit;

use App\Models\AdminUser\AdminUser;
use App\Models\Concerns\AppendOnly;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only audit event with a typed actor: at most one of
 * actor_user_id / actor_admin_user_id (both null = system). `safe_changes`
 * must never contain credentials, tokens, recovery codes, message bodies or
 * unnecessary personal data; the audit service owns the allowlist.
 */
class AuditLog extends Model
{
    use AppendOnly;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'safe_changes' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function actorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function actorAdmin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'actor_admin_user_id');
    }
}

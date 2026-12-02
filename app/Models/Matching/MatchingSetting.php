<?php

declare(strict_types=1);

namespace App\Models\Matching;

use App\Enums\Matching\MatchingMode;
use App\Models\AdminUser\AdminUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Versioned matching configuration. Immutable after creation except for
 * activation state; a new configuration is a new version row. The database
 * (unique `active_mode`) allows at most one active row per mode.
 */
class MatchingSetting extends Model
{
    /** Columns that may change after insert (activation only). */
    private const array MUTABLE = ['is_active', 'activated_at', 'updated_at'];

    protected $fillable = ['mode', 'weights', 'thresholds'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'mode' => MatchingMode::class,
            'weights' => 'array',
            'thresholds' => 'array',
            'is_active' => 'boolean',
            'activated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (self $setting): void {
            $changed = array_diff(array_keys($setting->getDirty()), self::MUTABLE);

            if ($changed !== []) {
                throw new LogicException('Matching configurations are immutable; create a new version instead.');
            }
        });
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_user_id');
    }

    /** @param Builder<self> $query */
    public function scopeActiveFor(Builder $query, MatchingMode $mode): void
    {
        $query->where('mode', $mode->value)->where('is_active', true);
    }
}

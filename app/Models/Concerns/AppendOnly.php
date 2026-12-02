<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use LogicException;

/**
 * Append-only records (audit and moderation history): inserts only, never
 * updated or deleted through Eloquent. Retention purges, if approved, run as a
 * reviewed maintenance query, not through the model.
 */
trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        static::updating(static function (): never {
            throw new LogicException(static::class.' records are append-only.');
        });

        static::deleting(static function (): never {
            throw new LogicException(static::class.' records are append-only.');
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Database;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Transaction with bounded deadlock retry (blueprint §16.2). Laravel re-runs
 * the closure only for deadlock/serialization failures; every closure in the
 * domain services re-reads its state under lock, so a retry is safe.
 */
final class Tx
{
    public const int ATTEMPTS = 3;

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function run(Closure $callback): mixed
    {
        return DB::transaction($callback, self::ATTEMPTS);
    }
}

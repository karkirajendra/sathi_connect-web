<?php

declare(strict_types=1);

namespace App\Services\Cms;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Versioned cache for public CMS reads. Any CMS write bumps the version
 * (after commit), which orphans every cached public payload at once without
 * needing cache tags (works on the file/database stores).
 */
final class CmsCache
{
    private const string VERSION_KEY = 'cms.public.version';

    private const int TTL_SECONDS = 600;

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function remember(string $key, Closure $callback): mixed
    {
        $version = (int) Cache::get(self::VERSION_KEY, 1);

        return Cache::remember("cms.public.v{$version}.{$key}", self::TTL_SECONDS, $callback);
    }

    public function bump(): void
    {
        DB::afterCommit(static function (): void {
            Cache::add(self::VERSION_KEY, 1);
            Cache::increment(self::VERSION_KEY);
        });
    }
}

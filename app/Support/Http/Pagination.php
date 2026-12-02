<?php

declare(strict_types=1);

namespace App\Support\Http;

use Illuminate\Http\Request;

/** Blueprint §13: default page size 20, max 50. */
final class Pagination
{
    public const int DEFAULT = 20;

    public const int MAX = 50;

    public static function perPage(Request $request): int
    {
        return max(1, min(self::MAX, (int) $request->integer('per_page', self::DEFAULT)));
    }
}

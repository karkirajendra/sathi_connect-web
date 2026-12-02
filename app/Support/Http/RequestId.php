<?php

declare(strict_types=1);

namespace App\Support\Http;

use Illuminate\Http\Request;

final class RequestId
{
    public const string ATTRIBUTE = 'sathi.request_id';

    public static function of(?Request $request): ?string
    {
        $id = $request?->attributes->get(self::ATTRIBUTE);

        return is_string($id) ? $id : null;
    }
}

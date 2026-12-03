<?php

declare(strict_types=1);

namespace App\Enums\Cms;

/** Who sees a notice or popup: everyone, signed-out visitors only, or signed-in members only. Mirrors the CHECK constraint on cms_notices / cms_popups (EnumSchemaParityTest). */
enum Audience: string
{
    case All = 'all';
    case Public = 'public';
    case Members = 'members';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

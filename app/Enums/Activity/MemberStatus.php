<?php

declare(strict_types=1);

namespace App\Enums\Activity;

/**
 * Values mirror the CHECK constraint in the corresponding migration;
 * tests/Feature/Database/EnumSchemaParityTest.php keeps them in sync.
 */
enum MemberStatus: string
{
    case Active = 'active';
    case Left = 'left';
    case Removed = 'removed';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

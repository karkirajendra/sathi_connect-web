<?php

declare(strict_types=1);

namespace App\Enums\Chat;

/**
 * Values mirror the CHECK constraint in the corresponding migration;
 * tests/Feature/Database/EnumSchemaParityTest.php keeps them in sync.
 */
enum ConversationKind: string
{
    case Direct = 'direct';
    case Activity = 'activity';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

<?php

declare(strict_types=1);

namespace App\Enums\Safety;

/**
 * Values mirror the CHECK constraint in the corresponding migration;
 * tests/Feature/Database/EnumSchemaParityTest.php keeps them in sync.
 */
enum ReportReason: string
{
    case Harassment = 'harassment';
    case MisleadingActivity = 'misleading_activity';
    case Spam = 'spam';
    case Impersonation = 'impersonation';
    case InappropriateContent = 'inappropriate_content';
    case SafetyConcern = 'safety_concern';
    case Other = 'other';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

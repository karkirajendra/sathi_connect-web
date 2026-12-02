<?php

declare(strict_types=1);

namespace App\Enums\Safety;

/**
 * Values mirror the CHECK constraint in the corresponding migration;
 * tests/Feature/Database/EnumSchemaParityTest.php keeps them in sync.
 */
enum ModerationActionType: string
{
    case UserSuspended = 'user_suspended';
    case UserRestored = 'user_restored';
    case ActivityCancelled = 'activity_cancelled';
    case ReviewHidden = 'review_hidden';
    case ReviewRestored = 'review_restored';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

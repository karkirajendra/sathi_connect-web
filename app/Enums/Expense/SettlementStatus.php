<?php

declare(strict_types=1);

namespace App\Enums\Expense;

/**
 * Values mirror the CHECK constraint in the corresponding migration;
 * tests/Feature/Database/EnumSchemaParityTest.php keeps them in sync.
 */
enum SettlementStatus: string
{
    case Proposed = 'proposed';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

<?php

declare(strict_types=1);

namespace App\Enums\Ride;

/**
 * Values mirror the CHECK constraint in the corresponding migration;
 * tests/Feature/Database/EnumSchemaParityTest.php keeps them in sync.
 */
enum VehicleType: string
{
    case Car = 'car';
    case Van = 'van';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

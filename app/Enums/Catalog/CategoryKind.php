<?php

declare(strict_types=1);

namespace App\Enums\Catalog;

/**
 * Values mirror the CHECK constraint in the corresponding migration;
 * tests/Feature/Database/EnumSchemaParityTest.php keeps them in sync.
 */
enum CategoryKind: string
{
    case Local = 'local';
    case Trip = 'trip';
    case Ride = 'ride';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

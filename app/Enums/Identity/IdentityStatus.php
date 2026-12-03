<?php

declare(strict_types=1);

namespace App\Enums\Identity;

/** Mirrors the CHECK constraint in the identity verification migration (EnumSchemaParityTest). */
enum IdentityStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

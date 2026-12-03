<?php

declare(strict_types=1);

namespace App\Enums\Identity;

/** Mirrors the CHECK constraint in the identity verification migration (EnumSchemaParityTest). */
enum IdentityDocumentType: string
{
    case Citizenship = 'citizenship';
    case NationalId = 'national_id';
    case Passport = 'passport';
    case DrivingLicence = 'driving_licence';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

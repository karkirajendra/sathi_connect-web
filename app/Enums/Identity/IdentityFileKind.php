<?php

declare(strict_types=1);

namespace App\Enums\Identity;

/** Mirrors the CHECK constraint in the identity verification migration (EnumSchemaParityTest). */
enum IdentityFileKind: string
{
    case DocumentFront = 'document_front';
    case DocumentBack = 'document_back';
    case Selfie = 'selfie';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

<?php

declare(strict_types=1);

namespace App\Enums\Cms;

/** Contact enquiry handling state. Mirrors the CHECK constraint on cms_enquiries (EnumSchemaParityTest). */
enum EnquiryStatus: string
{
    case New = 'new';
    case Read = 'read';
    case Replied = 'replied';
    case Archived = 'archived';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

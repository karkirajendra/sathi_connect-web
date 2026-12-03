<?php

declare(strict_types=1);

namespace App\Enums\Cms;

/** Category scope: blog categories or FAQ groups. Mirrors the CHECK constraint on cms_categories (EnumSchemaParityTest). */
enum CategoryScope: string
{
    case Blog = 'blog';
    case Faq = 'faq';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

<?php

declare(strict_types=1);

namespace App\Enums\Cms;

/** Blog articles and news & updates share one table. Mirrors the CHECK constraint on cms_posts (EnumSchemaParityTest). */
enum PostType: string
{
    case Blog = 'blog';
    case News = 'news';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

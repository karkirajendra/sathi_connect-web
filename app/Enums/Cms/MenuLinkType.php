<?php

declare(strict_types=1);

namespace App\Enums\Cms;

/** A CMS page, a same-site path, or an https link. Mirrors the CHECK constraint on cms_menu_items (EnumSchemaParityTest). */
enum MenuLinkType: string
{
    case Page = 'page';
    case Internal = 'internal';
    case External = 'external';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

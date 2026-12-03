<?php

declare(strict_types=1);

namespace App\Enums\Cms;

/** Fixed menu slots rendered by the public layout. Mirrors the CHECK constraint on cms_menus (EnumSchemaParityTest). */
enum MenuLocation: string
{
    case Header = 'header';
    case Footer = 'footer';
    case FooterLegal = 'footer_legal';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

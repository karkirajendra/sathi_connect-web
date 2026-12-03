<?php

declare(strict_types=1);

namespace App\Models\Cms;

/** Static website page (About, Safety, Terms…), rendered at /pages/{slug} or a fixed route. */
class Page extends CmsContent
{
    protected $table = 'cms_pages';

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'position' => 'integer', 'views' => 'integer'];
    }
}

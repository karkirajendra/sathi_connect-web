<?php

declare(strict_types=1);

namespace App\Models\Cms;

use App\Enums\Cms\CategoryScope;

/** Blog category or FAQ group (scope). */
class Category extends CmsContent
{
    protected $table = 'cms_categories';

    protected function casts(): array
    {
        return ['scope' => CategoryScope::class, 'is_active' => 'boolean', 'position' => 'integer'];
    }
}

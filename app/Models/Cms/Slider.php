<?php

declare(strict_types=1);

namespace App\Models\Cms;

class Slider extends CmsContent
{
    protected $table = 'cms_sliders';

    protected function casts(): array
    {
        return ['new_tab' => 'boolean', 'is_active' => 'boolean', 'position' => 'integer'];
    }
}

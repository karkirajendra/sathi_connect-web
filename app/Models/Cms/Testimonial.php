<?php

declare(strict_types=1);

namespace App\Models\Cms;

class Testimonial extends CmsContent
{
    protected $table = 'cms_testimonials';

    protected function casts(): array
    {
        return ['rating' => 'integer', 'is_active' => 'boolean', 'position' => 'integer'];
    }
}

<?php

declare(strict_types=1);

namespace App\Models\Cms;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Media library image (re-encoded on upload; public disk). */
class Media extends Model
{
    use SoftDeletes;

    protected $table = 'cms_media';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'width' => 'integer', 'height' => 'integer', 'in_gallery' => 'boolean', 'gallery_position' => 'integer'];
    }
}

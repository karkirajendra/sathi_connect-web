<?php

declare(strict_types=1);

namespace App\Models\Cms;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Base for admin-managed website content. Mass assignment is closed: the
 * CMS service writes validated, sanitised attributes with forceFill.
 */
abstract class CmsContent extends Model
{
    use SoftDeletes;

    protected $guarded = ['*'];

    /** @param Builder<static> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_active'), true);
    }
}

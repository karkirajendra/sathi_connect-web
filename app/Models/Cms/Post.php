<?php

declare(strict_types=1);

namespace App\Models\Cms;

use App\Enums\Cms\PostType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Blog article or news & update (type). */
class Post extends CmsContent
{
    protected $table = 'cms_posts';

    protected function casts(): array
    {
        return [
            'type' => PostType::class,
            'published_at' => 'datetime',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
            'views' => 'integer',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** Active and published (published_at reached). @param Builder<static> $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('is_active', true)->whereNotNull('published_at')->where('published_at', '<=', now());
    }
}

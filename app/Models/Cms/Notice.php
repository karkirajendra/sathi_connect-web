<?php

declare(strict_types=1);

namespace App\Models\Cms;

use App\Enums\Cms\Audience;
use Illuminate\Database\Eloquent\Builder;

class Notice extends CmsContent
{
    protected $table = 'cms_notices';

    protected function casts(): array
    {
        return [
            'audience' => Audience::class,
            'visible_from' => 'datetime',
            'visible_until' => 'datetime',
            'is_pinned' => 'boolean',
            'is_active' => 'boolean',
            'position' => 'integer',
        ];
    }

    /** Active, inside its visibility window, for the given audience. @param Builder<static> $query */
    public function scopeVisibleTo(Builder $query, bool $member): void
    {
        $query->where('is_active', true)
            ->whereIn('audience', [Audience::All->value, $member ? Audience::Members->value : Audience::Public->value])
            ->where(fn ($q) => $q->whereNull('visible_from')->orWhere('visible_from', '<=', now()))
            ->where(fn ($q) => $q->whereNull('visible_until')->orWhere('visible_until', '>', now()));
    }
}

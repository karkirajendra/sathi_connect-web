<?php

declare(strict_types=1);

namespace App\Models\Cms;

use App\Enums\Cms\Audience;
use Illuminate\Database\Eloquent\Builder;

class Popup extends CmsContent
{
    protected $table = 'cms_popups';

    protected function casts(): array
    {
        return [
            'audience' => Audience::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
            'position' => 'integer',
        ];
    }

    /** @param Builder<static> $query */
    public function scopeVisibleTo(Builder $query, bool $member): void
    {
        $query->where('is_active', true)
            ->whereIn('audience', [Audience::All->value, $member ? Audience::Members->value : Audience::Public->value])
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }
}

<?php

declare(strict_types=1);

namespace App\Models\Cms;

use App\Enums\Cms\MenuLocation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One menu per fixed location; items are replaced as a whole on save. */
class Menu extends Model
{
    protected $table = 'cms_menus';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['location' => MenuLocation::class, 'is_active' => 'boolean'];
    }

    /** @return HasMany<MenuItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(MenuItem::class)->orderBy('position')->orderBy('id');
    }
}

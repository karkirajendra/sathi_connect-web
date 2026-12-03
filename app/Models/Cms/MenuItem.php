<?php

declare(strict_types=1);

namespace App\Models\Cms;

use App\Enums\Cms\MenuLinkType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuItem extends Model
{
    protected $table = 'cms_menu_items';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['link_type' => MenuLinkType::class, 'new_tab' => 'boolean', 'position' => 'integer'];
    }

    /** @return BelongsTo<Page, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }
}

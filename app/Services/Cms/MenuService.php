<?php

declare(strict_types=1);

namespace App\Services\Cms;

use App\Enums\Cms\MenuLinkType;
use App\Enums\Cms\MenuLocation;
use App\Models\AdminUser\AdminUser;
use App\Models\Cms\Menu;
use App\Models\Cms\MenuItem;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Website menus: one per fixed location (header, footer, footer_legal).
 * Items are replaced as a whole, like an itinerary.
 */
final class MenuService
{
    public function __construct(private readonly AuditLogger $audit, private readonly CmsCache $cache) {}

    /** @return list<Menu> one per location, created on first access */
    public function all(): array
    {
        $existing = Menu::query()->with('items.page')->get()->keyBy(fn (Menu $m) => $m->location->value);
        $menus = [];
        foreach (MenuLocation::cases() as $location) {
            $menus[] = $existing[$location->value] ?? $this->blank($location);
        }

        return $menus;
    }

    /**
     * @param  array{name: string, is_active: bool, items: list<array{label: string, link_type: string, page_id?: int|null, url?: string|null, new_tab?: bool}>}  $data
     */
    public function update(AdminUser $admin, MenuLocation $location, array $data): Menu
    {
        return DB::transaction(function () use ($admin, $location, $data): Menu {
            $menu = Menu::query()->where('location', $location->value)->lockForUpdate()->first() ?? new Menu;
            if (! $menu->exists) {
                $menu->forceFill(['location' => $location, 'created_by_admin_user_id' => $admin->id]);
            }
            $menu->forceFill(['name' => $data['name'], 'is_active' => $data['is_active'], 'updated_by_admin_user_id' => $admin->id])->save();

            MenuItem::query()->where('menu_id', $menu->id)->delete();
            foreach (array_values($data['items']) as $i => $item) {
                $type = MenuLinkType::from($item['link_type']);
                (new MenuItem)->forceFill([
                    'menu_id' => $menu->id,
                    'label' => trim($item['label']),
                    'link_type' => $type,
                    'page_id' => $type === MenuLinkType::Page ? $item['page_id'] : null,
                    'url' => $type === MenuLinkType::Page ? null : trim((string) $item['url']),
                    'new_tab' => (bool) ($item['new_tab'] ?? false),
                    'position' => $i,
                ])->save();
            }

            $this->audit->record('cms.menu.updated', $admin, $menu, ['location' => $location->value, 'items' => count($data['items'])]);
            $this->cache->bump();

            return $menu->load('items.page');
        });
    }

    /** @return array<string, list<array{label: string, href: string, new_tab: bool}>> public menus by location */
    public function publicMenus(): array
    {
        return $this->cache->remember('menus', function (): array {
            $out = array_fill_keys(array_map(fn (MenuLocation $l) => $l->value, MenuLocation::cases()), []);
            $menus = Menu::query()->where('is_active', true)->with(['items.page' => fn ($q) => $q->where('is_active', true)])->get();
            foreach ($menus as $menu) {
                foreach ($menu->items as $item) {
                    $href = $item->link_type === MenuLinkType::Page ? ($item->page ? '/pages/'.$item->page->slug : null) : $item->url;
                    if ($href !== null) {
                        $out[$menu->location->value][] = ['label' => $item->label, 'href' => $href, 'new_tab' => $item->new_tab];
                    }
                }
            }

            return $out;
        });
    }

    /** @return array<string, mixed> */
    public static function present(Menu $menu): array
    {
        return [
            'location' => $menu->location->value,
            'name' => $menu->name,
            'is_active' => $menu->is_active,
            'items' => $menu->relationLoaded('items') ? $menu->items->map(fn (MenuItem $i) => [
                'label' => $i->label,
                'link_type' => $i->link_type->value,
                'page_id' => $i->page_id,
                'page_title' => $i->page?->title,
                'url' => $i->url,
                'new_tab' => $i->new_tab,
            ])->values()->all() : [],
            'updated_at' => $menu->updated_at?->toIso8601String(),
        ];
    }

    private function blank(MenuLocation $location): Menu
    {
        $menu = new Menu;
        $menu->forceFill(['location' => $location, 'name' => ucwords(str_replace('_', ' ', $location->value)), 'is_active' => true]);
        $menu->setRelation('items', collect());

        return $menu;
    }
}

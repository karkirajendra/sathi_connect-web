<?php

declare(strict_types=1);

namespace App\Services\Cms;

use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\Cms\SiteSetting;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Reads are cached (shared by every Inertia page and the public API); every
 * write clears the cache after commit and is audited with the changed keys.
 */
final class SiteSettingService
{
    private const string CACHE_KEY = 'site_settings.v1';

    private const string DISK = 'public';

    private const string DIR = 'site';

    public function __construct(private readonly AuditLogger $audit) {}

    public function current(): SiteSetting
    {
        $setting = SiteSetting::query()->orderBy('id')->first();
        if ($setting === null) {
            $setting = new SiteSetting;
            $setting->save(); // column defaults
            $setting->refresh();
        }

        return $setting;
    }

    /** Public, cache-backed view used by Inertia shared props and /public/site-settings. */
    public function publicView(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn (): array => self::present($this->current()));
    }

    /** @param array<string, mixed> $changes validated EDITABLE keys */
    public function update(AdminUser $admin, array $changes): SiteSetting
    {
        $setting = DB::transaction(function () use ($admin, $changes): SiteSetting {
            $setting = $this->current();
            $setting->forceFill(array_intersect_key($changes, array_flip(SiteSetting::EDITABLE)));
            $dirty = array_keys($setting->getDirty());
            $setting->forceFill(['updated_by_admin_user_id' => $admin->id])->save();
            $this->audit->record('site_settings.updated', $admin, null, ['fields' => $dirty]);

            return $setting;
        });
        $this->forget();

        return $setting;
    }

    /**
     * Logo/footer logo/favicon: decode and re-encode to PNG (keeps
     * transparency, drops metadata and any embedded payload). SVG is refused
     * because it can carry script.
     */
    public function replaceImage(AdminUser $admin, string $slot, UploadedFile $file): SiteSetting
    {
        $column = SiteSetting::IMAGES[$slot] ?? throw ApiException::invalid('slot', 'Unknown image slot.');
        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($source === false) {
            throw ApiException::invalid('image', 'The image could not be read.');
        }

        $max = $slot === 'favicon' ? 256 : 800;
        $w = imagesx($source);
        $h = imagesy($source);
        $scale = min(1, $max / max($w, $h));
        $tw = max(1, (int) round($w * $scale));
        $th = max(1, (int) round($h * $scale));
        $target = imagecreatetruecolor($tw, $th);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $tw, $th, $w, $h);
        imagedestroy($source);
        ob_start();
        imagepng($target, null, 9);
        $bytes = (string) ob_get_clean();
        imagedestroy($target);

        $path = self::DIR.'/'.$slot.'-'.Str::random(24).'.png';
        Storage::disk(self::DISK)->put($path, $bytes);

        $setting = $this->current();
        $old = $setting->getAttribute($column);
        $setting->forceFill([$column => $path, 'updated_by_admin_user_id' => $admin->id])->save();
        $this->audit->record('site_settings.image_replaced', $admin, null, ['slot' => $slot]);
        $this->deleteFile($old);
        $this->forget();

        return $setting;
    }

    public function removeImage(AdminUser $admin, string $slot): SiteSetting
    {
        $column = SiteSetting::IMAGES[$slot] ?? throw ApiException::invalid('slot', 'Unknown image slot.');
        $setting = $this->current();
        $old = $setting->getAttribute($column);
        $setting->forceFill([$column => null, 'updated_by_admin_user_id' => $admin->id])->save();
        $this->audit->record('site_settings.image_removed', $admin, null, ['slot' => $slot]);
        $this->deleteFile($old);
        $this->forget();

        return $setting;
    }

    /** @return array<string, mixed> */
    public static function present(SiteSetting $s): array
    {
        $url = static fn (?string $p): ?string => $p ? Storage::disk(self::DISK)->url($p) : null;

        return [
            'site_name' => $s->site_name,
            'tagline' => $s->tagline,
            'description' => $s->description,
            'copyright_text' => $s->copyright_text,
            'contact' => [
                'email' => $s->contact_email, 'phone' => $s->contact_phone, 'support_phone' => $s->support_phone, 'address' => $s->address,
            ],
            'social' => array_filter([
                'facebook' => $s->facebook_url, 'instagram' => $s->instagram_url, 'tiktok' => $s->tiktok_url,
                'youtube' => $s->youtube_url, 'x' => $s->x_url, 'linkedin' => $s->linkedin_url,
                'whatsapp' => $s->whatsapp_number, 'viber' => $s->viber_number,
            ]),
            'logo_url' => $url($s->logo_path),
            'footer_logo_url' => $url($s->footer_logo_path),
            'favicon_url' => $url($s->favicon_path),
            'seo' => ['title' => $s->seo_title, 'description' => $s->seo_description, 'keywords' => $s->seo_keywords],
            'cookie_notice' => ['enabled' => (bool) $s->cookie_notice_enabled, 'text' => $s->cookie_notice_text],
            'registration_open' => (bool) $s->registration_open,
            'announcement' => $s->announcement,
            'map' => [
                'tile_url' => $s->map_tile_url,
                'attribution' => $s->map_attribution,
                'center' => [(float) $s->map_default_lat, (float) $s->map_default_lng],
                'zoom' => (int) $s->map_default_zoom,
                'near_me_enabled' => (bool) $s->near_me_enabled,
                'near_me_radius_km' => (float) $s->near_me_radius_km,
                'place_search_enabled' => (bool) ($s->place_search_enabled ?? true),
            ],
        ];
    }

    /** Raw editable values for the admin form. @return array<string, mixed> */
    public static function forAdmin(SiteSetting $s): array
    {
        $values = [];
        foreach (SiteSetting::EDITABLE as $key) {
            $values[$key] = $s->getAttribute($key);
        }

        return $values + [
            'logo_url' => $s->logo_path ? Storage::disk(self::DISK)->url($s->logo_path) : null,
            'footer_logo_url' => $s->footer_logo_path ? Storage::disk(self::DISK)->url($s->footer_logo_path) : null,
            'favicon_url' => $s->favicon_path ? Storage::disk(self::DISK)->url($s->favicon_path) : null,
            'updated_at' => $s->updated_at?->toIso8601ZuluString(),
            'allowed_tile_hosts' => config('sathi.maps.tile_hosts'),
        ];
    }

    private function deleteFile(?string $path): void
    {
        if ($path !== null && str_starts_with($path, self::DIR.'/')) {
            DB::afterCommit(fn () => Storage::disk(self::DISK)->delete($path));
        }
    }

    private function forget(): void
    {
        DB::afterCommit(fn () => Cache::forget(self::CACHE_KEY));
    }
}

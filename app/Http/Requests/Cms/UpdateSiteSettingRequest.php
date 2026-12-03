<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** PUT /admin/site-settings — partial (`sometimes`) so the admin form can save one tab at a time. */
final class UpdateSiteSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $url = ['sometimes', 'nullable', 'url:https', 'max:255'];
        $text = static fn (int $max): array => ['sometimes', 'nullable', 'string', 'max:'.$max];

        return [
            'site_name' => ['sometimes', 'required', 'string', 'max:80'],
            'tagline' => $text(160),
            'description' => $text(500),
            'copyright_text' => $text(160),
            'contact_email' => ['sometimes', 'nullable', 'email:rfc', 'max:254'],
            'contact_phone' => $text(32),
            'support_phone' => $text(32),
            'address' => $text(255),
            'facebook_url' => $url,
            'instagram_url' => $url,
            'tiktok_url' => $url,
            'youtube_url' => $url,
            'x_url' => $url,
            'linkedin_url' => $url,
            'whatsapp_number' => ['sometimes', 'nullable', 'string', 'max:32', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'viber_number' => ['sometimes', 'nullable', 'string', 'max:32', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'seo_title' => $text(120),
            'seo_description' => $text(300),
            'seo_keywords' => $text(255),
            'cookie_notice_enabled' => ['sometimes', 'boolean'],
            'cookie_notice_text' => $text(500),
            'registration_open' => ['sometimes', 'boolean'],
            'announcement' => $text(300),
            'map_tile_url' => ['sometimes', 'required', 'string', 'max:255', $this->tileUrlRule()],
            'map_attribution' => ['sometimes', 'required', 'string', 'max:255'],
            'map_default_lat' => ['sometimes', 'required', 'numeric', 'between:-90,90'],
            'map_default_lng' => ['sometimes', 'required', 'numeric', 'between:-180,180'],
            'map_default_zoom' => ['sometimes', 'required', 'integer', 'between:3,18'],
            'near_me_enabled' => ['sometimes', 'boolean'],
            'place_search_enabled' => ['sometimes', 'boolean'],
            'near_me_radius_km' => ['sometimes', 'required', 'numeric', 'between:1,50'],
        ];
    }

    /** HTTPS, {z}/{x}/{y} placeholders, and a host from config('sathi.maps.tile_hosts') (also allowed by CSP). */
    private function tileUrlRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            $value = (string) $value;
            $probe = str_replace(['{z}', '{x}', '{y}', '{s}', '{r}'], ['1', '1', '1', 'a', ''], $value);
            $host = parse_url($probe, PHP_URL_HOST);
            if (! str_starts_with($value, 'https://') || ! filter_var($probe, FILTER_VALIDATE_URL)) {
                $fail('Use an https:// tile URL.');
            } elseif (! str_contains($value, '{z}') || ! str_contains($value, '{x}') || ! str_contains($value, '{y}')) {
                $fail('The tile URL needs {z}, {x} and {y} placeholders.');
            } elseif (! in_array($host, config('sathi.maps.tile_hosts'), true)) {
                $fail('This tile host is not allowed. Allowed: '.implode(', ', config('sathi.maps.tile_hosts')).' (MAP_TILE_HOSTS in .env).');
            }
        };
    }

    /** @return array<string, mixed> */
    public function changes(): array
    {
        $data = $this->validated();
        foreach (['contact_phone', 'support_phone'] as $phone) {
            if (array_key_exists($phone, $data) && is_string($data[$phone])) {
                $data[$phone] = trim($data[$phone]);
            }
        }
        // Attribution is rendered as HTML by Leaflet: allow only plain text plus &copy;.
        if (isset($data['map_attribution'])) {
            $data['map_attribution'] = str_replace('&amp;copy;', '&copy;', e(strip_tags((string) $data['map_attribution'])));
        }

        return $data;
    }
}

<?php

declare(strict_types=1);

namespace App\Models\Cms;

use Illuminate\Database\Eloquent\Model;

/** Single-row public site configuration. Contains no secrets by design. */
class SiteSetting extends Model
{
    /** Admin-editable scalar fields (images go through dedicated upload endpoints). */
    public const array EDITABLE = [
        'site_name', 'tagline', 'description', 'copyright_text',
        'contact_email', 'contact_phone', 'support_phone', 'address',
        'facebook_url', 'instagram_url', 'tiktok_url', 'youtube_url', 'x_url', 'linkedin_url', 'whatsapp_number', 'viber_number',
        'seo_title', 'seo_description', 'seo_keywords',
        'cookie_notice_enabled', 'cookie_notice_text',
        'registration_open', 'announcement',
        'map_tile_url', 'map_attribution', 'map_default_lat', 'map_default_lng', 'map_default_zoom',
        'near_me_enabled', 'near_me_radius_km', 'place_search_enabled',
    ];

    public const array IMAGES = ['logo' => 'logo_path', 'footer_logo' => 'footer_logo_path', 'favicon' => 'favicon_path'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'cookie_notice_enabled' => 'boolean',
            'registration_open' => 'boolean',
            'near_me_enabled' => 'boolean',
            'place_search_enabled' => 'boolean',
            'map_default_lat' => 'float',
            'map_default_lng' => 'float',
            'map_default_zoom' => 'integer',
            'near_me_radius_km' => 'float',
        ];
    }
}

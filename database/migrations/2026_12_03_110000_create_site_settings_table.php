<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Site settings (single row), adapted from the consultancy CMS SiteSetting
 * (reuse register R11). Deliberately NO secrets: mail, storage, captcha and
 * payment credentials stay in .env, never in an admin-editable table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_settings', function (Blueprint $table): void {
            $table->id();
            // General
            $table->string('site_name', 80)->default('SathiConnect');
            $table->string('tagline', 160)->nullable();
            $table->string('description', 500)->nullable();
            $table->string('copyright_text', 160)->nullable();
            // Contact
            $table->string('contact_email', 254)->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->string('support_phone', 32)->nullable();
            $table->string('address', 255)->nullable();
            // Social
            $table->string('facebook_url', 255)->nullable();
            $table->string('instagram_url', 255)->nullable();
            $table->string('tiktok_url', 255)->nullable();
            $table->string('youtube_url', 255)->nullable();
            $table->string('x_url', 255)->nullable();
            $table->string('linkedin_url', 255)->nullable();
            $table->string('whatsapp_number', 32)->nullable();
            $table->string('viber_number', 32)->nullable();
            // Branding (public-disk paths, server-generated names)
            $table->string('logo_path', 255)->nullable();
            $table->string('footer_logo_path', 255)->nullable();
            $table->string('favicon_path', 255)->nullable();
            // SEO
            $table->string('seo_title', 120)->nullable();
            $table->string('seo_description', 300)->nullable();
            $table->string('seo_keywords', 255)->nullable();
            // Cookie notice
            $table->boolean('cookie_notice_enabled')->default(false);
            $table->string('cookie_notice_text', 500)->nullable();
            // Platform switches
            $table->boolean('registration_open')->default(true);
            $table->string('announcement', 300)->nullable();
            // Map & location (OpenStreetMap + Leaflet; tile host must be in config('sathi.maps.tile_hosts'))
            $table->string('map_tile_url', 255)->default('https://tile.openstreetmap.org/{z}/{x}/{y}.png');
            $table->string('map_attribution', 255)->default('&copy; OpenStreetMap contributors');
            $table->decimal('map_default_lat', 9, 6)->default(27.700000);
            $table->decimal('map_default_lng', 9, 6)->default(85.320000);
            $table->unsignedTinyInteger('map_default_zoom')->default(12);
            $table->boolean('near_me_enabled')->default(true);
            $table->decimal('near_me_radius_km', 5, 2)->default(10.00);

            $table->foreignId('updated_by_admin_user_id')->nullable()->constrained('admin_users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_settings');
    }
};

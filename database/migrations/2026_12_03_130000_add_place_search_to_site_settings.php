<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Map place search (owner request 2026-12-03): lets members search a town or
 * landmark on the map to find nearby public meeting points. Queries go to
 * the geocoder from the server (config('sathi.maps.geocoder')), never from
 * the browser, and are neither stored nor logged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table): void {
            $table->boolean('place_search_enabled')->default(true)->after('near_me_radius_km');
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table): void {
            $table->dropColumn('place_search_enabled');
        });
    }
};

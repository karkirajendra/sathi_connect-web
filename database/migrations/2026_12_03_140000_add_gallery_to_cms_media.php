<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Public photo gallery (owner request 2026-12-03): staff choose which media
 * library images appear on /gallery. Nothing is public by default.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cms_media', function (Blueprint $table): void {
            $table->boolean('in_gallery')->default(false)->after('height');
            $table->unsignedInteger('gallery_position')->default(0)->after('in_gallery');
            $table->index(['in_gallery', 'gallery_position']);
        });
    }

    public function down(): void
    {
        Schema::table('cms_media', function (Blueprint $table): void {
            $table->dropIndex(['in_gallery', 'gallery_position']);
            $table->dropColumn(['in_gallery', 'gallery_position']);
        });
    }
};

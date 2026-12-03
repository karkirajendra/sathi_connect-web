<?php

declare(strict_types=1);

use App\Support\Database\SchemaConstraints as C;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Website CMS (owner decision 2026-12-03), modelled on the consultancy CMS
 * module set (reference only — schema rewritten for SathiConnect):
 * pages, menus, categories, blog/news posts, FAQs, notices, sliders,
 * testimonials, popups, media library and contact enquiries.
 *
 * Rich-text columns hold HTML that is sanitised on write (HtmlSanitizer).
 */
return new class extends Migration
{
    public function up(): void
    {
        $staff = static function (Blueprint $t): void {
            $t->foreignId('created_by_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $t->foreignId('updated_by_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
        };
        $seo = static function (Blueprint $t): void {
            $t->string('seo_title', 160)->nullable();
            $t->string('seo_description', 300)->nullable();
            $t->string('seo_keywords', 255)->nullable();
        };

        Schema::create('cms_pages', function (Blueprint $t) use ($staff, $seo): void {
            $t->id();
            $t->string('title', 160);
            $t->string('slug', 120)->unique();
            $t->string('excerpt', 300)->nullable();
            $t->longText('body');
            $t->unsignedInteger('position')->default(0);
            $t->boolean('is_active')->default(true);
            $seo($t);
            $t->unsignedBigInteger('views')->default(0);
            $staff($t);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('cms_categories', function (Blueprint $t) use ($staff): void {
            $t->id();
            $t->string('scope', 16);
            $t->string('name', 120);
            $t->string('slug', 120);
            $t->string('description', 500)->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->boolean('is_active')->default(true);
            $staff($t);
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['scope', 'slug']);
        });
        C::check('cms_categories', 'cms_categories_scope_chk', C::in('scope', ['blog', 'faq']));

        Schema::create('cms_posts', function (Blueprint $t) use ($staff, $seo): void {
            $t->id();
            $t->string('type', 8);
            $t->foreignId('category_id')->nullable()->constrained('cms_categories')->nullOnDelete();
            $t->string('title', 200);
            $t->string('slug', 160);
            $t->string('excerpt', 400)->nullable();
            $t->longText('body')->nullable();
            $t->string('image_path')->nullable();
            $t->string('external_url', 500)->nullable();
            $t->string('author_name', 120)->nullable();
            $t->timestamp('published_at')->nullable()->index();
            $t->boolean('is_featured')->default(false);
            $t->boolean('is_active')->default(true);
            $seo($t);
            $t->unsignedBigInteger('views')->default(0);
            $staff($t);
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['type', 'slug']);
            $t->index(['type', 'is_active', 'published_at']);
        });
        C::check('cms_posts', 'cms_posts_type_chk', C::in('type', ['blog', 'news']));

        Schema::create('cms_faqs', function (Blueprint $t) use ($staff): void {
            $t->id();
            $t->foreignId('category_id')->nullable()->constrained('cms_categories')->nullOnDelete();
            $t->string('question', 300);
            $t->text('answer');
            $t->unsignedInteger('position')->default(0);
            $t->boolean('is_active')->default(true);
            $staff($t);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('cms_notices', function (Blueprint $t) use ($staff): void {
            $t->id();
            $t->string('title', 200);
            $t->string('slug', 160)->unique();
            $t->text('body');
            $t->string('audience', 8)->default('all');
            $t->timestamp('visible_from')->nullable();
            $t->timestamp('visible_until')->nullable();
            $t->boolean('is_pinned')->default(false);
            $t->unsignedInteger('position')->default(0);
            $t->boolean('is_active')->default(true);
            $staff($t);
            $t->timestamps();
            $t->softDeletes();
        });
        C::check('cms_notices', 'cms_notices_audience_chk', C::in('audience', ['all', 'public', 'members']));
        C::check('cms_notices', 'cms_notices_window_chk', '`visible_until` IS NULL OR `visible_from` IS NULL OR `visible_until` > `visible_from`');

        Schema::create('cms_sliders', function (Blueprint $t) use ($staff): void {
            $t->id();
            $t->string('title', 160);
            $t->string('subtitle', 300)->nullable();
            $t->string('image_path')->nullable();
            $t->string('button_text', 60)->nullable();
            $t->string('button_url', 500)->nullable();
            $t->boolean('new_tab')->default(false);
            $t->unsignedInteger('position')->default(0);
            $t->boolean('is_active')->default(true);
            $staff($t);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('cms_testimonials', function (Blueprint $t) use ($staff): void {
            $t->id();
            $t->string('name', 120);
            $t->string('role', 120)->nullable();
            $t->text('quote');
            $t->unsignedTinyInteger('rating')->nullable();
            $t->string('image_path')->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->boolean('is_active')->default(true);
            $staff($t);
            $t->timestamps();
            $t->softDeletes();
        });
        C::check('cms_testimonials', 'cms_testimonials_rating_chk', '`rating` IS NULL OR `rating` BETWEEN 1 AND 5');

        Schema::create('cms_popups', function (Blueprint $t) use ($staff): void {
            $t->id();
            $t->string('title', 160);
            $t->text('body')->nullable();
            $t->string('image_path')->nullable();
            $t->string('button_text', 60)->nullable();
            $t->string('button_url', 500)->nullable();
            $t->string('audience', 8)->default('all');
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->boolean('is_active')->default(true);
            $staff($t);
            $t->timestamps();
            $t->softDeletes();
        });
        C::check('cms_popups', 'cms_popups_audience_chk', C::in('audience', ['all', 'public', 'members']));
        C::check('cms_popups', 'cms_popups_window_chk', '`ends_at` IS NULL OR `starts_at` IS NULL OR `ends_at` > `starts_at`');

        Schema::create('cms_menus', function (Blueprint $t) use ($staff): void {
            $t->id();
            $t->string('location', 16)->unique();
            $t->string('name', 120);
            $t->boolean('is_active')->default(true);
            $staff($t);
            $t->timestamps();
        });
        C::check('cms_menus', 'cms_menus_location_chk', C::in('location', ['header', 'footer', 'footer_legal']));

        Schema::create('cms_menu_items', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('menu_id')->constrained('cms_menus')->cascadeOnDelete();
            $t->string('label', 80);
            $t->string('link_type', 8);
            $t->foreignId('page_id')->nullable()->constrained('cms_pages')->nullOnDelete();
            $t->string('url', 500)->nullable();
            $t->boolean('new_tab')->default(false);
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
        });
        C::check('cms_menu_items', 'cms_menu_items_type_chk', C::in('link_type', ['page', 'internal', 'external']));

        Schema::create('cms_media', function (Blueprint $t): void {
            $t->id();
            $t->string('title', 160);
            $t->string('alt_text', 200)->nullable();
            $t->string('path')->unique();
            $t->string('mime', 40);
            $t->unsignedInteger('size_bytes');
            $t->unsignedSmallInteger('width')->nullable();
            $t->unsignedSmallInteger('height')->nullable();
            $t->foreignId('uploaded_by_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('cms_enquiries', function (Blueprint $t): void {
            $t->id();
            $t->string('name', 120);
            $t->string('email', 191);
            $t->string('phone', 20)->nullable();
            $t->string('subject', 200);
            $t->text('message');
            $t->string('status', 10)->default('new')->index();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('read_at')->nullable();
            $t->text('reply_message')->nullable();
            $t->timestamp('replied_at')->nullable();
            $t->foreignId('replied_by_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });
        C::check('cms_enquiries', 'cms_enquiries_status_chk', C::in('status', ['new', 'read', 'replied', 'archived']));
    }

    public function down(): void
    {
        foreach (['cms_enquiries', 'cms_media', 'cms_menu_items', 'cms_menus', 'cms_popups', 'cms_testimonials', 'cms_sliders', 'cms_notices', 'cms_faqs', 'cms_posts', 'cms_categories', 'cms_pages'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
